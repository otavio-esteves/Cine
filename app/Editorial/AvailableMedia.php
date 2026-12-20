<?php

namespace App\Editorial;

use App\Vod\EmbeddedVideo;
use App\Vod\VodGateway;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AvailableMedia
{
    public static function query(string $kind): Builder
    {
        $media = DB::table('media_versions')->where('kind', $kind)->where('state', 'ready');
        if ($kind === 'art') {
            return $media->when(app()->environment('production'), fn (Builder $query) => $query->where('provider', 'art'))
                ->whereExists(DB::table('art_contents')->selectRaw('1')->whereColumn('art_contents.version_id', 'media_versions.id'));
        }

        $vod = app(VodGateway::class);

        return $media->where(function (Builder $sources) use ($vod): void {
            $sources->whereIn('provider', $vod->enabled() ? $vod->providers() : []);
            foreach (EmbeddedVideo::hosts() as $host) {
                $sources->orWhere(fn (Builder $source) => $source->where('provider', EmbeddedVideo::PROVIDER)
                    ->where('source_ref', 'like', "https://$host/%"));
            }
        });
    }
}
