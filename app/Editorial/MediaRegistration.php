<?php

namespace App\Editorial;

use App\Vod\EmbeddedVideo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MediaRegistration
{
    public const COVER_MAX_KIB = 768;

    public const COVER_RULES = 'image|mimetypes:image/png,image/jpeg,image/webp|max:'.self::COVER_MAX_KIB.'|dimensions:max_width=4096,max_height=4096';

    public function register(string $title, ?int $actor, string $kind, string $provider, string $source, ?UploadedFile $cover = null, ?string $episode = null): string
    {
        $id = Str::uuid()->toString();
        $image = $cover?->getContent();
        DB::table('media_versions')->insert([
            'id' => $id, 'kind' => $kind, 'provider' => $provider, 'source_ref' => $source,
            'title_id' => $episode === null ? $title : null, 'episode_id' => $episode,
            'state' => $image !== null || $provider === EmbeddedVideo::PROVIDER ? 'ready' : 'pending',
            'created_at' => DB::raw('clock_timestamp()'), 'sha256' => $image === null ? null : hash('sha256', $image),
        ]);
        if ($cover !== null && $image !== null) {
            DB::table('art_contents')->insert(['version_id' => $id, 'mime_type' => $cover->getMimeType(), 'encoded' => base64_encode($image)]);
        }
        Audit::record($actor, 'media.created', $id);

        return $id;
    }
}
