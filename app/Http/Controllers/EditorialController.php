<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\MediaRegistration;
use App\Editorial\Publication;
use App\Models\User;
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
    private const TITLE_MESSAGES = [
        'name.required' => 'Informe o título da obra.',
        'slug.required' => 'Informe o slug da obra.',
        'slug.regex' => 'Use letras minúsculas sem acentos, números e hífens no slug.',
        'slug.unique' => 'Esse slug já está em uso. Escolha outro para a obra.',
    ];

    public function index(Catalog $catalog): View
    {
        $titles = DB::table('titles')->orderBy('name')->orderBy('id')->paginate(24);
        $covers = $catalog->titles()->whereIn('titles.id', $titles->pluck('id'))->pluck('active_art_id', 'id');

        return view('admin.index', compact('titles', 'covers'));
    }

    public function show(Request $request, VodGateway $vod, Publication $publication, ?string $title = null): View|RedirectResponse
    {
        if ($title === null) {
            Gate::authorize('editorial', 'editor');

            return view('admin.title', compact('vod'));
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
        $categoryText = $this->categoryText($title);
        $versions = DB::table('media_versions')->where('title_id', $title)->orWhereIn('episode_id', $episodes->pluck('id'))
            ->orderByRaw('created_at DESC NULLS LAST')->orderBy('id')->get();
        $attachmentId = $request->query('envio');
        $attachment = is_string($attachmentId) ? $versions->firstWhere('id', $attachmentId) : null;
        $latestVideo = $record->type === 'film' ? $versions->firstWhere('kind', 'video') : null;
        $publicationOptions = Gate::allows('editorial', 'publisher') ? $publication->options($record) : null;
        $creditText = $this->creditText($record->credits);

        return view('admin.title', compact('record', 'seasons', 'episodes', 'versions', 'vod', 'categoryText', 'creditText', 'attachment', 'latestVideo', 'publicationOptions'));
    }

    public function saveUpload(Request $request, Publication $publication, MediaRegistration $registration, VodGateway $vod, ?string $title = null): JsonResponse|RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        $data = $request->validate([
            'name' => 'required|string|max:255', 'slug' => $this->slugRules($title),
            'revision' => $title === null ? 'prohibited' : 'required|integer|min:1',
            'editorial_notes' => 'nullable|string|max:2048', 'image' => 'nullable|'.MediaRegistration::COVER_RULES,
            'video_name' => ['nullable', 'string', 'max:255', 'regex:/\.mp4$/iD'], 'episode_id' => 'nullable|uuid',
        ], self::TITLE_MESSAGES + [
            'video_name.regex' => 'Escolha um vídeo no formato MP4.',
            'image.uploaded' => 'Envie uma capa de até 768 KiB.',
            'image.max' => 'Envie uma capa de até 768 KiB.',
            'image.dimensions' => 'A capa deve ter até 4096 pixels de largura e de altura.',
        ]);
        abort_if(isset($data['video_name']) && ! $vod->enabled(), 503, 'O provedor de vídeo está indisponível.');
        $id = $title ?? Str::uuid()->toString();
        $episode = $data['episode_id'] ?? null;
        $version = DB::transaction(function () use ($request, $publication, $registration, $vod, $title, $data, $actor, $id, $episode): ?string {
            $record = $title === null ? null : $publication->lockTitle($id);
            if ($record !== null) {
                abort_unless($record->revision === (int) $data['revision'], 409, 'A obra foi alterada. Abra o envio novamente.');
            }
            if ($episode !== null) {
                abort_unless($record?->type === 'series', 422);
                $publication->episode($id, $episode);
            }
            if ($record?->type === 'series' && isset($data['video_name']) && $episode === null) {
                throw ValidationException::withMessages(['video_name' => 'Escolha o episódio que vai receber o vídeo.']);
            }

            $metadata = ['editorial_notes' => $data['editorial_notes'] ?? null, 'updated_at' => now()];
            $editable = $record?->published_at === null || $record->withdrawn_at !== null;
            if ($editable) {
                $metadata += ['name' => $data['name'], 'slug' => $data['slug'], 'search_name' => Catalog::normalize($data['name'])];
            }
            if ($record === null) {
                DB::table('titles')->insert($metadata + ['id' => $id, 'type' => 'film', 'created_at' => now()]);
                Audit::record($actor, 'title.created', $id);
            } else {
                DB::table('titles')->where('id', $id)->update($metadata + ['revision' => $record->revision + 1]);
                Audit::record($actor, 'title.updated', $id, ['revision' => $record->revision + 1]);
            }
            if ($editable) {
                $this->assignCategories($id, $this->categories($request));
            }

            $coverId = isset($data['image']) ? $registration->register($id, $actor, 'art', 'art', $data['image']->getClientOriginalName(), $data['image']) : null;
            $videoId = isset($data['video_name']) ? $registration->register($id, $actor, 'video', $vod->provider(), $data['video_name'], episode: $episode) : null;

            return $videoId ?? $coverId;
        });

        $destination = route('admin.title', array_filter(['title' => $id, 'episode' => $episode, 'envio' => $version]));
        if ($version === null) {
            $request->session()->flash('status', 'Ficha salva.');
        }
        if ($request->expectsJson()) {
            return response()->json([
                'destination' => $destination,
                'ticketUrl' => isset($data['video_name']) ? route('admin.video.ticket', ['title' => $id, 'version' => $version]) : null,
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
            $id = DB::table('seasons')->insertGetId(['title_id' => $title, 'number' => $number]);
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
            'synopsis' => 'nullable|string|max:4000',
        ]);
        $data['synopsis'] ??= '';
        DB::transaction(function () use ($publication, $title, $data, $actor): void {
            $publication->lockTitle($title);
            abort_unless(DB::table('seasons')->where('title_id', $title)->where('id', $data['season_id'])->exists(), 404);
            $id = Str::uuid()->toString();
            DB::table('episodes')->insert($data + ['id' => $id]);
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

    /** @return array{array<string, mixed>, list<string>} */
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
            'synopsis' => 'nullable|string|max:4000', 'duration_seconds' => 'nullable|integer|between:1,86400',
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
        $data['synopsis'] ??= '';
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

    /** @return list<string> */
    private function categories(Request $request): array
    {
        $data = $request->validate(['categories' => 'nullable|string|max:320']);
        $items = array_values(array_filter(array_map(trim(...), explode(',', $data['categories'] ?? ''))));
        if (count($items) > 8) {
            throw ValidationException::withMessages(['categories' => 'Informe até oito categorias separadas por vírgulas.']);
        }

        return $items;
    }

    private function categoryText(string $title): string
    {
        return DB::table('categories')->join('category_title', 'categories.id', '=', 'category_title.category_id')
            ->where('category_title.title_id', $title)->orderBy('categories.name')->pluck('categories.name')->implode(', ');
    }

    /** @param list<string> $categories */
    private function assignCategories(string $id, array $categories): void
    {
        DB::table('category_title')->where('title_id', $id)->delete();
        foreach ($categories as $name) {
            $slug = Str::slug($name);
            if ($slug !== '') {
                DB::table('categories')->insertOrIgnore(['slug' => $slug, 'name' => $name]);
                DB::table('category_title')->insertOrIgnore([
                    'title_id' => $id, 'category_id' => DB::table('categories')->where('slug', $slug)->value('id'),
                ]);
            }
        }
    }
}
