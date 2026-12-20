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

    public function home(Catalog $catalog, string $sort): array
    {
        $eligible = $catalog->withFilmVideo($catalog->visibleTitles())->select([
            ...self::COLUMNS, 'search_name', 'published_at', 'highlight_rank',
        ])->selectRaw(Catalog::FILM_DURATION.' as duration_seconds');
        $visible = DB::table('home_titles as titles');
        $featured = $this->ordered(clone $visible, 'selection');
        $highlights = DB::query()->fromSub((clone $featured)->limit(8), 'titles')
            ->join('titles as metadata', 'metadata.id', '=', 'titles.id')
            ->select(['titles.*', 'metadata.synopsis', 'metadata.classification']);
        $ordered = $this->ordered(clone $visible, $sort);
        $queries = [
            'highlights' => $this->ordered($highlights, 'selection'),
            'shorts' => $featured->where('type', 'film')->where('duration_seconds', '<=', 2400)->limit(18),
            'films' => (clone $ordered)->where('type', 'film')->limit(self::ROW_SIZE + 1),
            'series' => $ordered->where('type', 'series')->limit(self::ROW_SIZE + 1),
            'collections' => $this->collectionCandidates($visible),
        ];
        $snapshot = DB::query();
        foreach ($queries as $name => $query) {
            $snapshot->selectSub(DB::query()->fromSub($query, 'items')->selectRaw("coalesce(json_agg(items), '[]'::json)"), $name);
        }
        // Evaluate eligibility once and take the shelves from the same PostgreSQL snapshot.
        $catalogue = DB::selectOne("with home_titles as materialized ({$eligible->toSql()}) {$snapshot->toSql()}",
            [...$eligible->getBindings(), ...$snapshot->getBindings()]);
        $films = collect(json_decode($catalogue->films, flags: JSON_THROW_ON_ERROR));
        $series = collect(json_decode($catalogue->series, flags: JSON_THROW_ON_ERROR));
        $highlights = collect(json_decode($catalogue->highlights, flags: JSON_THROW_ON_ERROR));
        $shorts = collect(json_decode($catalogue->shorts, flags: JSON_THROW_ON_ERROR));
        $collections = $this->collectionCovers(collect(json_decode($catalogue->collections, flags: JSON_THROW_ON_ERROR)));
        $timeline = $this->timeline($catalog, $catalog->visibleTitles(), collect(['film' => $films, 'series' => $series]), 1, 0, $sort);

        return compact('highlights', 'timeline', 'shorts', 'collections');
    }

    public function page(Catalog $catalog, int $page, int $offset, string $sort): array
    {
        $visible = $catalog->visibleTitles();
        $ordered = $this->ordered(clone $visible, $sort);
        $columns = [...self::COLUMNS, 'search_name', 'published_at', 'highlight_rank'];
        $films = (clone $ordered)->where('titles.type', 'film')->offset($offset)->limit(self::ROW_SIZE + 1)->select($columns);
        $series = (clone $ordered)->where('titles.type', 'series')->offset($offset)->limit(self::ROW_SIZE + 1)->select($columns);
        $byType = $this->ordered(DB::query()->fromSub($films->unionAll($series), 'titles'), $sort)
            ->get(self::COLUMNS)->groupBy('type');

        return $this->timeline($catalog, $visible, $byType, $page, $offset, $sort);
    }

    private function timeline(Catalog $catalog, Builder $visible, Collection $byType, int $page, int $offset, string $sort): array
    {
        $rows = [];
        $more = false;
        foreach (['film' => 'Filmes para explorar', 'series' => 'Séries para maratonar'] as $type => $label) {
            $items = $byType->get($type, collect());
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
        $totalInBatch = $byType->sum(fn (Collection $items): int => $items->count());
        if ($rows !== [] && ($offset > 0 || $totalInBatch >= 4)) {
            $genres = DB::table('categories')
                ->whereIn('categories.id', DB::table('category_title')->select('category_id')
                    ->whereIn('title_id', (clone $visible)->select('titles.id'))
                    ->groupBy('category_id')->havingRaw('count(*) >= 4'))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'slug']);
            $group = $genres->isEmpty() ? null : $genres->get(($page - 1) % $genres->count());
            $shown = collect($rows)->flatMap(fn ($row) => $row['items']->pluck('id'));
            $genreItems = $group === null ? collect() : $this->ordered(clone $visible, $sort)->whereNotIn('titles.id', $shown)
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

    private function collectionCandidates(Builder $visible): Builder
    {
        $genres = DB::table('categories')
            ->whereIn('id', DB::table('category_title')->select('category_id')->whereIn('title_id', (clone $visible)->select('titles.id')))
            ->select(['id', 'name', 'slug'])->selectRaw('least(count(*) over (), 8) as cover_limit')
            ->orderBy('name')->orderBy('id')->limit(8);
        $ranked = (clone $visible)->join('category_title', 'category_title.title_id', '=', 'titles.id')
            ->join('media_versions as cover', 'cover.id', '=', 'titles.active_art_id')
            ->whereColumn('category_title.category_id', 'genres.id')
            ->select(['titles.active_art_id', 'cover.sha256'])
            ->selectRaw('row_number() over (order by titles.highlight_rank, titles.published_at desc, titles.id) as position');
        $covers = DB::query()->fromSub($ranked, 'ranked')->whereColumn('position', '<=', 'genres.cover_limit');

        return DB::query()->fromSub($genres, 'genres')->leftJoinLateral($covers, 'covers')
            ->select(['genres.id', 'genres.name', 'genres.slug', 'covers.active_art_id', 'covers.sha256'])
            ->orderBy('genres.name')->orderBy('genres.id')->orderBy('covers.position');
    }

    /** @return Collection<int, stdClass> */
    private function collectionCovers(Collection $candidates): Collection
    {
        $covers = $candidates->groupBy('id');
        $genres = $covers->map(fn (Collection $items) => $items->first())->values();
        $used = [];
        foreach ($genres->sortBy(fn ($genre) => $covers->get($genre->id)->whereNotNull('active_art_id')->count()) as $genre) {
            $genre->art_id = null;
            foreach ($covers->get($genre->id)->whereNotNull('active_art_id') as $candidate) {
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
            'name' => $query->orderBy('titles.search_name')->orderBy('titles.id'),
            'recent' => $query->orderByDesc('titles.published_at')->orderBy('titles.id'),
            default => $query->orderBy('titles.highlight_rank')->orderByDesc('titles.published_at')->orderBy('titles.id'),
        };
    }
}
