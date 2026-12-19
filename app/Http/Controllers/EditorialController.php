<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

final class EditorialController
{
    private const SYNOPSIS_RULES = 'nullable|string|max:4000';

    private const TITLE_MESSAGES = [
        'name.required' => 'Informe o título da obra.',
        'slug.required' => 'Informe o slug da obra.',
        'slug.regex' => 'Use letras minúsculas sem acentos, números e hífens no slug.',
        'slug.unique' => 'Esse slug já está em uso. Escolha outro para a obra.',
    ];

    public function index(Request $request, Catalog $catalog): View
    {
        $term = $request->query('q') ?? '';
        abort_unless(is_string($term) && mb_strlen($term) <= 255, 422);
        $term = trim($term);
        $search = Catalog::normalize($term);
        $titles = DB::table('titles')
            ->select(['id', 'name', 'type', 'year', 'published_at', 'withdrawn_at'])
            ->when($term !== '', fn ($query) => $query->whereRaw(
                '(strpos(search_name, ?) > 0 OR strpos(slug, ?) > 0)', [$search, $search]
            ))
            ->orderBy('name')->orderBy('id')->paginate(24)->appends(['q' => $term]);
        $covers = $catalog->titles()->whereIn('titles.id', $titles->pluck('id'))->pluck('active_art_id', 'id');

        $total = $titles->total();
        $summary = $term !== ''
            ? ($total === 1 ? '1 resultado' : $total.' resultados')
            : ($total === 1 ? '1 obra cadastrada' : $total.' obras cadastradas');

        return view($request->ajax() ? 'admin.work-results' : 'admin.index', compact('titles', 'covers', 'term', 'summary'));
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
        $versions = DB::table('media_versions')->where('title_id', $title)->orWhereIn('episode_id', $episodes->pluck('id'))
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
            || ($video === $focus && $video->state !== 'ready'));
        $captionVersions = $videos->where('state', 'ready')->where('provider', '!=', EmbeddedVideo::PROVIDER);
        $tracks = DB::table('caption_tracks')->whereIn('version_id', $captionVersions->pluck('id'))
            ->get(['version_id', 'source_ref', 'withdrawn_at', 'needs_review'])->keyBy('version_id');
        $publicationOptions = Gate::allows('editorial', 'publisher') ? $publication->options($record) : null;
        $pendingVideos = DB::table('pending_publications')->where('title_id', $title)
            ->where('title_revision', $record->revision)->pluck('video_id');
        $creditText = $this->creditText($record->credits);

        return view('admin.title', compact('record', 'seasons', 'episodes', 'versions', 'vod', 'categoryOptions', 'categoryIds', 'categoryText', 'creditText', 'videoStatuses', 'captionVersions', 'tracks', 'publicationOptions', 'pendingVideos'));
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
            'video_name' => ['nullable', 'string', 'max:255', 'regex:/\.(mp4|mkv)$/iD'], 'episode_id' => 'nullable|uuid',
            'embed_url' => 'nullable|string|max:2048|prohibits:video_name',
            'publish' => 'sometimes|boolean',
        ], self::TITLE_MESSAGES + [
            'type.in' => 'Escolha Filme ou Série.',
            'video_name.regex' => 'Escolha um vídeo no formato MP4 ou MKV.',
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
        if ($publish && isset($data['video_name']) && $version !== null) {
            $request->session()->put("publication.$version", true);
        }
        if ($publish || $version === null) {
            $request->session()->flash('status', $message);
        }
        if ($request->expectsJson()) {
            return response()->json([
                'destination' => $destination,
                'ticketUrl' => isset($data['video_name']) ? route('admin.video.ticket', ['title' => $id, 'version' => $version]) : null,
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

    public function episode(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        $data = $request->validate([
            'season_id' => 'required|integer|min:1', 'name' => 'required|string|max:255',
            'number' => 'required|integer|between:1,999', 'duration_seconds' => 'required|integer|between:1,86400',
            'synopsis' => self::SYNOPSIS_RULES,
        ]);
        $data['synopsis'] ??= '';
        DB::transaction(function () use ($publication, $title, $data, $actor): void {
            $publication->lockTitle($title);
            abort_unless(DB::table('seasons')->where('title_id', $title)->where('id', $data['season_id'])->exists(), 404);
            $id = Str::uuid()->toString();
            if (! DB::table('episodes')->insertOrIgnore($data + ['id' => $id])) {
                throw ValidationException::withMessages(['number' => 'Já existe um episódio com esse número nesta temporada.']);
            }
            Audit::record($actor, 'episode.created', $id);
        });

        return redirect()->to(route('admin.title', $title).'#temporadas');
    }

    public function episodeVisibility(Request $request, string $title, string $episode, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $data = $request->validate(['revision' => 'required|integer|min:1', 'video' => 'nullable|uuid']);
        $publication->publishEpisode($actor, $title, $episode, (int) $data['revision'], $data['video'] ?? null);

        return redirect()->to(route('admin.title', $title).'#temporadas');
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
