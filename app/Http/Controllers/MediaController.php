<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\Publication;
use App\Vod\VodGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class MediaController
{
    public function art(string $version, Catalog $catalog): Response
    {
        $content = DB::table('art_contents')->where('version_id', $version)
            ->whereExists($catalog->titles()->selectRaw('1')->whereColumn('titles.active_art_id', 'art_contents.version_id'))
            ->first(['mime_type', 'encoded']);
        abort_if($content === null, 404);
        $image = base64_decode($content->encoded, true);
        abort_if($image === false, 404);

        return response($image)->header('Content-Type', $content->mime_type)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $title, Publication $publication, VodGateway $vod): RedirectResponse
    {
        Gate::authorize('editorial', 'editor');
        $data = $request->validate([
            'kind' => 'required|in:art,video', 'source_ref' => 'required|string|max:2048',
            'episode_id' => 'nullable|uuid',
            'image' => 'required_if:kind,art|prohibited_if:kind,video|image|mimetypes:image/png,image/jpeg,image/webp|max:768|dimensions:max_width=4096,max_height=4096',
        ]);
        $actor = (int) $request->user()?->getAuthIdentifier();
        $episode = $data['episode_id'] ?? null;
        abort_if($data['kind'] === 'art' && $episode !== null, 422);
        DB::transaction(function () use ($data, $title, $publication, $episode, $actor, $vod): void {
            $record = $publication->lockTitle($title);
            abort_if($data['kind'] === 'video' && $record->type === 'series' && $episode === null, 422);
            if ($episode !== null) {
                $publication->episode($title, $episode);
            }
            $id = Str::uuid()->toString();
            $file = $data['image'] ?? null;
            $image = $file?->getContent();
            DB::table('media_versions')->insert([
                'id' => $id, 'kind' => $data['kind'], 'provider' => $data['kind'] === 'art' ? 'art' : $vod->provider(),
                'source_ref' => $data['source_ref'], 'title_id' => $episode === null ? $title : null,
                'episode_id' => $episode, 'created_at' => now(), 'sha256' => $image === null ? null : hash('sha256', $image),
            ]);
            if ($file !== null && $image !== null) {
                DB::table('art_contents')->insert(['version_id' => $id, 'mime_type' => $file->getMimeType(), 'encoded' => base64_encode($image)]);
            }
            Audit::record($actor, 'media.created', $id);
        });

        return to_route('admin.title', $title);
    }

    public function review(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'reviewer');
        $data = $request->validate(['sha256' => 'required|regex:/^[a-f0-9]{64}$/']);
        $actor = (int) $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($publication, $title, $version, $data, $actor): void {
            $publication->lockTitle($title);
            $media = $publication->version($title, $version);
            abort_if($media->rights_state === 'revoked' || $media->state === 'ready', 409);
            abort_if($media->kind === 'video' && $media->state !== 'processed', 422, 'Aguarde a confirmação de processamento.');
            abort_unless($media->sha256 === $data['sha256'], 422, 'O hash deve corresponder ao original recebido.');
            DB::table('media_versions')->where('id', $version)->update(['sha256' => $data['sha256'], 'state' => 'ready', 'updated_at' => now()]);
            Audit::record($actor, 'media.technical_review', $version);
        });

        return to_route('admin.title', $title);
    }

    public function approve(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'rights');
        $data = $request->validate([
            'rights_ref' => 'required|string|max:2048', 'rights_from' => 'nullable|date',
            'rights_until' => 'nullable|date|after:now', 'withdrawal_limit_seconds' => 'required|integer|between:1,3600',
        ]);
        abort_if(isset($data['rights_from'], $data['rights_until']) && strtotime($data['rights_from']) >= strtotime($data['rights_until']), 422);
        $actor = (int) $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($publication, $title, $version, $data, $actor): void {
            $publication->lockTitle($title);
            $media = $publication->version($title, $version);
            abort_unless($media->rights_state === 'pending', 409);
            DB::table('media_versions')->where('id', $version)->update($data + ['rights_state' => 'approved', 'updated_at' => now()]);
            Audit::record($actor, 'rights.approved', $version);
        });

        return to_route('admin.title', $title);
    }

    public function revoke(Request $request, string $title, string $version, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'rights');
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $actor = (int) $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($publication, $title, $version, $data, $actor): void {
            $publication->lockTitle($title);
            $media = $publication->version($title, $version);
            if ($media->rights_state !== 'revoked') {
                DB::table('media_versions')->where('id', $version)->update(['rights_state' => 'revoked', 'updated_at' => now()]);
                Audit::record($actor, 'rights.revoked', $version, ['reason' => $data['reason']]);
            }
        });

        return to_route('admin.title', $title);
    }
}
