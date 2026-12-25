<?php

namespace App\Catalog;

use App\Editorial\AvailableMedia;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Catalog
{
    public const FILM_DURATION = 'coalesce(film_video.duration_seconds, titles.duration_seconds)';

    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public static function normalize(string $value): string
    {
        return Str::lower(Str::ascii(trim($value), 'pt'));
    }

    public function titles(): Builder
    {
        return $this->titleQuery(false);
    }

    public function visibleTitles(): Builder
    {
        $playableOrPreview = $this->titleQuery($this->previewEnabled())->select('titles.id');

        return DB::table('titles')
            ->whereNull('titles.withdrawn_at')
            ->where(fn (Builder $query) => $query->whereIn('titles.id', $playableOrPreview)
                ->orWhere(fn (Builder $listed) => $listed->where('titles.list_without_video', true)
                    ->where('titles.published_at', '<=', now())));
    }

    public function withFilmVideo(Builder $titles): Builder
    {
        return $titles->leftJoin('media_versions as film_video', 'film_video.id', '=', 'titles.active_video_id');
    }

    public function previewEnabled(): bool
    {
        return self::previewHost() && filter_var(config('cine.catalog_preview'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function imdbRatingsVisible(): bool
    {
        return self::imdbLinksVisible() && in_array(request()->getHost(), self::LOCAL_HOSTS, true);
    }

    public static function imdbLinksVisible(): bool
    {
        return self::previewHost() && filter_var(config('cine.imdb_ratings'), FILTER_VALIDATE_BOOLEAN);
    }

    private static function previewHost(): bool
    {
        return app()->environment('local', 'testing')
            && in_array(request()->getHost(), [...self::LOCAL_HOSTS, config('cine.catalog_preview_host')], true);
    }

    private function titleQuery(bool $preview): Builder
    {
        return DB::table('titles')
            ->whereNull('titles.withdrawn_at')
            ->whereExists(AvailableMedia::query('art')->selectRaw('1')->whereColumn('media_versions.id', 'titles.active_art_id')->whereColumn('media_versions.title_id', 'titles.id'))
            ->where(function (Builder $query) use ($preview): void {
                $query->where(fn (Builder $live) => $live->where('titles.published_at', '<=', now())
                    ->where(function (Builder $playable): void {
                        $playable->where(fn (Builder $film) => $film->where('titles.type', 'film')
                            ->whereExists(AvailableMedia::query('video')->selectRaw('1')->whereColumn('media_versions.id', 'titles.active_video_id')->whereColumn('media_versions.title_id', 'titles.id')))
                            ->orWhere(fn (Builder $series) => $series->where('titles.type', 'series')
                                ->whereExists($this->episodes()->selectRaw('1')->whereColumn('seasons.title_id', 'titles.id')));
                    }));
                if ($preview) {
                    $query->orWhere('titles.legacy_id', 'like', 'tmdb-%');
                }
            });
    }

    public function episodes(bool $preview = false): Builder
    {
        return DB::table('episodes')->join('seasons', 'episodes.season_id', '=', 'seasons.id')
            ->where('seasons.published_at', '<=', now())
            ->whereNull('seasons.withdrawn_at')
            ->whereNull('episodes.withdrawn_at')
            ->when(! $preview, fn (Builder $query) => $query->where('episodes.published_at', '<=', now())
                ->whereExists(AvailableMedia::query('video')->selectRaw('1')->whereColumn('media_versions.id', 'episodes.active_video_id')->whereColumn('media_versions.episode_id', 'episodes.id')));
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
