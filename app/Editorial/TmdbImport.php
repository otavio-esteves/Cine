<?php

namespace App\Editorial;

use App\Catalog\Catalog;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class TmdbImport
{
    private const GENRES = [
        12 => ['aventura'], 14 => ['fantasia'], 16 => ['animacao'], 18 => ['drama'],
        27 => ['terror'], 28 => ['acao'], 35 => ['comedia'], 36 => ['historia'],
        37 => ['faroeste'], 53 => ['suspense'], 80 => ['crime'], 99 => ['documentario'],
        878 => ['ficcao-cientifica'], 9648 => ['misterio'], 10402 => ['musical'],
        10749 => ['romance'], 10751 => ['familia'], 10752 => ['guerra'],
        10759 => ['acao', 'aventura'], 10765 => ['ficcao-cientifica', 'fantasia'], 10768 => ['guerra'],
    ];

    public function __construct(
        private readonly LegacyImport $drafts,
        private readonly MediaRegistration $media,
    ) {}

    /**
     * @param  (Closure(string, int): void)  $progress
     * @return array{film: int, series: int, created: int, existing: int, episodes: int}
     */
    public function execute(TmdbClient $client, int $films, int $series, bool $apply, Closure $progress, bool $curated = false): array
    {
        $report = ['film' => 0, 'series' => 0, 'created' => 0, 'existing' => 0, 'episodes' => 0];
        $today = now()->toDateString();
        $categories = DB::table('categories')->pluck('id', 'slug');
        $seen = [];
        foreach (['movie' => $films, 'tv' => $series] as $kind => $limit) {
            $film = $kind === 'movie';
            $type = $film ? 'film' : 'series';
            $dateKey = $film ? 'release_date' : 'first_air_date';
            $nameKey = $film ? 'title' : 'name';
            $endpoint = $curated ? "discover/{$kind}" : "{$kind}/popular";
            $filters = $curated ? [
                'sort_by' => 'popularity.desc',
                'vote_average.gte' => 7.5,
                'vote_count.gte' => $film ? 1500 : 750,
                'include_adult' => 'false',
                ($film ? 'primary_release_date.lte' : 'first_air_date.lte') => $today,
            ] : [];
            for ($page = 1, $lastPage = 50; $page <= $lastPage && $report[$type] < $limit; $page++) {
                $listing = $client->get($endpoint, ['page' => $page] + $filters);
                $lastPage = min($lastPage, (int) ($listing['total_pages'] ?? 1));
                foreach ($listing['results'] ?? [] as $item) {
                    $id = (int) ($item['id'] ?? 0);
                    $legacy = "tmdb-{$kind}-{$id}";
                    if ($id < 1 || isset($seen[$legacy]) || ($item['adult'] ?? false)
                        || ! $this->aired($item[$dateKey] ?? null, $today)) {
                        continue;
                    }
                    $seen[$legacy] = true;
                    if (DB::table('titles')->where('legacy_id', $legacy)->exists()) {
                        $report['existing']++;
                        if ($curated) {
                            continue;
                        }
                    } else {
                        $name = $this->text($item[$nameKey] ?? '', 255);
                        $year = (int) substr($item[$dateKey], 0, 4);
                        $original = $this->text($item['original_'.$nameKey] ?? '', 255);
                        if ($name === '' || $this->alreadyCatalogued($type, $year, $name, $original)) {
                            continue;
                        }
                        $details = $client->get("{$kind}/{$id}");
                        $synopsis = $this->text($details['overview'] ?? '', 4000) ?: $this->text($item['overview'] ?? '', 4000);
                        if ($synopsis === '') {
                            continue;
                        }
                        $image = $client->cover($details['poster_path'] ?? $item['poster_path'] ?? null,
                            $details['backdrop_path'] ?? $item['backdrop_path'] ?? null);
                        if ($image === null) {
                            continue;
                        }
                        try {
                            $seasons = $film ? [] : $this->seasons($client, $id, $details['seasons'] ?? [], $today);
                            if (! $film && $seasons === []) {
                                continue;
                            }

                            $slug = $this->slug($name, $year, $legacy);
                            $row = ['legacy_id' => $legacy, 'name' => $name] + compact('slug', 'type', 'year', 'synopsis');
                            $source = "https://www.themoviedb.org/{$kind}/{$id}?language=pt-BR";
                            $genreSlugs = [];
                            foreach ($item['genre_ids'] ?? [] as $genreId) {
                                array_push($genreSlugs, ...(self::GENRES[$genreId] ?? []));
                            }
                            $result = $this->drafts->import([$row], $apply, function (string $titleId) use ($name, $source, $film, $details, $image, $seasons, $categories, $genreSlugs): void {
                                $this->completeDraft($titleId, $name, $source, $film ? $this->duration($details['runtime'] ?? null) : null,
                                    $image, $seasons, $categories->only(array_unique($genreSlugs))->values()->all());
                            });
                            if ($result['conflicts'] !== []) {
                                throw new RuntimeException("O slug {$slug} passou a ser usado durante a importação. Execute novamente.");
                            }
                            $report['created'] += $result['created'];
                            $report['existing'] += $result['existing'];
                            $report['episodes'] += $result['created'] * array_sum(array_map(count(...), $seasons));
                        } finally {
                            unlink($image->getPathname());
                        }
                    }
                    $progress($type, ++$report[$type]);
                    if ($report[$type] >= $limit) {
                        break;
                    }
                }
            }
        }

        return $report;
    }

    private function alreadyCatalogued(string $type, int $year, string $name, string $original): bool
    {
        $names = array_values(array_filter(array_map(
            static fn (string $value): string => preg_replace('/[^a-z0-9]/', '', Catalog::normalize($value)) ?? '',
            [$name, $original],
        )));

        return DB::table('titles')->where('type', $type)
            ->where(function ($query) use ($names, $name, $original): void {
                $query->whereIn('search_name', array_map(Catalog::normalize(...), array_filter([$name, $original])))
                    ->orWhereIn(DB::raw("regexp_replace(search_name, '[^a-z0-9]', '', 'g')"), $names);
            })
            ->where(fn ($query) => $query->where('year', $year)->orWhereNull('year'))->exists();
    }

    private function slug(string $name, int $year, string $legacy): string
    {
        $base = rtrim(substr(Str::slug($name, '-', 'pt'), 0, 90), '-') ?: $legacy;
        foreach ([$base, "{$base}-{$year}", $legacy] as $slug) {
            if (! DB::table('titles')->where('slug', $slug)->exists()) {
                return $slug;
            }
        }

        throw new RuntimeException("Os slugs para {$legacy} já estão em uso.");
    }

    /** @return array<int, array<int, array{name: string, synopsis: string, duration_seconds: ?int}>> */
    private function seasons(TmdbClient $client, int $id, array $listing, string $today): array
    {
        $paths = [];
        foreach ($listing as $season) {
            $number = (int) ($season['season_number'] ?? 0);
            if ($number < 1 || $number > 999 || ($season['episode_count'] ?? 0) < 1
                || (! empty($season['air_date']) && ! $this->aired($season['air_date'], $today))) {
                continue;
            }
            $paths[$number] = "season/{$number}";
        }

        $seasons = [];
        foreach (array_chunk($paths, 8, preserve_keys: true) as $batch) {
            $details = count($batch) > 1 ? $client->get("tv/{$id}", ['append_to_response' => implode(',', $batch)]) : [];
            foreach ($batch as $number => $path) {
                $episodes = $details[$path]['episodes'] ?? $client->get("tv/{$id}/{$path}")['episodes'] ?? [];
                foreach ($episodes as $episode) {
                    $index = (int) ($episode['episode_number'] ?? 0);
                    if ($index < 1 || $index > 32767 || (! empty($episode['air_date']) && ! $this->aired($episode['air_date'], $today))) {
                        continue;
                    }
                    $seasons[$number][$index] = [
                        'name' => $this->text($episode['name'] ?? '', 255) ?: "Episódio {$index}",
                        'synopsis' => $this->text($episode['overview'] ?? '', 4000),
                        'duration_seconds' => $this->duration($episode['runtime'] ?? null),
                    ];
                }
            }
        }

        return $seasons;
    }

    private function completeDraft(string $id, string $name, string $source, ?int $duration, UploadedFile $cover, array $seasons, array $categoryIds): void
    {
        $art = $this->media->register($id, null, 'art', 'art', $cover->getClientOriginalName(), $cover);
        DB::table('titles')->where('id', $id)->update([
            'active_art_id' => $art,
            'duration_seconds' => $duration,
            'art_alt' => Str::limit('Capa de '.$name, 255),
            'editorial_notes' => "Fonte da sinopse e da capa\n{$source}",
            'credits' => json_encode([['name' => 'The Movie Database (TMDB)', 'role' => 'Metadados e capa', 'url' => '/licencas']], JSON_THROW_ON_ERROR),
        ]);
        foreach ($categoryIds as $categoryId) {
            DB::table('category_title')->insert(['title_id' => $id, 'category_id' => $categoryId]);
        }
        foreach ($seasons as $number => $episodes) {
            // A temporada fica disponível no fluxo de envio. A obra e os episódios seguem como rascunhos.
            $seasonId = DB::table('seasons')->insertGetId(['title_id' => $id, 'number' => $number, 'published_at' => now()]);
            $rows = array_map(
                static fn (int $number, array $data): array => $data + [
                    'season_id' => $seasonId, 'number' => $number, 'id' => Str::uuid()->toString(),
                ],
                array_keys($episodes), $episodes,
            );
            foreach (array_chunk($rows, 500) as $batch) {
                DB::table('episodes')->insert($batch);
            }
        }
    }

    private function aired(mixed $date, string $today): bool
    {
        return is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) === 1
            && $date >= '1880-01-01' && $date <= $today;
    }

    private function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }

    private function duration(mixed $minutes): ?int
    {
        return is_int($minutes) && $minutes >= 1 && $minutes <= 1440 ? $minutes * 60 : null;
    }
}
