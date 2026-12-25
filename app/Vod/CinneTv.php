<?php

namespace App\Vod;

use App\Catalog\Catalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CinneTv
{
    public function current(Catalog $catalog, VodGateway $vod): ?array
    {
        if (! $vod->enabled()) {
            return null;
        }

        $available = $this->films($catalog, $vod)->unionAll($this->episodes($catalog, $vod));
        $order = 'slug, season_number, episode_number, id';
        $programs = DB::query()->fromSub($available, 'available_programs')->select('*')
            ->selectRaw('sum(duration) over () as rotation')
            ->selectRaw("sum(duration) over (order by $order) as ends_at")
            ->selectRaw("coalesce(lead(name) over (order by $order), first_value(name) over (order by $order)) as up_next");
        $current = DB::query()->fromSub($programs, 'programs')
            ->select('*')->selectRaw('(cast(? as bigint) % (rotation * 1000)) - ((ends_at - duration) * 1000) as position_ms', [now()->getTimestampMs()]);
        $title = DB::query()->fromSub($current, 'current_program')
            ->where('position_ms', '>=', 0)->whereRaw('position_ms < duration * 1000')->first();
        if ($title === null) {
            return null;
        }
        $position = $title->position_ms / 1000;

        return ['title' => $title, 'position' => $position, 'remaining' => $title->duration - $position, 'upNext' => $title->up_next];
    }

    private function films(Catalog $catalog, VodGateway $vod): Builder
    {
        return $catalog->withFilmVideo($catalog->titles())
            ->whereIn('film_video.provider', $vod->providers())
            ->where('titles.type', 'film')->whereRaw(Catalog::FILM_DURATION.' > 0')
            ->select(['titles.id', 'titles.name', 'titles.legacy_id', 'titles.active_art_id', 'titles.active_video_id', 'titles.slug'])
            ->selectRaw('0 as season_number, 0 as episode_number, '.Catalog::FILM_DURATION.' as duration');
    }

    private function episodes(Catalog $catalog, VodGateway $vod): Builder
    {
        $series = $catalog->titles()->where('titles.type', 'series')
            ->select(['titles.id', 'titles.name', 'titles.slug', 'titles.active_art_id']);
        $duration = 'coalesce(episode_video.duration_seconds, episodes.duration_seconds)';

        return $catalog->episodes()->joinSub($series, 'series', 'series.id', '=', 'seasons.title_id')
            ->join('media_versions as episode_video', 'episode_video.id', '=', 'episodes.active_video_id')
            ->whereIn('episode_video.provider', $vod->providers())->whereRaw("$duration > 0")
            ->select('episodes.id')
            ->selectRaw("concat(series.name, ' · T', seasons.number, ':E', episodes.number, ' · ', episodes.name) as name, null as legacy_id")
            ->addSelect(['series.active_art_id', 'episodes.active_video_id', 'series.slug', 'seasons.number as season_number', 'episodes.number as episode_number'])
            ->selectRaw("$duration as duration");
    }
}
