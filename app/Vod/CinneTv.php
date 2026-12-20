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

        $programs = $catalog->titles()
            ->join('media_versions as tv_video', 'tv_video.id', '=', 'titles.active_video_id')
            ->where('titles.type', 'film')->where('titles.duration_seconds', '>', 0)
            ->orderBy('titles.slug')->orderBy('titles.id')
            ->get(['titles.*', 'tv_video.provider as tv_provider'])
            ->filter(fn ($item) => $vod->supports($item->tv_provider))->values();
        $rotation = (int) $programs->sum('duration_seconds');
        if ($rotation === 0) {
            return null;
        }

        $position = (now()->getTimestampMs() % ($rotation * 1000)) / 1000;
        foreach ($programs as $index => $title) {
            $duration = (int) $title->duration_seconds;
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
