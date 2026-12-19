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

    public function store(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'editor');
        $data = $request->validate(['captions' => 'required|file|max:256', 'source_ref' => 'required|string|max:2048']);
        $content = CaptionTrack::normalize($data['captions']->getContent());
        if ($content === null) {
            throw ValidationException::withMessages(['captions' => 'Envie um WebVTT em UTF-8 com pelo menos uma legenda e tempos válidos.']);
        }
        DB::transaction(function () use ($request, $publication, $title, $version, $data, $content): void {
            $publication->lockTitle($title);
            $media = $publication->version($title, $version);
            abort_unless($media->kind === 'video' && $media->state !== 'withdrawn', 409);
            abort_if(DB::table('caption_tracks')->where('version_id', $version)->whereNotNull('withdrawn_at')->exists(), 409);
            $hash = hash('sha256', $content);
            DB::table('caption_tracks')->updateOrInsert(['version_id' => $version], [
                'content' => $content, 'source_ref' => $data['source_ref'], 'sha256' => $hash, 'needs_review' => false,
            ]);
            Audit::record((int) $request->user()?->getAuthIdentifier(), 'captions.submitted', $version, ['sha256' => $hash]);
        });

        return redirect()->to(route('admin.title', $title).'#legendas')->with('status', 'Legenda salva.');
    }

    public function withdraw(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'publisher');
        DB::transaction(function () use ($request, $publication, $title, $version): void {
            $publication->lockTitle($title);
            $publication->version($title, $version);
            $removed = DB::table('caption_tracks')->where('version_id', $version)->whereNull('withdrawn_at')
                ->update(['withdrawn_at' => now(), 'needs_review' => false]);
            if ($removed > 0) {
                Audit::record((int) $request->user()?->getAuthIdentifier(), 'captions.withdrawn', $version);
            }
        });

        return redirect()->to(route('admin.title', $title).'#legendas')->with('status', 'Legenda retirada.');
    }
}
