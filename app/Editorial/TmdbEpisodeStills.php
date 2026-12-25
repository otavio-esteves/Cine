<?php

namespace App\Editorial;

use Closure;
use Illuminate\Support\Facades\DB;

final class TmdbEpisodeStills
{
    public const IMAGE_BASE = 'https://image.tmdb.org/t/p/w300';

    public static function path(mixed $path): ?string
    {
        return is_string($path) && preg_match('~\A/[a-zA-Z0-9_-]{1,240}\.(jpg|jpeg|png|webp)\z~i', $path) === 1
            ? $path
            : null;
    }

    /** @param list<string> $slugs */
    public function backfill(TmdbClient $client, array $slugs, Closure $progress): int
    {
        $series = DB::table('titles')->where('type', 'series')->where('legacy_id', 'like', 'tmdb-tv-%');
        if ($slugs !== []) {
            $series->whereIn('slug', $slugs);
        }

        $updated = 0;
        $processed = 0;
        foreach ($series->lazyById(50, 'id') as $title) {
            $tmdbId = (int) substr($title->legacy_id, strlen('tmdb-tv-'));
            $seasons = DB::table('seasons')->where('title_id', $title->id)->orderBy('number')->pluck('id', 'number');
            foreach ($client->seasonEpisodes($tmdbId, $seasons->keys()->all(), allowMissing: true) as $season => $episodes) {
                $stills = [];
                foreach ($episodes as $episode) {
                    $number = (int) ($episode['episode_number'] ?? 0);
                    $path = self::path($episode['still_path'] ?? null);
                    if ($number > 0 && $number <= 32767 && $path !== null) {
                        $stills[$number] = $path;
                    }
                }
                if ($stills !== []) {
                    $updated += DB::update('
                        UPDATE episodes SET tmdb_still_path = stills.path
                        FROM jsonb_each_text(?::jsonb) AS stills(number, path)
                        WHERE episodes.season_id = ? AND episodes.number = stills.number::integer
                            AND episodes.tmdb_still_path IS DISTINCT FROM stills.path
                    ', [json_encode((object) $stills, JSON_THROW_ON_ERROR), $seasons[$season]]);
                }
            }
            $progress(++$processed);
        }

        return $updated;
    }
}
