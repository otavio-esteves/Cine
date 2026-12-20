<?php

namespace App\Vod;

use App\Editorial\Audit;
use App\Editorial\Publication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use stdClass;

final class Reconcile
{
    /** @return array{updated: int, unavailable: int, errors: int} */
    public function backfillDurations(VodGateway $vod): array
    {
        $counts = ['updated' => 0, 'unavailable' => 0, 'errors' => 0];
        $versions = DB::table('media_versions')->where('kind', 'video')->where('provider', $vod->provider())
            ->where('state', 'ready')->whereNull('duration_seconds')->select(['id', 'sha256'])->lazyById();
        foreach ($versions as $version) {
            try {
                $status = $vod->status($version->id);
            } catch (\RuntimeException) {
                $counts['errors']++;

                continue;
            }
            if (! isset($status['duration_seconds']) || ($version->sha256 !== null && $status['sha256'] !== $version->sha256)) {
                $counts['unavailable']++;

                continue;
            }
            $counts['updated'] += DB::table('media_versions')->where('id', $version->id)->where('state', 'ready')
                ->whereNull('duration_seconds')->where('sha256', $version->sha256)
                ->update(['duration_seconds' => $status['duration_seconds']]);
        }

        return $counts;
    }

    public function run(VodGateway $vod, ?string $version = null): void
    {
        if (! $vod->enabled() || config('cine.restore_mode')) {
            return;
        }
        if ($version === null) {
            $this->expireReservations($vod);
        }
        $attempts = DB::table('ingestions')->where('ingestions.state', 'pending')->where('next_attempt_at', '<=', now())
            ->join('media_versions', 'media_versions.id', '=', 'ingestions.version_id')->where('media_versions.provider', $vod->provider())
            ->when($version !== null, fn ($query) => $query->where('ingestions.version_id', $version))
            ->select('ingestions.*')
            ->orderBy('next_attempt_at')->limit(25)->get();
        $unavailable = 0;
        foreach ($attempts as $attempt) {
            $nextAttempt = now()->addSeconds(min(900, 15 * (2 ** min(6, $attempt->attempts))));
            $claimed = DB::table('ingestions')->where('version_id', $attempt->version_id)->where('attempts', $attempt->attempts)
                ->where('state', 'pending')->where('next_attempt_at', '<=', now())->update([
                    'attempts' => min(13, $attempt->attempts + 1), 'next_attempt_at' => $nextAttempt,
                ]);
            if ($claimed !== 1) {
                continue;
            }
            try {
                $status = $vod->status($attempt->version_id);
            } catch (\RuntimeException) {
                $unavailable++;

                continue;
            }
            if ($status['state'] === 'waiting' && $attempt->attempts >= 12) {
                $status = ['state' => 'expired'];
            }
            if (in_array($status['state'], ['processed', 'failed', 'expired'], true)) {
                $this->complete($attempt, $nextAttempt, $status);
            }
        }
        if ($unavailable > 0) {
            Log::warning('Consultas de reconciliação de vídeo adiadas.', [
                'provider' => $vod->provider(),
                'deferred' => $unavailable,
            ]);
        }
    }

    private function expireReservations(VodGateway $vod): void
    {
        // No ingestion exists until the browser requests its first upload ticket.
        DB::transaction(function () use ($vod): void {
            $expired = DB::table('media_versions')->where('kind', 'video')->where('provider', $vod->provider())
                ->where('state', 'pending')->where('created_at', '<=', now()->subDay())
                ->orderBy('created_at')->limit(100)->lock('for update skip locked')->pluck('id');
            if ($expired->isEmpty()) {
                return;
            }
            DB::table('media_versions')->whereIn('id', $expired)->update(['state' => 'expired', 'updated_at' => now()]);
            DB::table('pending_publications')->whereIn('video_id', $expired)->delete();
            foreach ($expired as $id) {
                Audit::record(null, 'vod.expired', $id);
            }
        });
    }

    /** @param array{state: string, sha256?: string, duration_seconds?: int} $status */
    private function complete(stdClass $attempt, \DateTimeInterface $nextAttempt, array $status): void
    {
        DB::transaction(function () use ($attempt, $nextAttempt, $status): void {
            $version = DB::table('media_versions')->where('id', $attempt->version_id)->first();
            if ($version === null) {
                return;
            }
            $titleId = $version->title_id ?? DB::table('episodes')->join('seasons', 'episodes.season_id', '=', 'seasons.id')
                ->where('episodes.id', $version->episode_id)->value('seasons.title_id');
            $title = DB::table('titles')->where('id', $titleId)->lockForUpdate()->first();
            $matched = DB::table('ingestions')->where('version_id', $version->id)->where('state', 'pending')
                ->where('attempts', min(13, $attempt->attempts + 1))->where('next_attempt_at', $nextAttempt)
                ->update(['state' => $status['state']]);
            if ($matched !== 1) {
                return;
            }
            $updated = DB::table('media_versions')->where('id', $version->id)->where('state', 'uploading')
                ->update([
                    'state' => $status['state'] === 'processed' ? 'ready' : $status['state'],
                    'sha256' => $status['sha256'] ?? null,
                    'duration_seconds' => $status['duration_seconds'] ?? null,
                    'updated_at' => now(),
                ]);
            DB::table('vod_events')->where('version_id', $version->id)->whereNull('processed_at')->update(['processed_at' => now()]);
            Audit::record(null, 'vod.'.$status['state'], $version->id);
            if ($title !== null) {
                app(Publication::class)->completePending($title, $version, $updated === 1 && $status['state'] === 'processed');
            }
        });
    }
}
