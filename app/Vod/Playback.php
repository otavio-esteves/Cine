<?php

namespace App\Vod;

use App\Catalog\Catalog;
use App\Editorial\AvailableMedia;
use stdClass;

final class Playback
{
    public function publicVersion(string $id, Catalog $catalog): ?stdClass
    {
        $media = AvailableMedia::query('video')->where('id', $id)->first();
        if ($media === null) {
            return null;
        }
        if ($media->title_id !== null) {
            return $catalog->titles()->where('titles.id', $media->title_id)->where('titles.active_video_id', $id)->exists() ? $media : null;
        }
        $episode = $catalog->episodes()->where('episodes.id', $media->episode_id)
            ->where('episodes.active_video_id', $id)->first(['seasons.title_id']);

        return $episode !== null && $catalog->titles()->where('titles.id', $episode->title_id)->exists() ? $media : null;
    }
}
