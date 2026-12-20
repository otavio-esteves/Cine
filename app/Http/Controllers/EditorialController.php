<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\AvailableMedia;
use App\Editorial\MediaRegistration;
use App\Editorial\Publication;
use App\Editorial\TitleDeletion;
use App\Models\User;
use App\Vod\EmbeddedVideo;
use App\Vod\Playback;
use App\Vod\VodGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

final class EditorialController
{
    private const SYNOPSIS_RULES = 'nullable|string|max:4000';

    private const VIDEO_NAME_RULES = ['nullable', 'string', 'max:255', 'regex:/\.(mp4|mkv)$/iD'];

    private const VIDEO_NAME_MESSAGE = 'Escolha um vídeo no formato MP4 ou MKV.';

    private const TITLE_MESSAGES = [
        'name.required' => 'Informe o título da obra.',
        'slug.required' => 'Informe o slug da obra.',
        'slug.regex' => 'Use letras minúsculas sem acentos, números e hífens no slug.',
        'slug.unique' => 'Esse slug já está em uso. Escolha outro para a obra.',
    ];

    public function index(Request $request, Catalog $catalog): View|RedirectResponse
    {
        if (! Gate::allows('editorial.cover-preview')) {
            $user = $request->user();
            abort_unless($user instanceof User && in_array('identity', $user->roles, true), 403);

            return Gate::allows('editorial', 'identity') ? to_route('identity.accounts') : to_route('identity.security');
        }
        $term = $request->query('q') ?? '';
        $publicationFilter = $request->query('publicacao') ?? '';
        abort_unless(is_string($term) && mb_strlen($term) <= 255, 422);
        abort_unless(in_array($publicationFilter, ['', 'publicadas', 'nao-publicadas'], true), 422);
        $term = trim($term);
        $search = Catalog::normalize($term);
        $titles = DB::table('titles')
            ->select(['id', 'name', 'type', 'year', 'published_at', 'withdrawn_at'])
            ->when($publicationFilter === 'publicadas', fn ($query) => $query->whereNotNull('published_at')->whereNull('withdrawn_at'))
            ->when($publicationFilter === 'nao-publicadas', fn ($query) => $query->where(
                fn ($state) => $state->whereNull('published_at')->orWhereNotNull('withdrawn_at')
            ))
            ->when($term !== '', fn ($query) => $query->whereRaw(
                '(strpos(search_name, ?) > 0 OR strpos(slug, ?) > 0)', [$search, $search]
            ))
            ->orderBy('name')->orderBy('id')->paginate(24)
            ->appends(array_filter(['q' => $term, 'publicacao' => $publicationFilter], fn ($value) => $value !== ''));
        $titleIds = $titles->pluck('id');
        $covers = $catalog->titles()->whereIn('titles.id', $titleIds)->pluck('active_art_id', 'id')
            ->map(fn (string $id): string => route('catalog.art', $id));
        $withoutPublicCover = $titleIds->diff($covers->keys());
        if ($withoutPublicCover->isNotEmpty()) {
            $covers = $covers->union(AvailableMedia::query('art')->whereIn('title_id', $withoutPublicCover)
                ->distinct('title_id')->orderBy('title_id')->orderByRaw('created_at DESC NULLS LAST')->orderBy('id')
                ->pluck('id', 'title_id')
                ->map(fn (string $id, string $title): string => route('admin.cover.preview', [$title, $id])));
        }

        $total = $titles->total();
        $summary = $term !== '' || $publicationFilter !== ''
            ? ($total === 1 ? '1 resultado' : $total.' resultados')
            : ($total === 1 ? '1 obra cadastrada' : $total.' obras cadastradas');

        return view($request->ajax() ? 'admin.work-results' : 'admin.index', compact('titles', 'covers', 'term', 'publicationFilter', 'summary'));
    }

    public function destroy(Request $request, string $title, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'editor');
        $actor = $this->actor($request, 'publisher');
        $data = $request->validate(['revision' => 'required|integer|min:1', 'confirm' => 'accepted']);
        DB::transaction(function () use ($publication, $actor, $title, $data): void {
            $record = $publication->lockTitle($title);
            abort_unless($record->revision === (int) $data['revision'], 409, 'A obra foi alterada. Reabra a ficha antes de deletar.');
            TitleDeletion::remove($title);
            Audit::record($actor, 'title.deleted', $title, ['revision' => $record->revision]);
        });

