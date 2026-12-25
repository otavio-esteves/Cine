<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\Publication;
use App\Vod\CaptionTrack;
use App\Vod\CinneTv;
use App\Vod\EmbeddedVideo;
use App\Vod\Playback;
use App\Vod\ReconcileUpload;
use App\Vod\VodGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

final class VodController
{
    public function channel(Request $request, Catalog $catalog, VodGateway $vod, CinneTv $tv): Response
    {
        $channel = $tv->current($catalog, $vod);
        if ($request->expectsJson()) {
            if ($channel === null) {
                return response()->json(null, 404)->header('Cache-Control', 'private, no-store');
            }
            $title = $channel['title'];

            return response()->json([
                'name' => $title->name,
                'poster' => route('catalog.art', $title->active_art_id),
                'authorize' => route('playback.authorize', $title->active_video_id),
                'position' => $channel['position'],
                'remaining' => $channel['remaining'],
                'upNext' => $channel['upNext'],
            ])->header('Cache-Control', 'private, no-store');
        }
        if ($channel === null) {
            return response()->view('catalog.channel-offline')->header('Cache-Control', 'private, no-store');
        }
        $title = $channel['title'];

        return response()->view('catalog.watch', ['title' => $title, 'viewing' => $title, 'channel' => $channel])
            ->header('Cache-Control', 'private, no-store');
    }

    public function watch(Request $request, string $slug, Catalog $catalog, VodGateway $vod, Playback $playback, ?string $episode = null): View
    {
        $title = $catalog->title($slug);
        $viewing = $episode === null
            ? $title
            : $catalog->episodes()->where('episodes.id', $episode)->where('seasons.title_id', $title->id)->first(['episodes.*', 'seasons.number as season_number']);
        $media = $viewing?->active_video_id === null ? null : $playback->publicVersion($viewing->active_video_id, $catalog);
        abort_if($media === null, 404);
        $nextEpisode = $episode === null ? null : $playback->nextEpisode($catalog, $title->id, $viewing, $request->getHost());
        if ($media->provider === EmbeddedVideo::PROVIDER) {
            $embed = EmbeddedVideo::resolve($media->source_ref, $request->getHost());
            abort_if($embed === null, 404);
            $request->attributes->set('cine.embed_origin', $embed['origin']);

            return view('catalog.watch-embed', compact('title', 'viewing', 'embed', 'nextEpisode'));
        }
        abort_unless($vod->enabled() && $vod->supports($media->provider), 404);

        return view('catalog.watch', compact('title', 'viewing', 'nextEpisode'));
    }

