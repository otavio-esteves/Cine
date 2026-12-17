<?php

namespace App\Editorial;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MediaRights
{
    public static function eligible(string $kind): Builder
    {
        return DB::table('media_versions')->where('kind', $kind)->where('state', 'ready')->where('rights_state', 'approved')
            ->when(app()->environment('production'), fn (Builder $query) => $query->where('provider', $kind === 'art' ? 'art' : 'gateway'))
            ->when($kind === 'art', fn (Builder $query) => $query->whereExists(DB::table('art_contents')->selectRaw('1')
                ->whereColumn('art_contents.version_id', 'media_versions.id')))
            ->where(fn (Builder $query) => $query->whereNull('rights_from')->orWhere('rights_from', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('rights_until')->orWhere('rights_until', '>', now()))
            ->whereNotNull('withdrawal_limit_seconds');
    }
}
