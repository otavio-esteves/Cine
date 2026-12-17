<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\Publication;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class EditorialController
{
    public function index(): View
    {
        return view('admin.index', ['titles' => DB::table('titles')->orderBy('name')->paginate(24)]);
    }

    public function show(string $title): View
    {
        $record = DB::table('titles')->where('id', $title)->first();
        abort_if($record === null, 404);
        $seasons = DB::table('seasons')->where('title_id', $title)->orderBy('number')->get();
        $episodes = DB::table('episodes')->whereIn('season_id', $seasons->pluck('id'))->orderBy('number')->get();
        $versions = DB::table('media_versions')->where('title_id', $title)->orWhereIn('episode_id', $episodes->pluck('id'))->orderByDesc('created_at')->get();
        $captionTracks = DB::table('caption_tracks')->whereIn('version_id', $versions->pluck('id'))
            ->get(['version_id', 'sha256', 'reviewed_at', 'rights_ref', 'revoked_at'])->keyBy('version_id');
        $categoryText = DB::table('categories')->join('category_title', 'categories.id', '=', 'category_title.category_id')
            ->where('category_title.title_id', $title)->orderBy('categories.name')->pluck('categories.name')->implode(', ');
        $creditText = collect(json_decode($record->credits, true, flags: JSON_THROW_ON_ERROR))
            ->map(fn (array $credit) => implode(' | ', array_filter([$credit['name'], $credit['role'], $credit['url'] ?? null])))
            ->implode("\n");

        return view('admin.title', compact('record', 'seasons', 'episodes', 'versions', 'captionTracks', 'categoryText', 'creditText'));
    }

    public function create(Request $request): RedirectResponse
    {
        $actor = $this->actor($request, 'editor');
        $data = $this->titleFields($request);
        $categories = $this->categories($request);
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
        $data = $this->titleFields($request, $title);
        $categories = $this->categories($request);
        $revision = (int) $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        DB::transaction(function () use ($publication, $title, $revision, $data, $categories, $actor): void {
            $record = $publication->lockTitle($title);
            abort_unless($record->revision === $revision && ($record->published_at === null || $record->withdrawn_at !== null), 409, 'Retire a publicação antes de editar os metadados.');
            abort_if($record->type !== $data['type'] && DB::table('seasons')->where('title_id', $title)->exists(), 409);
            DB::table('titles')->where('id', $title)->update($data + ['revision' => $revision + 1]);
            $this->assignCategories($title, $categories);
            Audit::record($actor, 'title.updated', $title, ['revision' => $revision + 1]);
        });

        return to_route('admin.title', $title);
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

        return to_route('admin.title', $title);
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

        return to_route('admin.title', $title);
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

        return to_route('admin.title', $title);
    }

    public function episodeVisibility(Request $request, string $title, string $episode, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $data = $request->validate(['revision' => 'required|integer|min:1', 'video' => 'nullable|uuid']);
        $publication->publishEpisode($actor, $title, $episode, (int) $data['revision'], $data['video'] ?? null);

        return to_route('admin.title', $title);
    }

    public function publish(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $data = $request->validate(['revision' => 'required|integer|min:1', 'art' => 'required|uuid', 'video' => 'nullable|uuid']);
        $publication->publishTitle($actor, $title, (int) $data['revision'], $data['art'], $data['video'] ?? null);

        return to_route('admin.title', $title);
    }

    public function withdraw(Request $request, string $title, Publication $publication): RedirectResponse
    {
        $actor = $this->actor($request, 'publisher');
        $revision = (int) $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        $publication->withdrawTitle($actor, $title, $revision);

        return to_route('admin.title', $title);
    }

    /** @return array<string, mixed> */
    private function titleFields(Request $request, ?string $id = null): array
    {
        $slug = Rule::unique('titles', 'slug');
        if ($id !== null) {
            $slug->ignore($id);
        }
        $data = $request->validate([
            'name' => 'required|string|max:255', 'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug],
            'type' => 'required|in:film,series', 'year' => 'required|integer|between:1880,2100',
            'synopsis' => 'nullable|string|max:4000', 'duration_seconds' => 'nullable|integer|between:1,86400',
            'art_alt' => 'nullable|string|max:255', 'classification' => 'nullable|in:L,10,12,14,16,18',
            'credits_text' => 'nullable|string|max:5000',
        ]);
        $credits = [];
        foreach (preg_split('/\R/', trim($data['credits_text'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            [$name, $role, $url] = array_pad(array_map(trim(...), explode('|', $line, 3)), 3, '');
            abort_if($name === '' || $role === '' || ($url !== '' && Catalog::link($url) === null), 422, 'Informe nome e função em cada crédito e use links autorizados.');
            $credits[] = ['name' => $name, 'role' => $role, 'url' => $url ?: null];
        }
        unset($data['credits_text']);
        $data['credits'] = json_encode($credits, JSON_THROW_ON_ERROR);
        $data['synopsis'] ??= '';
        $data['art_alt'] ??= '';
        $data['search_name'] = Catalog::normalize($data['name']);
        $data['updated_at'] = now();

        return $data;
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
        abort_if(count($items) > 8, 422, 'Informe até oito categorias.');

        return $items;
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
