<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CatalogController
{
    public function index(Request $request, Catalog $catalog): View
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
        $eligible = $catalog->titles();

        $results = $this->matching(clone $eligible, $term)
            ->when($section === 'Filmes' || $section === 'Curtas', fn (Builder $query) => $query->where('titles.type', 'film'))
            ->when($section === 'Séries', fn (Builder $query) => $query->where('titles.type', 'series'))
            ->when($section === 'Curtas', fn (Builder $query) => $query->where('titles.duration_seconds', '<=', 40 * 60))
            ->when($category !== '', function (Builder $query) use ($category): void {
                $query->whereExists(DB::table('category_title')->selectRaw('1')->join('categories', 'category_title.category_id', '=', 'categories.id')
                    ->whereColumn('category_title.title_id', 'titles.id')->where('categories.slug', $category));
            });
        $results = match ($sort) {
            'name' => $results->orderBy('search_name')->orderBy('titles.id'),
            'recent' => $results->orderByDesc('published_at')->orderBy('titles.id'),
            default => $this->featuredOrder($results),
        };
        $categories = DB::table('categories')->orderBy('categories.name');
        if ($home) {
            $cards = ['titles.id', 'legacy_id', 'slug', 'name', 'type', 'year', 'duration_seconds',
                'active_art_id', 'synopsis', 'classification'];
            $titles = $results->limit(24)->get($cards);
            $highlights = $sort === 'selection' ? $titles->take(8) : $this->featuredOrder(clone $eligible)->limit(8)->get($cards);

            // Reuse the selection only if the complete catalog fits on this page.
            $complete = $titles->count() < 24;
            $shorts = $complete && $sort === 'selection'
                ? $titles->where('type', 'film')->whereNotNull('duration_seconds')->where('duration_seconds', '<=', 2400)->take(18)
                : $this->featuredOrder(clone $eligible)->where('titles.type', 'film')
                    ->where('titles.duration_seconds', '<=', 2400)->limit(18)->get($cards);

            $art = $complete ? DB::table('titles')->whereIn('titles.id', $titles->pluck('id')) : clone $eligible;
            $collections = $this->featuredOrder($art->join('category_title', 'category_title.title_id', '=', 'titles.id')
                ->join('categories', 'categories.id', '=', 'category_title.category_id')
                ->distinct('categories.name', 'categories.id')->orderBy('categories.name')->orderBy('categories.id'))
                ->limit(8)->get(['categories.*', 'titles.active_art_id as art_id']);

            return view('catalog.home', compact('highlights', 'titles', 'shorts', 'collections'));
        }

        $titles = $results->paginate(24)->appends($request->only('q', 'category', 'sort'));
        $categories = $categories->whereExists(DB::table('category_title')->selectRaw('1')
            ->whereColumn('category_title.category_id', 'categories.id')
            ->whereIn('category_title.title_id', (clone $eligible)->select('titles.id')))->get();
        $alternatives = null;
        if ($request->routeIs('catalog.search') && $titles->total() === 0 && ($term !== '' || $category !== '')) {
            $alternatives = $this->searchAlternatives($eligible, $term, $category);
        }

        return view('catalog.browse', compact('titles', 'categories', 'term', 'category', 'section', 'sort', 'alternatives'));
    }

    public function highlights(Request $request, Catalog $catalog): View
    {
        $titles = $this->featuredOrder($catalog->titles())->limit(8)->get(['id']);

        return view('catalog.highlight-ids', compact('titles'));
    }

    public function suggestions(Request $request, Catalog $catalog): View
    {
        $term = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $eligible = $catalog->titles();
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
        $title = $catalog->title($slug);
        $categories = DB::table('categories')->join('category_title', 'categories.id', '=', 'category_title.category_id')
            ->where('category_title.title_id', $title->id)->orderBy('categories.name')->get(['categories.slug', 'categories.name']);
        $seasons = collect();
        $season = null;
        $episodes = null;
        if ($title->type === 'series') {
            $eligible = $catalog->episodes()->where('seasons.title_id', $title->id);
            $seasons = (clone $eligible)->select('seasons.number')->selectRaw('count(*) as episode_count')
                ->groupBy('seasons.number')->orderBy('seasons.number')->get()->keyBy('number');
            $season = $seasons->get($request->integer('temporada')) ?? $seasons->first();
            if ($season !== null) {
                $perPage = 4;
                $total = (int) $season->episode_count;
                $page = max(1, min($request->integer('pagina', 1), (int) ceil($total / $perPage)));
                $episodes = $eligible->where('seasons.number', $season->number)->orderBy('episodes.number')->orderBy('episodes.id')
                    ->paginate($perPage, ['episodes.id', 'episodes.number', 'episodes.name', 'episodes.synopsis'], 'pagina', $page, $total)
                    ->appends(['temporada' => $season->number])->fragment('episodes-title');
            }
        }

        $related = $this->featuredOrder($catalog->titles())->where('titles.id', '!=', $title->id)
            ->where(fn (Builder $query) => $query->where('titles.type', $title->type)->orWhereExists(
                DB::table('category_title as related_category')->selectRaw('1')->whereColumn('related_category.title_id', 'titles.id')
                    ->whereIn('related_category.category_id', DB::table('category_title')->select('category_id')->where('title_id', $title->id))
            ))->limit(12)->get();

        return view('catalog.title', compact('title', 'categories', 'episodes', 'seasons', 'season', 'related'));
    }

    public function library(Request $request, Catalog $catalog): View
    {
        $titles = $catalog->titles()->orderBy('name')->get(['id', 'legacy_id', 'slug', 'name', 'type', 'year', 'duration_seconds', 'active_art_id', 'art_alt']);

        return view('catalog.library', compact('titles'));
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
