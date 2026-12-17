<?php

namespace App\Catalog;

use App\Editorial\MediaRights;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Catalog
{
    public static function normalize(string $value): string
    {
        return Str::lower(Str::ascii(trim($value), 'pt'));
    }

    public function titles(): Builder
    {
        return DB::table('titles')
            ->where('titles.published_at', '<=', now())
            ->whereNull('titles.withdrawn_at')
            ->where('titles.art_approved', true)
            ->whereExists(MediaRights::eligible('art')->selectRaw('1')->whereColumn('media_versions.id', 'titles.active_art_id')->whereColumn('media_versions.title_id', 'titles.id'))
            ->where(fn (Builder $query) => $query->whereNull('titles.rights_until')->orWhere('titles.rights_until', '>', now()))
            ->where(function (Builder $query): void {
                $query->where(fn (Builder $film) => $film->where('titles.type', 'film')->where('titles.duration_seconds', '>', 0)
                    ->whereExists(MediaRights::eligible('video')->selectRaw('1')->whereColumn('media_versions.id', 'titles.active_video_id')->whereColumn('media_versions.title_id', 'titles.id')))
                    ->orWhere(fn (Builder $series) => $series->where('titles.type', 'series')
                        ->whereExists($this->episodes()->selectRaw('1')->whereColumn('seasons.title_id', 'titles.id')));
            });
    }

    public function episodes(): Builder
    {
        return DB::table('episodes')->join('seasons', 'episodes.season_id', '=', 'seasons.id')
            ->where('seasons.published_at', '<=', now())
            ->whereNull('seasons.withdrawn_at')
            ->where('episodes.published_at', '<=', now())
            ->whereNull('episodes.withdrawn_at')
            ->where('episodes.duration_seconds', '>', 0)
            ->whereExists(MediaRights::eligible('video')->selectRaw('1')->whereColumn('media_versions.id', 'episodes.active_video_id')->whereColumn('media_versions.episode_id', 'episodes.id'))
            ->where(fn (Builder $query) => $query->whereNull('episodes.rights_until')->orWhere('episodes.rights_until', '>', now()));
    }

    public function title(string $slug): stdClass
    {
        $title = $this->titles()->where('titles.slug', $slug)->first();
        abort_if($title === null, 404);

        return $title;
    }

    public static function link(?string $url): ?string
    {
        if ($url === null || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! isset($parts['host'], $parts['scheme'])) {
            return $url;
        }

        return ($parts['scheme'] ?? null) === 'https' && in_array($parts['host'] ?? null, config('cine.link_hosts', []), true)
            ? $url : null;
    }
}
