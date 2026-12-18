<?php

namespace App\Editorial;

use App\Catalog\Catalog;
use Illuminate\Database\Query\Builder;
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

    /** @return array{cover: ?stdClass, video: ?stdClass, pending: list<string>} */
    public function options(stdClass $title, ?string $artId = null, ?string $videoId = null): array
    {
        $cover = $this->latest(AvailableMedia::query('art')->where('title_id', $title->id), $title->active_art_id, $artId);
        $film = $title->type === 'film';
        $videos = AvailableMedia::query('video');
        if ($film) {
            $videos->where('title_id', $title->id);
            $video = $this->latest(clone $videos, $title->active_video_id, $videoId);
            if ($videoId === null && $video?->sha256 !== null && $title->active_video_id !== null && $video->id !== $title->active_video_id) {
                $video = $videos->where('id', $title->active_video_id)->where('sha256', $video->sha256)->first() ?? $video;
            }
        } else {
            $video = $videos->whereIn('id', app(Catalog::class)->episodes()->where('seasons.title_id', $title->id)->select('episodes.active_video_id'))->first();
        }

        $pending = [];
        if ($cover === null) {
            $pending[] = 'Anexe uma capa.';
        }
        if ($video === null) {
            $pending[] = $film ? 'Envie um vídeo e aguarde o processamento.' : 'Publique ao menos um episódio.';
        }

        return compact('cover', 'video', 'pending');
    }

    private function latest(Builder $query, ?string $active, ?string $requested): ?stdClass
    {
        return $query->when($requested !== null, fn (Builder $query) => $query->where('id', $requested))
            ->orderByRaw('created_at DESC NULLS LAST')
            ->when($active !== null, fn (Builder $query) => $query->orderByRaw('id = ? DESC', [$active]))
            ->orderBy('id')
            ->first(['id', 'source_ref', 'sha256']);
    }

    public function publishTitle(int $actor, string $titleId, int $revision, ?string $artId = null, ?string $videoId = null): string
    {
        return DB::transaction(function () use ($actor, $titleId, $revision, $artId, $videoId): string {
            $title = $this->lockTitle($titleId);
            abort_unless($title->revision === $revision, 409);
            $options = $this->options($title, $artId, $videoId);
            abort_if($options['cover'] === null || $options['video'] === null, 422, implode(' ', $options['pending']));
            $artId = $options['cover']->id;
            $videoId = $title->type === 'film' ? $options['video']->id : null;

            DB::table('titles')->where('id', $titleId)->update([
                'active_art_id' => $artId, 'active_video_id' => $videoId, 'art_url' => null,
                'published_at' => now(), 'withdrawn_at' => null, 'revision' => $revision + 1,
            ]);
            Audit::record($actor, 'title.published', $titleId, ['art' => $artId, 'video' => $videoId, 'revision' => $revision + 1]);

            if ($title->published_at === null || $title->withdrawn_at !== null) {
                return 'Obra publicada.';
            }

            return $title->active_art_id !== $artId ? 'Publicação atualizada com a nova capa.' : 'Publicação atualizada.';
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
                $video = AvailableMedia::query('video')->where('episode_id', $episodeId)->where('id', $version);
                abort_unless($video->exists(), 422, 'Aguarde o processamento do vídeo.');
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
