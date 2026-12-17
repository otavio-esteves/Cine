<?php

namespace App\Vod;

use App\Catalog\Catalog;
use App\Editorial\MediaRights;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Playback
{
    public function publicVersion(string $id, Catalog $catalog): ?stdClass
    {
        $media = MediaRights::eligible('video')->where('id', $id)->first();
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

    public function expiration(stdClass $media): int
    {
        $now = now()->timestamp;
        $deadline = $media->rights_until ? strtotime((string) $media->rights_until) : PHP_INT_MAX;
        if ($media->title_id !== null) {
            $title = DB::table('titles')->where('id', $media->title_id)->first(['rights_until', 'active_art_id']);
        } else {
            $episode = DB::table('episodes')->join('seasons', 'episodes.season_id', '=', 'seasons.id')->where('episodes.id', $media->episode_id)
                ->first(['episodes.rights_until', 'seasons.title_id']);
            $deadline = min($deadline, $episode?->rights_until ? strtotime((string) $episode->rights_until) : PHP_INT_MAX);
            $title = DB::table('titles')->where('id', $episode?->title_id)->first(['rights_until', 'active_art_id']);
        }
        $artEnd = DB::table('media_versions')->where('id', $title?->active_art_id)->value('rights_until');

        return min(
            $now + min(120, $media->withdrawal_limit_seconds),
            $deadline,
            $title?->rights_until ? strtotime((string) $title->rights_until) : PHP_INT_MAX,
            is_string($artEnd) ? strtotime($artEnd) : PHP_INT_MAX,
        );
    }
}