    public function authorizePlayback(Request $request, string $version, Catalog $catalog, VodGateway $vod, Playback $playback): JsonResponse
    {
        abort_unless($vod->enabled(), 404);
        $media = $playback->publicVersion($version, $catalog);
        abort_if($media === null || ! $vod->supports($media->provider), 404);
        $expiration = now()->addSeconds(120)->timestamp;
        $tracks = CaptionTrack::available($version)->exists() ? [[
            'language' => 'pt-BR', 'label' => 'Português',
            'url' => URL::temporarySignedRoute('playback.captions', now()->setTimestamp($expiration), ['version' => $version], absolute: false),
        ]] : [];

        return response()->json([
            'versionId' => $version, 'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expiration),
            'url' => $vod->path('play', $version, $expiration, 'index.m3u8'), 'tracks' => $tracks,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function allowed(Request $request, string $version, Catalog $catalog, VodGateway $vod, Playback $playback): Response
    {
        abort_unless($vod->acceptsInternal($request->bearerToken(), $request->ip()), 404);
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
            abort_unless($media->kind === 'video' && $media->provider === $vod->provider() && in_array($media->state, ['pending', 'uploading'], true), 409);
            if ($media->state === 'pending') {
                $started = DB::table('media_versions')->where('id', $version)->where('state', 'pending')
                    ->where(fn ($query) => $query->whereNull('created_at')->orWhere('created_at', '>', now()->subDay()))
                    ->update(['state' => 'uploading', 'external_id' => $version]);
                abort_unless($started === 1, 409, 'Reserva expirada. Anexe o arquivo novamente.');
                DB::table('ingestions')->insert(['version_id' => $version, 'state' => 'pending', 'created_at' => now(), 'next_attempt_at' => now()]);
                Audit::record($actor, 'vod.upload_authorized', $version);
            } else {
                DB::table('ingestions')->where('version_id', $version)->where('state', 'pending')
                    ->update(['attempts' => 0, 'next_attempt_at' => now()]);
            }
        });
        $chunkSize = $vod->uploadChunkSize();
        $time = now()->addMinutes($chunkSize === null ? 10 : 60)->timestamp;

        return response()->json([
            'url' => $vod->path('upload', $version, $time), 'maxBytes' => $vod->uploadLimit(),
        ] + ($chunkSize === null ? [] : ['chunkBytes' => $chunkSize]))
            ->header('Cache-Control', 'no-store, private');
    }

    public function cancelUpload(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'editor');
        $episode = DB::transaction(function () use ($request, $title, $version, $publication): ?string {
            $publication->lockTitle($title);
            $media = $publication->version($title, $version);
            $cancelled = DB::table('media_versions')->where('id', $version)->where('kind', 'video')
                ->whereIn('state', ['pending', 'uploading'])->update(['state' => 'expired', 'updated_at' => now()]);
            abort_unless($cancelled === 1, 409);
            DB::table('ingestions')->where('version_id', $version)->where('state', 'pending')->update(['state' => 'expired']);
            DB::table('pending_publications')->where('video_id', $version)->delete();
            Audit::record((int) $request->user()?->getAuthIdentifier(), 'vod.cancelled', $version);

            return $media->episode_id;
        });

        $destination = route('admin.title', $title);

        return redirect()->to($episode === null ? $destination : $destination.'#episodio-'.$episode)
            ->with('status', 'Envio cancelado. Você pode anexar o arquivo novamente.');
    }

    public function progress(string $title, string $version, Publication $publication, VodGateway $vod): JsonResponse
    {
        abort_unless(Gate::allows('editorial', 'editor') || Gate::allows('editorial', 'publisher'), 403);
        $media = $publication->version($title, $version);
        abort_unless($media->kind === 'video', 404);
        $state = $media->state;
        $progress = $state === 'ready' ? 100 : null;
        if ($state === 'uploading' && $vod->enabled() && $vod->supports($media->provider)) {
            try {
                $provider = $vod->status($version);
                $state = match ($provider['state']) {
                    'waiting' => 'pending',
                    'failed' => 'failed',
                    default => 'processing',
                };
                $progress = $provider['state'] === 'processed' ? 99 : ($provider['progress'] ?? null);
            } catch (\RuntimeException) {
                // Keep showing the database state while the provider is unavailable.
            }
        }

        return response()->json(compact('state', 'progress'))->header('Cache-Control', 'private, no-store');
    }

    public function event(Request $request, VodGateway $vod): Response
    {
        abort_unless($vod->acceptsEvent((string) $request->header('X-Cine-Timestamp'), (string) $request->header('X-Cine-Signature'), $request->getContent()), 401);
        $environment = $vod->provider() === 'gateway' ? 'production' : 'local';
        $data = $request->validate(['id' => 'required|string|max:120', 'version' => 'required|uuid', 'environment' => 'required|in:'.$environment]);
        $shouldQueue = DB::transaction(function () use ($data, $vod): bool {
            $ingestion = DB::table('ingestions')->where('version_id', $data['version'])->lockForUpdate()->first();
            abort_if($ingestion === null || ! DB::table('media_versions')->where('id', $data['version'])->where('provider', $vod->provider())->exists(), 404);
            $inserted = DB::table('vod_events')->insertOrIgnore([
                'event_id' => $data['id'], 'version_id' => $data['version'], 'received_at' => now(),
                'processed_at' => $ingestion->state === 'pending' ? null : now(),
            ]);
            if ($inserted === 1 && $ingestion->state === 'pending') {
                DB::table('ingestions')->where('version_id', $data['version'])->update(['next_attempt_at' => now()]);

                return true;
            }

            return false;
        });
        if ($shouldQueue) {
            try {
                Queue::connection('redis')->push(new ReconcileUpload($data['version']));
            } catch (\RedisException) {
                Log::warning('Evento de vídeo persistido para reconciliação pelo agendador. Fila Redis indisponível.');
            }
        }

        return response()->noContent();
    }
}
