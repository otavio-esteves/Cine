<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Catalog\HomeTimeline;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class CatalogController
{
    public function licenses(): View
    {
        $usesTmdb = DB::table('titles')->where('legacy_id', 'like', 'tmdb-%')->exists();

        return view('catalog.licenses', compact('usesTmdb'));
    }

    public function index(Request $request, Catalog $catalog, HomeTimeline $feed): View
    {
        $validation = Validator::make($request->only('q', 'category', 'sort', 'page'), [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'sort' => ['nullable', 'in:selection,recent,name'],
        ]);
        abort_if($validation->fails(), 422, 'Consulte com um título, uma categoria e uma página válidos.');
        $input = $validation->validated();
        $term = $input['q'] ?? '';
        $category = $input['category'] ?? '';
        $sort = $input['sort'] ?? 'selection';
        $home = $request->routeIs('catalog.home') && $term === '' && $category === '' && (int) ($input['page'] ?? 1) === 1;
        $section = match ($request->route()?->getName()) {
            'catalog.films' => 'Filmes',
            'catalog.series' => 'Séries',
            'catalog.shorts' => 'Curtas',
            default => $term === '' ? 'Explorar' : 'Resultados da busca',
        };
        if ($home) {
            $landing = $feed->home($catalog, $sort);
            $filmIds = $landing['highlights']->where('type', 'film')->pluck('id');
            $playableFilms = ($catalog->previewEnabled() && $filmIds->isNotEmpty()
                ? $catalog->titles()->whereIn('titles.id', $filmIds)->pluck('id')
                : $filmIds)->flip();

            return view('catalog.home', $landing + compact('playableFilms'));
        }

        $eligible = $catalog->visibleTitles();
        $cardColumns = ['titles.id', 'legacy_id', 'slug', 'name', 'type', 'year', 'active_art_id'];
        $results = $this->matching(clone $eligible, $term)
            ->when($section === 'Filmes' || $section === 'Curtas', fn (Builder $query) => $query->where('titles.type', 'film'))
            ->when($section === 'Séries', fn (Builder $query) => $query->where('titles.type', 'series'))
            ->when($section === 'Curtas', fn (Builder $query) => $catalog->withFilmVideo($query)
                ->whereRaw(Catalog::FILM_DURATION.' <= ?', [2400]))
            ->when($category !== '', function (Builder $query) use ($category): void {
                $query->whereExists(DB::table('category_title')->selectRaw('1')->join('categories', 'category_title.category_id', '=', 'categories.id')
                    ->whereColumn('category_title.title_id', 'titles.id')->where('categories.slug', $category));
            });
        $results = match ($sort) {
            'name' => $results->orderBy('search_name')->orderBy('titles.id'),
            'recent' => $results->orderByDesc('published_at')->orderBy('titles.id'),
            default => $this->featuredOrder($results),
        };
        $filters = $request->only('q', 'category', 'sort');
        if ($request->ajax()) {
            $titles = $results->simplePaginate(24, $cardColumns)->appends($filters);

            return view('catalog.browse-items', compact('titles', 'section'));
        }

        $titles = $results->paginate(24, $cardColumns)->appends($filters);
        $categories = DB::table('categories')->orderBy('categories.name')->whereExists(DB::table('category_title')->selectRaw('1')
            ->whereColumn('category_title.category_id', 'categories.id')
            ->whereIn('category_title.title_id', (clone $eligible)->select('titles.id')))->get();
        $alternatives = null;
        if ($request->routeIs('catalog.search') && $titles->total() === 0 && ($term !== '' || $category !== '')) {
            $alternatives = $this->searchAlternatives($eligible, $term, $category);
        }

        return view('catalog.browse', compact('titles', 'categories', 'term', 'category', 'section', 'sort', 'alternatives'));
    }

    public function timeline(Request $request, Catalog $catalog, HomeTimeline $feed): View|RedirectResponse
    {
        if (! $request->ajax()) {
            return to_route('catalog.browse');
        }
        $data = $request->validate([
            'page' => 'required|integer|min:2|max:2147483646',
            'offset' => 'required|integer|min:0|max:1000000',
            'sort' => 'nullable|in:selection,recent,name',
        ]);
        $timeline = $feed->page($catalog, (int) $data['page'], (int) $data['offset'], $data['sort'] ?? 'selection');

        return view('catalog.timeline-items', compact('timeline'));
    }

    public function highlights(Request $request, Catalog $catalog): View
    {
        $titles = $this->featuredOrder($catalog->visibleTitles())->limit(8)->get(['id']);

        return view('catalog.highlight-ids', compact('titles'));
    }

    public function suggestions(Request $request, Catalog $catalog): View
    {
        $term = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $eligible = $catalog->visibleTitles();
        $titles = $this->featuredOrder($this->matching(clone $eligible, $term))->limit(6)->get();
        $hasMatches = $titles->isNotEmpty();
        $heading = $term === '' ? 'Destaques do catálogo' : 'Resultados da busca';
        if ($term !== '' && ! $hasMatches) {
            ['titles' => $titles, 'heading' => $heading] = $this->searchAlternatives($eligible, $term);
        }

        return view('catalog.suggestions', compact('titles', 'term', 'hasMatches', 'heading'));
    }

    public function show(Request $request, string $slug, Catalog $catalog): View
    {
        $title = $catalog->withFilmVideo($catalog->visibleTitles())->where('titles.slug', $slug)
            ->select('titles.*')->selectRaw(Catalog::FILM_DURATION.' as playback_duration_seconds')->first();
        abort_if($title === null, 404);
        $title->duration_seconds = $title->playback_duration_seconds;
        $preview = $catalog->previewEnabled();
        $canWatchTitle = ! $preview || $catalog->titles()->where('titles.id', $title->id)->exists();
        $seasons = collect();
        $season = null;
        $episodes = null;
        $playableEpisodes = collect();
        if ($title->type === 'series') {
            $previewEpisodes = $preview && str_starts_with((string) $title->legacy_id, 'tmdb-tv-');
            $eligible = $catalog->episodes($previewEpisodes)->where('seasons.title_id', $title->id);
            $perPage = 12;
            $episodeColumns = ['episodes.id', 'episodes.number', 'episodes.name', 'episodes.tmdb_still_path'];
            $number = $request->integer('temporada');
            if ($request->ajax()) {
                $page = max(1, min(10000, $request->integer('pagina', 1)));
                $episodes = $eligible->where('seasons.number', $number)->orderBy('episodes.number')->orderBy('episodes.id')
                    ->simplePaginate($perPage, $episodeColumns, 'pagina', $page)
                    ->appends(['temporada' => $number])->fragment('episodes-title');
                if ($canWatchTitle) {
                    $playableEpisodes = $this->playableEpisodes($catalog, collect($episodes->items())->pluck('id'), $previewEpisodes);
                }

                return view('catalog.episode-items', compact('title', 'episodes', 'playableEpisodes'));
            }

            $seasons = (clone $eligible)->select('seasons.number')->selectRaw('count(*) as episode_count')
                ->groupBy('seasons.number')->orderBy('seasons.number')->get()->keyBy('number');
            $season = $seasons->get($number) ?? $seasons->first();
            if ($season !== null) {
                $total = (int) $season->episode_count;
                $page = max(1, min($request->integer('pagina', 1), (int) ceil($total / $perPage)));
                $episodes = $eligible->where('seasons.number', $season->number)->orderBy('episodes.number')->orderBy('episodes.id')
                    ->paginate($perPage, $episodeColumns, 'pagina', $page, $total)
                    ->appends(['temporada' => $season->number])->fragment('episodes-title');
                if ($canWatchTitle) {
                    $playableEpisodes = $this->playableEpisodes($catalog, collect($episodes->items())->pluck('id'), $previewEpisodes);
                }
            }
        }

        $canWatchFilm = $title->type === 'film' && $canWatchTitle;
        $categories = DB::table('categories')->join('category_title', 'categories.id', '=', 'category_title.category_id')
            ->where('category_title.title_id', $title->id)->orderBy('categories.name')->get(['categories.slug', 'categories.name']);
        $related = $this->featuredOrder($catalog->visibleTitles())->where('titles.id', '!=', $title->id)
            ->where(fn (Builder $query) => $query->where('titles.type', $title->type)->orWhereExists(
                DB::table('category_title as related_category')->selectRaw('1')->whereColumn('related_category.title_id', 'titles.id')
                    ->whereIn('related_category.category_id', DB::table('category_title')->select('category_id')->where('title_id', $title->id))
            ))->limit(12)->get();

        return view('catalog.title', compact('title', 'categories', 'episodes', 'seasons', 'season', 'related', 'canWatchFilm', 'playableEpisodes'));
    }

    private function playableEpisodes(Catalog $catalog, Collection $ids, bool $preview): Collection
    {
        return ($preview ? $catalog->episodes()->whereIn('episodes.id', $ids)->pluck('episodes.id') : $ids)->flip();
    }

    public function library(): View
    {
        return view('catalog.library');
    }

    public function libraryItems(Request $request, Catalog $catalog): View
    {
        $ids = $request->validate(['ids' => 'required|array|list|max:50', 'ids.*' => 'required|string|distinct|regex:/\A[a-z0-9-]{1,120}\z/'])['ids'];
        $uuids = array_filter($ids, Str::isUuid(...));
        $titles = $catalog->visibleTitles()->where(fn (Builder $query) => $query
            ->whereIn('titles.id', $uuids)->orWhereIn('titles.legacy_id', $ids))->get([
                'id', 'legacy_id', 'slug', 'name', 'type', 'year', 'duration_seconds', 'active_art_id', 'art_alt', 'imdb_id', 'imdb_rating',
            ]);
        $byId = $titles->keyBy('id');
        $byLegacy = $titles->whereNotNull('legacy_id')->keyBy('legacy_id');
        $matches = collect($ids)->map(fn (string $id) => $byId->get($id) ?? $byLegacy->get($id))->filter()->unique('id');

        return view('catalog.library-items', ['titles' => $matches]);
    }

    public function legacy(Request $request, string $id, Catalog $catalog): RedirectResponse
    {
        $slug = $catalog->titles()->where('legacy_id', $id)->value('slug');

        return is_string($slug) ? to_route('catalog.title', $slug) : to_route('catalog.home');
    }

    private function featuredOrder(Builder $query): Builder
    {
        return $query->orderBy('highlight_rank')->orderByDesc('published_at')->orderBy('titles.id');
    }

    private function matching(Builder $query, string $term): Builder
    {
        return $query->when($term !== '', fn (Builder $titles) => $titles->whereRaw('strpos(titles.search_name, ?) > 0', [Catalog::normalize($term)]));
    }

    /** @return array{titles: Collection<int, \stdClass>, heading: string} */
    private function searchAlternatives(Builder $eligible, string $term, string $category = ''): array
    {
        preg_match_all('/[a-z0-9]{3,}/', Catalog::normalize($term), $matches);
        $words = array_slice(array_values(array_diff(array_unique($matches[0]), ['com', 'das', 'dos', 'para', 'por', 'que', 'uma'])), 0, 6);
        $scores = ['0'];
        $bindings = [];
        foreach ($words as $word) {
            $prefix = substr($word, 0, max(4, (int) ceil(strlen($word) / 2)));
            $scores[] = "CASE WHEN strpos(titles.search_name, ?) > 0 THEN 4 WHEN strpos(' ' || titles.search_name, ?) > 0 THEN 1 ELSE 0 END";
            array_push($bindings, $word, ' '.$prefix);
        }

        $genres = array_filter([...$words, implode('-', $words), $category], fn (string $slug) => $slug !== '');
        if ($genres !== []) {
            $hasGenre = DB::table('category_title')->join('categories', 'categories.id', '=', 'category_title.category_id')
                ->whereColumn('category_title.title_id', 'titles.id')->whereIn('categories.slug', array_unique($genres));
            $scores[] = 'CASE WHEN EXISTS ('.$hasGenre->toSql().') THEN 3 ELSE 0 END';
            array_push($bindings, ...$hasGenre->getBindings());
        }

        $candidates = $this->featuredOrder($eligible->select('titles.*')
            ->selectRaw(implode(' + ', $scores).' as related_score', $bindings)->orderByDesc('related_score'))->limit(6)->get();
        $related = $candidates->where('related_score', '>', 0);

        return $related->isNotEmpty()
            ? ['titles' => $related, 'heading' => 'Títulos relacionados']
            : ['titles' => $candidates, 'heading' => 'Destaques do catálogo'];
    }
}
