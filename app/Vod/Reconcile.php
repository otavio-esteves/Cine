<?php

namespace App\Vod;

use App\Editorial\Audit;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Reconcile
{
    public function run(VodGateway $vod): void
    {
        if (! $vod->enabled()) {
            return;
        }
        $attempts = DB::table('ingestions')->where('ingestions.state', 'pending')->where('next_attempt_at', '<=', now())
            ->join('media_versions', 'media_versions.id', '=', 'ingestions.version_id')->where('media_versions.provider', $vod->provider())
            ->select('ingestions.*')
            ->orderBy('next_attempt_at')->limit(25)->get();
        foreach ($attempts as $attempt) {
            $claimed = DB::table('ingestions')->where('version_id', $attempt->version_id)->where('attempts', $attempt->attempts)
                ->where('state', 'pending')->where('next_attempt_at', '<=', now())->update([
                    'attempts' => $attempt->attempts + 1, 'next_attempt_at' => now()->addSeconds(min(900, 15 * (2 ** min(6, $attempt->attempts)))),
                ]);
            if ($claimed !== 1) {
                continue;
            }
            if ($attempt->attempts >= 12) {
                $this->complete($attempt, ['state' => 'failed']);

                continue;
            }
            try {
                $status = $vod->status($attempt->version_id);
            } catch (\RuntimeException) {
                continue;
            }
            if (in_array($status['state'], ['processed', 'failed'], true)) {
                $this->complete($attempt, $status);
            }
        }
    }

    /** @param array{state: string, sha256?: string} $status */
    private function complete(stdClass $attempt, array $status): void
    {
        DB::transaction(function () use ($attempt, $status): void {
            $version = DB::table('media_versions')->where('id', $attempt->version_id)->first();
            if ($version === null) {
                return;
            }
            $titleId = $version->title_id ?? DB::table('episodes')->join('seasons', 'episodes.season_id', '=', 'seasons.id')
                ->where('episodes.id', $version->episode_id)->value('seasons.title_id');
            DB::table('titles')->where('id', $titleId)->lockForUpdate()->first();
            $matched = DB::table('ingestions')->where('version_id', $version->id)->where('state', 'pending')
                ->where('attempts', $attempt->attempts + 1)->update(['state' => $status['state']]);
            if ($matched !== 1) {
                return;
            }
            DB::table('media_versions')->where('id', $version->id)->where('state', 'uploading')->where('rights_state', '!=', 'revoked')
                ->update(['state' => $status['state'], 'sha256' => $status['sha256'] ?? null, 'updated_at' => now()]);
            DB::table('vod_events')->where('version_id', $version->id)->whereNull('processed_at')->update(['processed_at' => now()]);
            Audit::record(null, 'vod.'.$status['state'], $version->id);
        });
    }
}