        return to_route('admin.index')->with('status', 'Obra deletada.');
    }

    public function show(Request $request, VodGateway $vod, Publication $publication, ?string $title = null): View|RedirectResponse
    {
        $categoryOptions = DB::table('categories')->orderBy('name')->get(['id', 'name', 'slug']);
        if ($title === null) {
            Gate::authorize('editorial', 'editor');

            return view('admin.title', compact('vod', 'categoryOptions'));
        }
        if ($request->routeIs('admin.upload')) {
            Gate::authorize('editorial', 'editor');

            return to_route('admin.title', ['title' => $title] + $request->only(['episode', 'envio']));
        }

        Gate::authorize('editorial.cover-preview');
        $record = DB::table('titles')->where('id', $title)->first();
        abort_if($record === null, 404);
        $seasons = $record->type === 'series' ? DB::table('seasons')->where('title_id', $title)->orderBy('number')->get() : collect();
        $episodes = $record->type === 'series'
            ? DB::table('episodes')->join('seasons', 'seasons.id', '=', 'episodes.season_id')
                ->where('seasons.title_id', $title)->orderBy('seasons.number')->orderBy('episodes.number')
                ->get(['episodes.*', 'seasons.number as season_number'])
            : collect();
        $categoryIds = DB::table('category_title')->where('title_id', $title)->pluck('category_id')->all();
        $categoryText = $categoryOptions->whereIn('id', $categoryIds)->pluck('name')->implode(', ');
        $episodeIds = $episodes->pluck('id');
        $versions = DB::table('media_versions')->where('title_id', $title)->orWhereIn('episode_id', $episodeIds)
            ->orderByRaw('created_at DESC NULLS LAST')->orderBy('id')->get();
        $videos = $versions->where('kind', 'video');
        $requested = $request->query('envio');
        $focus = is_string($requested) ? $videos->firstWhere('id', $requested) : null;
        // The upload ticket and polling requests outlive the usual one-request flash.
        if ($focus !== null && ! in_array($focus->state, ['pending', 'uploading'], true)
            && $request->session()->pull("publication.{$focus->id}") && $focus->state === 'ready'
            && app(Playback::class)->publicVersion($focus->id, app(Catalog::class)) !== null) {
            $request->session()->now('status', $focus->episode_id === null ? 'Obra publicada.' : 'Episódio publicado.');
        }
        $focus ??= $record->type === 'film' ? $videos->first() : null;
        $videoStatuses = $videos->filter(fn ($video) => in_array($video->state, ['pending', 'uploading'], true)
            || ($video === $focus && ($video->episode_id !== null || $video->state !== 'ready')));
        $captionVersions = $videos->where('state', 'ready')->where('provider', '!=', EmbeddedVideo::PROVIDER);
        $tracks = DB::table('caption_tracks')->whereIn('version_id', $captionVersions->pluck('id'))
            ->get(['version_id', 'source_ref', 'withdrawn_at', 'needs_review'])->keyBy('version_id');
        $publicationOptions = Gate::allows('editorial', 'publisher') ? $publication->options($record) : null;
        $episodeVideos = $publicationOptions !== null && $episodeIds->isNotEmpty()
            ? AvailableMedia::query('video')->whereIn('episode_id', $episodeIds)->distinct('episode_id')
                ->orderBy('episode_id')->orderByRaw('created_at DESC NULLS LAST')->orderBy('id')
                ->get(['id', 'episode_id', 'source_ref'])->keyBy('episode_id')
            : collect();
        $pendingVideos = DB::table('pending_publications')->where('title_id', $title)
            ->where('title_revision', $record->revision)->pluck('video_id');
        $creditText = $this->creditText($record->credits);
        $episodePages = $this->episodePages($request, $episodes, $focus?->episode_id);
        $episodesBySeason = ($episodePages?->getCollection() ?? $episodes)->groupBy('season_id');

        return view('admin.title', compact('record', 'seasons', 'episodes', 'episodePages', 'episodesBySeason', 'episodeVideos', 'vod', 'categoryOptions', 'categoryIds', 'categoryText', 'creditText', 'videoStatuses', 'captionVersions', 'tracks', 'publicationOptions', 'pendingVideos'));
    }

    private function episodePages(Request $request, Collection $episodes, ?string $uploadEpisode): ?LengthAwarePaginator
    {
        $perPage = 60;
        if ($episodes->count() <= $perPage) {
            return null;
        }

        $pageName = 'pagina-episodios';
        $page = filter_var($request->query($pageName), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page === false) {
            $selected = $uploadEpisode ?? $request->query('episode');
            $position = is_string($selected) ? $episodes->search(fn ($episode) => $episode->id === $selected) : false;
            $page = $position === false ? 1 : intdiv($position, $perPage) + 1;
        }

        $page = min($page, (int) ceil($episodes->count() / $perPage));

        return (new LengthAwarePaginator($episodes->forPage($page, $perPage), $episodes->count(), $perPage, $page, [
            'path' => $request->url(), 'pageName' => $pageName,
        ]))->appends($request->only(['episode', 'envio']))->fragment('temporadas');
    }

    public function saveUpload(Request $request, Publication $publication, MediaRegistration $registration, VodGateway $vod, ?string $title = null): JsonResponse|RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        $data = $request->validate([
            'name' => 'required|string|max:255', 'slug' => $this->slugRules($title),
            'revision' => $title === null ? 'prohibited' : 'required|integer|min:1',
            'type' => $title === null ? 'sometimes|required|in:film,series' : 'exclude',
            'synopsis' => self::SYNOPSIS_RULES,
            'editorial_notes' => 'nullable|string|max:2048', 'image' => 'nullable|'.MediaRegistration::COVER_RULES,
            'video_name' => self::VIDEO_NAME_RULES, 'episode_id' => 'nullable|uuid',
            'embed_url' => 'nullable|string|max:2048|prohibits:video_name',
            'publish' => 'sometimes|boolean',
        ], self::TITLE_MESSAGES + [
            'type.in' => 'Escolha Filme ou Série.',
            'video_name.regex' => self::VIDEO_NAME_MESSAGE,
            'image.uploaded' => 'Envie uma capa de até 768 KiB.',
            'image.max' => 'Envie uma capa de até 768 KiB.',
            'image.dimensions' => 'A capa deve ter até 4096 pixels de largura e de altura.',
            'embed_url.prohibits' => 'Envie um arquivo ou informe o link do player externo.',
        ]);
        $publish = $request->boolean('publish');
        if ($publish) {
            Gate::authorize('editorial', 'publisher');
        }
        abort_if(isset($data['video_name']) && ! $vod->enabled(), 503, 'O provedor de vídeo está indisponível.');
        $embed = isset($data['embed_url']) ? EmbeddedVideo::resolve($data['embed_url'], $request->getHost()) : null;
        if (isset($data['embed_url']) && $embed === null) {
            throw ValidationException::withMessages(['embed_url' => 'Informe um link HTTPS de um provedor permitido.']);
        }
        $id = $title ?? Str::uuid()->toString();
        $episode = $data['episode_id'] ?? null;
        [$version, $message] = DB::transaction(function () use ($request, $publication, $registration, $vod, $title, $data, $actor, $id, $episode, $publish, $embed): array {
            $record = $title === null ? null : $publication->lockTitle($id);
            if ($record !== null) {
                abort_unless($record->revision === (int) $data['revision'], 409, 'A obra foi alterada. Abra o envio novamente.');
            }
            $type = $record->type ?? $data['type'] ?? 'film';
            if ($episode !== null) {
                abort_unless($record?->type === 'series', 422);
                $publication->episode($id, $episode);
            }
            if ($type === 'series' && (isset($data['video_name']) || $embed !== null) && $episode === null) {
                $field = $embed === null ? 'video_name' : 'embed_url';
                throw ValidationException::withMessages([$field => 'Escolha o episódio que vai receber o vídeo.']);
            }

            $metadata = ['editorial_notes' => $data['editorial_notes'] ?? null, 'updated_at' => now()];
            if (array_key_exists('synopsis', $data)) {
                $metadata['synopsis'] = $data['synopsis'] ?? '';
            }
            $editable = $record?->published_at === null || $record->withdrawn_at !== null;
            if ($editable) {
                $metadata += ['name' => $data['name'], 'slug' => $data['slug'], 'search_name' => Catalog::normalize($data['name'])];
            }
            if ($record === null) {
                DB::table('titles')->insert($metadata + ['id' => $id, 'type' => $type, 'created_at' => now()]);
                Audit::record($actor, 'title.created', $id);
            } else {
                DB::table('titles')->where('id', $id)->update($metadata + ['revision' => $record->revision + 1]);
                if (! $publish) {
                    DB::table('pending_publications')->where('title_id', $id)->delete();
                }
                Audit::record($actor, 'title.updated', $id, ['revision' => $record->revision + 1]);
            }
            if ($editable) {
                $this->assignCategories($id, $this->categories($request));
            }

            $coverId = isset($data['image']) ? $registration->register($id, $actor, 'art', 'art', $data['image']->getClientOriginalName(), $data['image']) : null;
            $videoId = null;
            if ($embed !== null) {
                $videoId = $registration->register($id, $actor, 'video', EmbeddedVideo::PROVIDER, $embed['url'], episode: $episode);
            } elseif (isset($data['video_name'])) {
                $videoId = $registration->register($id, $actor, 'video', $vod->provider(), $data['video_name'], episode: $episode);
            }

            $message = $publish
                ? $publication->publishSaved($actor, (int) $request->session()->get('identity.version'), $id, $videoId, $episode)
                : 'Ficha salva.';

            return [$videoId ?? $coverId, $message];
        });

        $destination = route('admin.title', array_filter(['title' => $id, 'episode' => $episode, 'envio' => $version]));
        if ($episode !== null && $version !== null) {
            $destination .= '#episodio-'.$episode;
        }
        if ($publish && isset($data['video_name']) && $version !== null) {
            $request->session()->put("publication.$version", true);
        }
        if ($publish || $version === null) {
            $request->session()->flash('status', $message);
        }

        return $this->uploadResponse($request, $id, $destination, $message, isset($data['video_name']) ? $version : null);
    }

    private function uploadResponse(Request $request, string $title, string $destination, string $message, ?string $video): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'destination' => $destination,
                'ticketUrl' => $video === null ? null : route('admin.video.ticket', ['title' => $title, 'version' => $video]),
                'message' => $message,
            ]);
        }

        return redirect()->to($destination);
    }

    private function creditText(string $credits): string
    {
        return collect(json_decode($credits, true, flags: JSON_THROW_ON_ERROR))
            ->map(function (array $credit): string {
                $fields = [$credit['name']];
                $role = $credit['role'] ?? '';
                $url = $credit['url'] ?? '';
                if ($role !== '' || $url !== '') {
                    $fields[] = $role;
                }
                if ($url !== '') {
                    $fields[] = $url;
                }

                return implode(' | ', $fields);
            })
            ->implode("\n");
    }

    public function create(Request $request): RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        [$data, $categories] = $this->titleMetadata($request);
        $id = Str::uuid()->toString();
        DB::transaction(function () use ($id, $data, $categories, $actor): void {
            DB::table('titles')->insert($data + ['id' => $id, 'created_at' => now()]);
            $this->assignCategories($id, $categories);
            Audit::record($actor, 'title.created', $id);
        });

        return to_route('admin.title', $id);
    }

    public function update(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        [$data, $categories] = $this->titleMetadata($request, $title);
        $revision = (int) $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        DB::transaction(function () use ($publication, $title, $revision, $data, $categories, $actor): void {
            $record = $publication->lockTitle($title);
            abort_unless($record->revision === $revision && ($record->published_at === null || $record->withdrawn_at !== null), 409, 'Retire a publicação antes de editar os metadados.');
            abort_if($record->type !== $data['type'] && DB::table('seasons')->where('title_id', $title)->exists(), 409);
            DB::table('titles')->where('id', $title)->update($data + ['revision' => $revision + 1]);
            DB::table('pending_publications')->where('title_id', $title)->delete();
            $this->assignCategories($title, $categories);
            Audit::record($actor, 'title.updated', $title, ['revision' => $revision + 1]);
        });

        return redirect()->to(route('admin.title', $title).'#metadados');
    }

    public function season(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        $number = (int) $request->validate(['number' => 'required|integer|between:1,999'])['number'];
        DB::transaction(function () use ($publication, $title, $number, $actor): void {
            abort_unless($publication->lockTitle($title)->type === 'series', 422);
            $created = DB::table('seasons')->insertOrIgnore(['title_id' => $title, 'number' => $number]);
            if (! $created) {
                throw ValidationException::withMessages(['number' => 'Já existe uma temporada com esse número nesta série.']);
            }
            $id = DB::table('seasons')->where('title_id', $title)->where('number', $number)->value('id');
            Audit::record($actor, 'season.created', (string) $id);
        });

        return redirect()->to(route('admin.title', $title).'#temporadas');
    }

    public function seasonVisibility(Request $request, string $title, string $season, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $visible = $request->validate(['visible' => 'required|boolean'])['visible'];
        DB::transaction(function () use ($publication, $title, $season, $visible, $actor): void {
            $publication->lockTitle($title);
            $updated = DB::table('seasons')->where('title_id', $title)->where('id', $season)->update(
                $visible ? ['published_at' => now(), 'withdrawn_at' => null] : ['withdrawn_at' => now()]
            );
            abort_unless($updated === 1, 404);
            if (! $visible) {
                DB::table('episodes')->where('season_id', $season)->whereNotNull('published_at')->whereNull('withdrawn_at')
                    ->update(['withdrawn_at' => now(), 'revision' => DB::raw('revision + 1')]);
                DB::table('pending_publications')->where('title_id', $title)->whereIn('video_id', DB::table('media_versions')
                    ->join('episodes', 'episodes.id', '=', 'media_versions.episode_id')->where('episodes.season_id', $season)
                    ->select('media_versions.id'))->delete();
            }
            Audit::record($actor, $visible ? 'season.published' : 'season.withdrawn', $season);
        });

        return redirect()->to(route('admin.title', $title).'#temporadas');
    }

    public function episode(Request $request, string $title, Publication $publication, VodGateway $vod, MediaRegistration $registration): JsonResponse|RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        $data = $request->validate([
            'season_id' => 'required|integer|min:1', 'name' => 'required|string|max:255',
            'number' => 'required|integer|between:1,999', 'duration_seconds' => 'required|integer|between:1,86400',
            'synopsis' => self::SYNOPSIS_RULES,
            'video_name' => self::VIDEO_NAME_RULES,
        ], ['video_name.regex' => self::VIDEO_NAME_MESSAGE]);
        $filename = $data['video_name'] ?? null;
        unset($data['video_name']);
        abort_if($filename !== null && ! $vod->enabled(), 503, 'O provedor de vídeo está indisponível.');
        $data['synopsis'] ??= '';
        $id = Str::uuid()->toString();
        $video = DB::transaction(function () use ($publication, $title, $data, $actor, $id, $filename, $vod, $registration): ?string {
            $publication->lockTitle($title);
            abort_unless(DB::table('seasons')->where('title_id', $title)->where('id', $data['season_id'])->exists(), 404);
            if (! DB::table('episodes')->insertOrIgnore($data + ['id' => $id])) {
                throw ValidationException::withMessages(['number' => 'Já existe um episódio com esse número nesta temporada.']);
            }
            Audit::record($actor, 'episode.created', $id);

            return $filename === null ? null : $registration->register($title, $actor, 'video', $vod->provider(), $filename, episode: $id);
        });

        $destination = route('admin.title', array_filter(['title' => $title, 'episode' => $id, 'envio' => $video])).'#episodio-'.$id;

        return $this->uploadResponse($request, $title, $destination, 'Episódio criado.', $video);
    }

    public function episodeVisibility(Request $request, string $title, string $episode, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $data = $request->validate(['revision' => 'required|integer|min:1', 'video' => 'nullable|uuid']);
        $video = $data['video'] ?? null;
        $publication->publishEpisode($actor, $title, $episode, (int) $data['revision'], $video);

        return redirect()->to(route('admin.title', $title).'#episodio-'.$episode)
            ->with('status', $video === null ? 'Episódio retirado.' : 'Episódio publicado.');
    }

    public function publish(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $data = $request->validate(['revision' => 'required|integer|min:1', 'art' => 'nullable|uuid', 'video' => 'nullable|uuid']);
        $message = $publication->publishTitle($actor, $title, (int) $data['revision'], $data['art'] ?? null, $data['video'] ?? null);

        return redirect()->to(route('admin.title', $title).'#publicacao')->with('status', $message);
    }

    public function withdraw(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $revision = (int) $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        $publication->withdrawTitle($actor, $title, $revision);

        return redirect()->to(route('admin.title', $title).'#publicacao')->with('status', 'Obra retirada do catálogo.');
    }

    /** @return array{array<string, mixed>, list<int>} */
    private function titleMetadata(Request $request, ?string $id = null): array
    {
        try {
            return [$this->titleFields($request, $id), $this->categories($request)];
        } catch (ValidationException $error) {
            $destination = $id === null ? route('admin.new-title') : route('admin.title', $id).'#metadados';

            throw $error->redirectTo($destination);
        }
    }

    /** @return array<string, mixed> */
    private function titleFields(Request $request, ?string $id = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'slug' => $this->slugRules($id),
            'type' => 'required|in:film,series', 'year' => 'required|integer|between:1880,2100',
            'synopsis' => self::SYNOPSIS_RULES, 'duration_seconds' => 'nullable|integer|between:1,86400',
            'art_alt' => 'nullable|string|max:255', 'classification' => 'nullable|in:L,10,12,14,16,18',
            'credits_text' => 'nullable|string|max:5000',
        ], self::TITLE_MESSAGES + [
            'year.between' => 'Informe um ano entre 1880 e 2100.',
            'duration_seconds.between' => 'Informe uma duração entre 1 e 86.400 segundos.',
        ]);
        $credits = [];
        foreach (preg_split('/\R/', $data['credits_text'] ?? '') ?: [] as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$name, $role, $url] = array_pad(array_map(trim(...), explode('|', $line, 3)), 3, '');
            $lineNumber = $index + 1;
            if ($name === '') {
                throw ValidationException::withMessages(['credits_text' => "Informe um nome na linha {$lineNumber} dos créditos."]);
            }
            if ($url !== '' && Catalog::link($url) === null) {
                throw ValidationException::withMessages(['credits_text' => "O link na linha {$lineNumber} dos créditos não é autorizado. Remova o link para salvar o crédito."]);
            }
            $credits[] = ['name' => $name, 'role' => $role !== '' ? $role : null, 'url' => $url !== '' ? $url : null];
        }
        unset($data['credits_text']);
        $data['credits'] = json_encode($credits, JSON_THROW_ON_ERROR);
        if (array_key_exists('synopsis', $data)) {
            $data['synopsis'] ??= '';
        }
        $data['art_alt'] ??= '';
        $data['search_name'] = Catalog::normalize($data['name']);
        $data['updated_at'] = now();

        return $data;
    }

    /** @return list<string|Unique> */
    private function slugRules(?string $id): array
    {
        $slug = Rule::unique('titles', 'slug');
        if ($id !== null) {
            $slug->ignore($id);
        }

        return ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug];
    }

    private function actor(Request $request, string $role): int
    {
        Gate::authorize('editorial', $role);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user->id;
    }

    /** @return list<int> */
    private function categories(Request $request): array
    {
        $data = $request->validate([
            'categories' => 'sometimes|array|list|max:8',
            'categories.*' => 'bail|required|integer|distinct|exists:categories,id',
        ], [
            'categories.array' => 'Escolha as categorias da lista.',
            'categories.max' => 'Selecione até oito categorias.',
            'categories.*.exists' => 'Escolha as categorias da lista.',
        ]);

        return array_map(intval(...), $data['categories'] ?? []);
    }

    /** @param list<int> $categories */
    private function assignCategories(string $id, array $categories): void
    {
        DB::table('category_title')->where('title_id', $id)->delete();
        DB::table('category_title')->insert(array_map(
            fn (int $category): array => ['title_id' => $id, 'category_id' => $category], $categories,
        ));
    }
}
