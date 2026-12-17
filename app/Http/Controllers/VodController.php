<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\Publication;
use App\Vod\CaptionTrack;
use App\Vod\Playback;
use App\Vod\Reconcile;
use App\Vod\VodGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

final class VodController
{
    public function watch(string $slug, Catalog $catalog, VodGateway $vod, Playback $playback, ?string $episode = null): View
    {
        abort_unless($vod->enabled(), 404);
        $title = $catalog->title($slug);
        $viewing = $episode === null
            ? $title
            : $catalog->episodes()->where('episodes.id', $episode)->where('seasons.title_id', $title->id)->first(['episodes.*']);
        $media = $viewing?->active_video_id === null ? null : $playback->publicVersion($viewing->active_video_id, $catalog);
        abort_if($media === null || ! $vod->supports($media->provider), 404);

        return view('catalog.watch', compact('title', 'viewing'));
    }

    public function authorizePlayback(string $version, Catalog $catalog, VodGateway $vod, Playback $playback): JsonResponse
    {
        abort_unless($vod->enabled(), 404);
        $media = $playback->publicVersion($version, $catalog);
        abort_if($media === null || ! $vod->supports($media->provider), 404);
        $expiration = $playback->expiration($media);
        abort_if($expiration <= now()->timestamp, 404);
        $track = CaptionTrack::available($version)->first(['rights_until']);
        $captionExpiration = $track?->rights_until === null ? $expiration : min($expiration, strtotime($track->rights_until));
        $tracks = $track === null ? [] : [[
            'language' => 'pt-BR', 'label' => 'Português',
            'url' => URL::temporarySignedRoute('playback.captions', now()->setTimestamp($captionExpiration), ['version' => $version], absolute: false),
        ]];

        return response()->json([
            'versionId' => $version, 'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expiration),
            'url' => $vod->path('play', $version, $expiration, 'index.m3u8'), 'tracks' => $tracks,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function allowed(Request $request, string $version, Catalog $catalog, VodGateway $vod, Playback $playback): Response
    {
        abort_unless($vod->acceptsInternal($request->bearerToken()), 404);
        $media = $playback->publicVersion($version, $catalog);
        abort_if($media === null || ! $vod->supports($media->provider), 404);

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    public function upload(Request $request, string $title, string $version, Publication $publication, VodGateway $vod): JsonResponse
    {
        Gate::authorize('editorial', 'editor');
        abort_unless($vod->enabled(), 404);
        $actor = (int) $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($title, $version, $publication, $actor, $vod): void {
            $publication->lockTitle($title);
            $media = $publication->version($title, $version);
            abort_unless($media->kind === 'video' && $media->provider === $vod->provider() && $media->rights_state !== 'revoked' && in_array($media->state, ['pending', 'uploading'], true), 409);
            if ($media->state === 'pending') {
                DB::table('media_versions')->where('id', $version)->update(['state' => 'uploading', 'external_id' => $version]);
                DB::table('ingestions')->insert(['version_id' => $version, 'state' => 'pending', 'created_at' => now(), 'next_attempt_at' => now()]);
                Audit::record($actor, 'vod.upload_authorized', $version);
            }
        });
        $time = now()->addMinutes(10)->timestamp;

        return response()->json(['url' => $vod->path('upload', $version, $time), 'maxBytes' => $vod->uploadLimit()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function event(Request $request, VodGateway $vod): Response
    {
        abort_unless($vod->acceptsEvent((string) $request->header('X-Cine-Timestamp'), (string) $request->header('X-Cine-Signature'), $request->getContent()), 401);
        $environment = $vod->provider() === 'gateway' ? 'production' : 'local';
        $data = $request->validate(['id' => 'required|string|max:120', 'version' => 'required|uuid', 'environment' => 'required|in:'.$environment]);
        DB::transaction(function () use ($data, $vod): void {
            $ingestion = DB::table('ingestions')->where('version_id', $data['version'])->lockForUpdate()->first();
            abort_if($ingestion === null || ! DB::table('media_versions')->where('id', $data['version'])->where('provider', $vod->provider())->exists(), 404);
            $inserted = DB::table('vod_events')->insertOrIgnore([
                'event_id' => $data['id'], 'version_id' => $data['version'], 'received_at' => now(),
                'processed_at' => $ingestion->state === 'pending' ? null : now(),
            ]);
            if ($inserted === 1 && $ingestion->state === 'pending') {
                DB::table('ingestions')->where('version_id', $data['version'])->update(['next_attempt_at' => now()]);
            }
        });
        app()->terminating(fn () => app(Reconcile::class)->run($vod));

        return response()->noContent();
    }
}
