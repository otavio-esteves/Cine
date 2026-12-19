<?php

namespace App\Editorial;

use Illuminate\Support\Facades\DB;

final class TitleDeletion
{
    /** Called inside the editorial or restore transaction. Provider originals stay outside the catalog. */
    public static function remove(string $title): void
    {
        $episodes = DB::table('episodes')->whereIn('season_id', DB::table('seasons')->where('title_id', $title)->select('id'));
        $versions = DB::table('media_versions')->where('title_id', $title)
            ->orWhereIn('episode_id', (clone $episodes)->select('id'));

        DB::table('titles')->where('id', $title)->update(['active_art_id' => null, 'active_video_id' => null]);
        $episodes->update(['active_video_id' => null]);
        $ids = (clone $versions)->select('id');
        // Serialize with provider callbacks before removing their event records.
        DB::table('ingestions')->whereIn('version_id', $ids)->lockForUpdate()->get(['version_id']);
        foreach (['vod_events', 'ingestions', 'caption_tracks'] as $table) {
            DB::table($table)->whereIn('version_id', $ids)->delete();
        }
        $versions->delete();
        DB::table('titles')->where('id', $title)->delete();
    }
}
