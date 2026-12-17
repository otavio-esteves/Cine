<?php

namespace App\Editorial;

use App\Catalog\Catalog;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Publication
{
    public function lockTitle(string $id): stdClass
    {
        $title = DB::table('titles')->where('id', $id)->lockForUpdate()->first();
        abort_if($title === null, 404);

        return $title;
    }

    public function publishTitle(int $actor, string $titleId, int $revision, string $artId, ?string $videoId): void
    {
        DB::transaction(function () use ($actor, $titleId, $revision, $artId, $videoId): void {
            $title = $this->lockTitle($titleId);
            abort_unless($title->revision === $revision, 409);
            $art = MediaRights::eligible('art')->where('title_id', $titleId)->where('id', $artId)->first();
            abort_if($art === null || trim($title->art_alt) === '', 422, 'Selecione uma arte aprovada e informe seu texto alternativo.');
            if ($title->type === 'film') {
                abort_unless($title->duration_seconds > 0 && MediaRights::eligible('video')->where('title_id', $titleId)->where('id', $videoId)->exists(), 422, 'Selecione uma versão de vídeo aprovada.');
            } else {
                abort_unless(app(Catalog::class)->episodes()->where('seasons.title_id', $titleId)->exists(), 422, 'Publique ao menos um episódio elegível.');
                $videoId = null;
            }
            DB::table('titles')->where('id', $titleId)->update([
                'active_art_id' => $artId, 'active_video_id' => $videoId, 'art_url' => null,
                'art_approved' => true, 'published_at' => now(), 'withdrawn_at' => null, 'revision' => $revision + 1,
            ]);
            Audit::record($actor, 'title.published', $titleId, ['art' => $artId, 'video' => $videoId, 'revision' => $revision + 1]);
        });
    }

    public function withdrawTitle(int $actor, string $titleId, int $revision): void
    {
        DB::transaction(function () use ($actor, $titleId, $revision): void {
            $title = $this->lockTitle($titleId);
            abort_unless($title->revision === $revision, 409);
            DB::table('titles')->where('id', $titleId)->update(['withdrawn_at' => now(), 'revision' => $revision + 1]);
            Audit::record($actor, 'title.withdrawn', $titleId, ['revision' => $revision + 1]);
        });
    }

    public function publishEpisode(int $actor, string $titleId, string $episodeId, int $revision, ?string $version): void
    {
        DB::transaction(function () use ($actor, $titleId, $episodeId, $revision, $version): void {
            $this->lockTitle($titleId);
            $episode = $this->episode($titleId, $episodeId);
            abort_unless($episode->revision === $revision, 409);
            $values = ['withdrawn_at' => now(), 'revision' => $revision + 1];
            if ($version !== null) {
                abort_unless($episode->duration_seconds > 0 && MediaRights::eligible('video')->where('episode_id', $episodeId)->where('id', $version)->exists(), 422);
                abort_unless(DB::table('seasons')->where('id', $episode->season_id)->where('published_at', '<=', now())->whereNull('withdrawn_at')->exists(), 422, 'Publique a temporada antes do episódio.');
                $values = ['active_video_id' => $version, 'published_at' => now(), 'withdrawn_at' => null, 'revision' => $revision + 1];
            }
            DB::table('episodes')->where('id', $episodeId)->update($values);
            Audit::record($actor, $version === null ? 'episode.withdrawn' : 'episode.published', $episodeId, ['video' => $version, 'revision' => $revision + 1]);
        });
    }

    public function episode(string $titleId, string $episodeId): stdClass
    {
        $episode = DB::table('episodes')->join('seasons', 'episodes.season_id', '=', 'seasons.id')
            ->where('seasons.title_id', $titleId)->where('episodes.id', $episodeId)->first(['episodes.*']);
        abort_if($episode === null, 404);

        return $episode;
    }

    public function version(string $titleId, string $id): stdClass
    {
        $version = DB::table('media_versions')->where('id', $id)->where(function ($query) use ($titleId): void {
            $query->where('title_id', $titleId)->orWhereIn('episode_id', DB::table('episodes')
                ->join('seasons', 'episodes.season_id', '=', 'seasons.id')->where('seasons.title_id', $titleId)->select('episodes.id'));
        })->first();
        abort_if($version === null, 404);

        return $version;
    }
}
