<?php

namespace App\Vod;

use App\Catalog\Catalog;
use App\Editorial\AvailableMedia;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Playback
{
    public function publicVersion(string $id, Catalog $catalog): ?stdClass
    {
        $media = AvailableMedia::query('video')->where('id', $id);
        $episode = $catalog->episodes()->select('seasons.title_id')->whereColumn('episodes.id', 'delivery.episode_id')
            ->whereColumn('episodes.active_video_id', 'delivery.id')
            ->limit(1);
        $title = $catalog->titles()->selectRaw('1')
            ->whereRaw('titles.id = coalesce(delivery.title_id, owner_episode.title_id)')
            ->where(fn (Builder $query) => $query->whereNull('delivery.title_id')
                ->orWhereColumn('titles.active_video_id', 'delivery.id'));

        // Give the media and its publication conditions the same PostgreSQL snapshot.
        return DB::query()->fromSub($media, 'delivery')->leftJoinLateral($episode, 'owner_episode')
            ->whereExists($title)->first(['delivery.*']);
    }
}
