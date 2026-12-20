<?php

namespace App\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class HomeTimeline
{
    private const ROW_SIZE = 12;

    private const COLUMNS = ['titles.id', 'legacy_id', 'slug', 'name', 'type', 'year', 'active_art_id'];

    public function page(Catalog $catalog, int $page, int $offset, string $sort): array
    {
        $visible = $catalog->visibleTitles();
        $ordered = $this->ordered(clone $visible, $sort);
        $rows = [];
        $more = false;
        foreach (['film' => 'Filmes para explorar', 'series' => 'Séries para maratonar'] as $type => $label) {
            $items = (clone $ordered)->where('titles.type', $type)->offset($offset)
                ->limit(self::ROW_SIZE + 1)->get(self::COLUMNS);
            if ($items->isEmpty()) {
                continue;
            }
            $more = $more || $items->count() > self::ROW_SIZE;
            $rows[] = [
                'id' => $page === 1 && $rows === [] ? 'results-title' : "timeline-{$page}-{$type}",
                'label' => $page === 1 && $rows === [] ? ($catalog->previewEnabled() ? 'Catálogo de teste' : 'Destaques do catálogo') : $label,
                'items' => $items->take(self::ROW_SIZE),
                'posters' => $type === 'film',
                'destination' => route($type === 'film' ? 'catalog.films' : 'catalog.series'),
            ];
        }
        if ($rows === [] && $offset > 0) {
            return $this->page($catalog, $page, 0, $sort);
        }
        if ($rows !== []) {
            $genres = DB::table('categories')
                ->whereIn('categories.id', DB::table('category_title')->select('category_id')
                    ->whereIn('title_id', (clone $visible)->select('titles.id'))
                    ->groupBy('category_id')->havingRaw('count(*) >= 4'))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'slug']);
            $group = $genres->isEmpty() ? null : $genres->get(($page - 1) % $genres->count());
            $shown = collect($rows)->flatMap(fn ($row) => $row['items']->pluck('id'));
            $genreItems = $group === null ? collect() : (clone $ordered)->whereNotIn('titles.id', $shown)
                ->whereIn('titles.id', DB::table('category_title')->select('title_id')->where('category_id', $group->id))
                ->limit(self::ROW_SIZE)->get(self::COLUMNS);
            if ($group !== null && $genreItems->isNotEmpty()) {
                $rows[] = [
                    'id' => "timeline-{$page}-genre",
                    'label' => $group->name,
                    'items' => $genreItems,
                    'posters' => false,
                    'destination' => route('catalog.browse', ['category' => $group->slug]),
                ];
            }
        }

        return [
            'rows' => $rows,
            'page' => $page,
            'next' => $rows === [] ? null : route('catalog.timeline', [
                'page' => $page + 1,
                'offset' => $more ? $offset + self::ROW_SIZE : 0,
                'sort' => $sort === 'selection' ? null : $sort,
            ]),
        ];
    }

    /** @return Collection<int, stdClass> */
    public function collections(Builder $visible): Collection
    {
        $genres = DB::table('categories')
            ->whereIn('id', DB::table('category_title')->select('category_id')->whereIn('title_id', (clone $visible)->select('titles.id')))
            ->orderBy('name')->orderBy('id')->limit(8)->get(['id', 'name', 'slug']);
        if ($genres->isEmpty()) {
            return $genres;
        }

        $ranked = (clone $visible)->join('category_title', 'category_title.title_id', '=', 'titles.id')
            ->join('media_versions as cover', 'cover.id', '=', 'titles.active_art_id')
            ->whereIn('category_title.category_id', $genres->pluck('id'))
            ->select(['category_title.category_id', 'titles.active_art_id', 'cover.sha256'])
            ->selectRaw('row_number() over (partition by category_title.category_id order by titles.highlight_rank, titles.published_at desc, titles.id) as position');
        $covers = DB::query()->fromSub($ranked, 'covers')->where('position', '<=', $genres->count())
            ->orderBy('position')->get()->groupBy('category_id');
        $used = [];
        foreach ($genres->sortBy(fn ($genre) => count($covers->get($genre->id, []))) as $genre) {
            $genre->art_id = null;
            foreach ($covers->get($genre->id, []) as $candidate) {
                $key = $candidate->sha256 ?: $candidate->active_art_id;
                if (! isset($used[$key])) {
                    $genre->art_id = $candidate->active_art_id;
                    $used[$key] = true;
                    break;
                }
            }
        }

        return $genres;
    }

    private function ordered(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'name' => $query->orderBy('search_name')->orderBy('titles.id'),
            'recent' => $query->orderByDesc('published_at')->orderBy('titles.id'),
            default => $query->orderBy('highlight_rank')->orderByDesc('published_at')->orderBy('titles.id'),
        };
    }
}
