<?php

namespace App\Vod;

use App\Catalog\Catalog;

final class CinneTv
{
    public function current(Catalog $catalog, VodGateway $vod): ?array
    {
        if (! $vod->enabled()) {
            return null;
        }

        $programs = $catalog->withFilmVideo($catalog->titles())
            ->whereIn('film_video.provider', $vod->providers())
            ->where('titles.type', 'film')->whereRaw(Catalog::FILM_DURATION.' > 0')
            ->orderBy('titles.slug')->orderBy('titles.id')
            ->select('titles.*')->selectRaw(Catalog::FILM_DURATION.' as playback_duration_seconds')->get();
        $rotation = (int) $programs->sum('playback_duration_seconds');
        if ($rotation === 0) {
            return null;
        }

        $position = (now()->getTimestampMs() % ($rotation * 1000)) / 1000;
        foreach ($programs as $index => $title) {
            $duration = (int) $title->playback_duration_seconds;
            if ($position < $duration) {
                return [
                    'title' => $title,
                    'position' => $position,
                    'remaining' => $duration - $position,
                    'upNext' => $programs[($index + 1) % $programs->count()]->name,
                ];
            }
            $position -= $duration;
        }

        return null;
    }
}
