<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\AvailableMedia;
use App\Editorial\MediaRegistration;
use App\Editorial\Publication;
use App\Vod\VodGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class MediaController
{
    public function art(string $version, Catalog $catalog): Response
    {
        $cover = AvailableMedia::query('art')->selectRaw('1')
            ->whereColumn('media_versions.id', 'titles.active_art_id')
            ->whereColumn('media_versions.title_id', 'titles.id');
        $content = DB::table('art_contents')->where('version_id', $version)
            ->whereExists($catalog->visibleTitles()->selectRaw('1')
                ->whereColumn('titles.active_art_id', 'art_contents.version_id')->whereExists($cover))
            ->first(['mime_type', 'encoded']);

        return $this->coverResponse($content);
    }

    public function previewCover(string $title, string $version): Response
    {
        Gate::authorize('editorial.cover-preview');
        $content = DB::table('art_contents')->join('media_versions', 'media_versions.id', '=', 'art_contents.version_id')
            ->where('media_versions.title_id', $title)->where('media_versions.kind', 'art')->where('art_contents.version_id', $version)
            ->whereIn('mime_type', ['image/png', 'image/jpeg', 'image/webp'])->first(['mime_type', 'encoded']);

        return $this->coverResponse($content);
    }

    private function coverResponse(?stdClass $content): Response
    {
        abort_if($content === null, 404);
        $image = base64_decode($content->encoded, true);
        abort_if($image === false, 404);

        return response($image)->header('Content-Type', $content->mime_type)->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function store(Request $request, string $title, Publication $publication, VodGateway $vod, MediaRegistration $registration): JsonResponse|RedirectResponse
    {
        Gate::authorize('editorial', 'editor');
        $data = $request->validate([
            'kind' => 'required|in:art,video', 'source_ref' => 'required|string|max:2048',
            'episode_id' => 'nullable|uuid',
            'image' => 'required_if:kind,art|prohibited_if:kind,video|'.MediaRegistration::COVER_RULES,
        ]);
        $actor = (int) $request->user()?->getAuthIdentifier();
        $episode = $data['episode_id'] ?? null;
        abort_if($data['kind'] === 'art' && $episode !== null, 422);
        abort_if($data['kind'] === 'video' && ! $vod->enabled(), 503, 'O provedor de vídeo precisa estar ativo.');
        $id = DB::transaction(function () use ($data, $title, $publication, $episode, $actor, $vod, $registration): string {
            $record = $publication->lockTitle($title);
            abort_if($data['kind'] === 'video' && $record->type === 'series' && $episode === null, 422);
            if ($episode !== null) {
                $publication->episode($title, $episode);
            }

            return $registration->register($title, $actor, $data['kind'], $data['kind'] === 'art' ? 'art' : $vod->provider(), $data['source_ref'], $data['image'] ?? null, $episode);
        });

        if ($request->expectsJson() && $data['kind'] === 'video') {
            $destination = route('admin.title', array_filter(['title' => $title, 'episode' => $episode, 'envio' => $id]));

            return response()->json([
                'destination' => $episode === null ? $destination : $destination.'#episodio-'.$episode,
                'ticketUrl' => route('admin.video.ticket', ['title' => $title, 'version' => $id]),
            ]);
        }

        return to_route('admin.title', ['title' => $title, 'envio' => $id]);
    }
}
