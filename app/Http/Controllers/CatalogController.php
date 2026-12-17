<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $titles = $results->paginate(24)->appends($request->only('q', 'category', 'sort'));
        $categories = DB::table('categories')->whereExists(DB::table('category_title')->selectRaw('1')
            ->whereColumn('category_title.category_id', 'categories.id')
            ->whereIn('category_title.title_id', (clone $eligible)->select('titles.id')))->orderBy('name');

        if ($home) {
            $collectionArt = $this->featuredOrder(clone $eligible)->select('titles.active_art_id')->whereExists(
                DB::table('category_title')->selectRaw('1')->whereColumn('category_title.title_id', 'titles.id')
                    ->whereColumn('category_title.category_id', 'categories.id')
            )->limit(1);

            return view('catalog.home', [
                'highlights' => $this->featuredOrder(clone $eligible)->limit(8)->get(),
                'titles' => $titles->getCollection(),
                'shorts' => $this->featuredOrder(clone $eligible)->where('titles.type', 'film')
                    ->where('titles.duration_seconds', '<=', 40 * 60)->limit(18)->get(),
                'collections' => $categories->select('categories.*')->addSelect(['art_id' => $collectionArt])->limit(8)->get(),
            ]);
        }

        $categories = $categories->get();

        return view('catalog.browse', compact('titles', 'categories', 'term', 'category', 'section', 'sort'));
    }

    public function highlights(Catalog $catalog): View
    {
        $titles = $this->featuredOrder($catalog->titles())->limit(8)->get(['id']);

        return view('catalog.highlight-ids', compact('titles'));
    }

    public function suggestions(Request $request, Catalog $catalog): View
    {
        $term = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $titles = $this->featuredOrder($this->matching($catalog->titles(), $term))->limit(6)->get();

        return view('catalog.suggestions', compact('titles', 'term'));
    }

    public function show(string $slug, Catalog $catalog): View
    {
        $title = $catalog->title($slug);
        $categories = DB::table('categories')->join('category_title', 'categories.id', '=', 'category_title.category_id')
            ->where('category_title.title_id', $title->id)->orderBy('categories.name')->get(['categories.name']);
        $episodes = $title->type === 'series'
            ? $catalog->episodes()->where('seasons.title_id', $title->id)->orderBy('seasons.number')->orderBy('episodes.number')->orderBy('episodes.id')
                ->get(['episodes.*', 'seasons.number as season_number'])
            : collect();

        $related = $this->featuredOrder($catalog->titles())->where('titles.id', '!=', $title->id)
            ->where(fn (Builder $query) => $query->where('titles.type', $title->type)->orWhereExists(
                DB::table('category_title as related_category')->selectRaw('1')->whereColumn('related_category.title_id', 'titles.id')
                    ->whereIn('related_category.category_id', DB::table('category_title')->select('category_id')->where('title_id', $title->id))
            ))->limit(12)->get();

        return view('catalog.title', compact('title', 'categories', 'episodes', 'related'));
    }

    public function library(Catalog $catalog): View
    {
        $titles = $catalog->titles()->orderBy('name')->get(['id', 'legacy_id', 'slug', 'name', 'type', 'year', 'duration_seconds', 'active_art_id', 'art_alt']);

        return view('catalog.library', compact('titles'));
    }

    public function legacy(string $id, Catalog $catalog): RedirectResponse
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
}
