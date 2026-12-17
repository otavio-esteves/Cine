<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\Publication;
use App\Vod\CaptionTrack;
use App\Vod\Playback;
use App\Vod\VodGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class CaptionController
{
    public function show(string $version, Catalog $catalog, Playback $playback, VodGateway $vod): Response
    {
        $media = $playback->publicVersion($version, $catalog);
        abort_if($media === null || ! $vod->supports($media->provider), 404);
        $content = CaptionTrack::available($version)->value('content');
        abort_unless(is_string($content), 404);

        return response($content)->header('Content-Type', 'text/vtt; charset=UTF-8');
    }

    public function preview(string $title, string $version, Publication $publication): Response
    {
        Gate::authorize('editorial', 'reviewer');
        $publication->version($title, $version);
        $content = DB::table('caption_tracks')->where('version_id', $version)->value('content');
        abort_unless(is_string($content), 404);

        return response($content)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function store(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'editor');
        $data = $request->validate(['captions' => 'required|file|max:256', 'source_ref' => 'required|string|max:2048']);
        $content = CaptionTrack::normalize($data['captions']->getContent());
        if ($content === null) {
            throw ValidationException::withMessages(['captions' => 'Envie um WebVTT em UTF-8 com pelo menos uma legenda e tempos válidos.']);
        }
        DB::transaction(function () use ($request, $publication, $title, $version, $data, $content): void {
            $track = $this->lockTrack($publication, $title, $version);
            abort_if($track?->rights_ref !== null || $track?->revoked_at !== null, 409);
            $hash = hash('sha256', $content);
            DB::table('caption_tracks')->updateOrInsert(['version_id' => $version], [
                'content' => $content, 'source_ref' => $data['source_ref'], 'sha256' => $hash, 'reviewed_at' => null,
            ]);
            Audit::record((int) $request->user()?->getAuthIdentifier(), 'captions.submitted', $version, ['sha256' => $hash]);
        });

        return to_route('admin.title', $title);
    }

    public function review(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'reviewer');
        $data = $request->validate(['sha256' => 'required|regex:/^[a-f0-9]{64}$/D']);
        DB::transaction(function () use ($request, $publication, $title, $version, $data): void {
            $track = $this->lockTrack($publication, $title, $version);
            abort_if($track === null || $track->revoked_at !== null || $track->reviewed_at !== null || $track->sha256 !== $data['sha256'], 409);
            DB::table('caption_tracks')->where('version_id', $version)->update(['reviewed_at' => now()]);
            Audit::record((int) $request->user()?->getAuthIdentifier(), 'captions.reviewed', $version, ['sha256' => $track->sha256]);
        });

        return to_route('admin.title', $title);
    }

    public function approve(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'rights');
        $data = $request->validate(['rights_ref' => 'required|string|max:2048', 'rights_until' => 'nullable|date|after:now', 'sha256' => 'required|regex:/^[a-f0-9]{64}$/D']);
        DB::transaction(function () use ($request, $publication, $title, $version, $data): void {
            $track = $this->lockTrack($publication, $title, $version);
            abort_if($track === null || $track->revoked_at !== null || $track->reviewed_at === null || $track->rights_ref !== null || $track->sha256 !== $data['sha256'], 409);
            DB::table('caption_tracks')->where('version_id', $version)->update(['rights_ref' => $data['rights_ref'], 'rights_until' => $data['rights_until'] ?? null]);
            Audit::record((int) $request->user()?->getAuthIdentifier(), 'captions.approved', $version, ['sha256' => $track->sha256]);
        });

        return to_route('admin.title', $title);
    }

    public function revoke(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'rights');
        $data = $request->validate(['reason' => 'required|string|max:500']);
        DB::transaction(function () use ($request, $publication, $title, $version, $data): void {
            $track = $this->lockTrack($publication, $title, $version);
            abort_if($track === null, 404);
            if ($track->revoked_at === null) {
                DB::table('caption_tracks')->where('version_id', $version)->update(['revoked_at' => now()]);
                Audit::record((int) $request->user()?->getAuthIdentifier(), 'captions.revoked', $version, ['reason' => $data['reason']]);
            }
        });

        return to_route('admin.title', $title);
    }

    private function lockTrack(Publication $publication, string $title, string $version): ?stdClass
    {
        $publication->lockTitle($title);
        $media = $publication->version($title, $version);
        abort_unless($media->kind === 'video' && $media->rights_state !== 'revoked', 409);

        return DB::table('caption_tracks')->where('version_id', $version)->first();
    }
}
