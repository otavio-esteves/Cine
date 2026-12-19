<?php

namespace App\Editorial;

use App\Catalog\Catalog;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

    public function publishSaved(int $actor, int $actorVersion, string $titleId, ?string $videoId, ?string $episodeId): string
    {
        $title = $this->lockTitle($titleId);
        DB::table('pending_publications')->where('title_id', $titleId)->where('episode_id', $episodeId)->delete();
        $episode = $episodeId === null ? null : $this->episode($titleId, $episodeId);
        $options = $this->options($title);
        $artId = $options['cover']->id ?? null;
        if ($artId === null) {
            return 'Ficha salva. Anexe uma capa para publicar.';
        }
        if ($title->type === 'series') {
            $this->advanceEpisodeRequests($titleId, $title->revision - 1, $artId);
        }
        if ($episode !== null && ! $this->seasonIsPublished($episode->season_id)) {
            return 'Ficha salva. Publique a temporada antes de publicar o episódio.';
        }

        $video = $videoId === null ? null : $this->version($titleId, $videoId);
        if ($video === null && ($title->type === 'film' || $episode !== null)) {
            $video = DB::table('media_versions')->where('kind', 'video')
                ->when($episode === null, fn (Builder $query) => $query->where('title_id', $titleId),
                    fn (Builder $query) => $query->where('episode_id', $episode->id))
                ->orderByRaw('created_at DESC NULLS LAST')->orderBy('id')->first();
        }
        if ($videoId === null && $video?->state === 'pending') {
            return 'Ficha salva. Anexe novamente o vídeo para iniciar o envio.';
        }
        if ($video !== null && in_array($video->state, ['pending', 'uploading'], true)) {
            DB::table('pending_publications')->insert([
                'title_id' => $titleId, 'video_id' => $video->id, 'art_id' => $artId,
                'actor_id' => $actor, 'actor_version' => $actorVersion,
                'title_revision' => $title->revision, 'episode_id' => $episodeId, 'episode_revision' => $episode?->revision,
            ]);

            return 'Publicação agendada para quando o vídeo estiver pronto.';
        }
        if ($episode !== null) {
            $ready = $this->latest(AvailableMedia::query('video')->where('episode_id', $episode->id), $episode->active_video_id, $videoId);
            if ($ready === null) {
                return 'Ficha salva. Envie um vídeo para publicar o episódio.';
            }
            $this->publishEpisode($actor, $titleId, $episode->id, $episode->revision, $ready->id);
        } elseif ($options['video'] === null) {
            return 'Ficha salva. '.implode(' ', $options['pending']);
        }

        return $this->publishTitle($actor, $titleId, $title->revision, $artId);
    }

    private function advanceEpisodeRequests(string $titleId, int $revision, string $artId): void
    {
        // Carry approvals across a shared publication, never across an intervening draft.
        $siblings = DB::table('pending_publications')->where('title_id', $titleId)
            ->whereNotNull('episode_id')->where('title_revision', $revision);
        abort_if((clone $siblings)->where('art_id', '!=', $artId)->exists(), 409,
            'Há episódios agendados com outra capa. Aguarde a conclusão antes de trocar a capa.');
        $siblings->update(['title_revision' => $revision + 1]);
    }

    public function completePending(stdClass $title, stdClass $video, bool $ready): void
    {
        $pending = DB::table('pending_publications')->where('title_id', $title->id)->where('video_id', $video->id);
        $request = (clone $pending)->first();
        if ($request === null) {
            return;
        }
        $pending->delete();
        if (! $ready || $title->revision !== $request->title_revision || $video->episode_id !== $request->episode_id) {
            return;
        }

        $actor = User::query()->lockForUpdate()->find($request->actor_id);
        if ($actor === null || $actor->session_version !== $request->actor_version || ! Gate::forUser($actor)->allows('editorial', 'publisher')) {
            return;
        }
        if (! AvailableMedia::query('art')->where('title_id', $title->id)->where('id', $request->art_id)->exists()
            || ! AvailableMedia::query('video')->where('id', $video->id)->exists()) {
            return;
        }
        if ($video->episode_id !== null) {
            $episode = $this->episode($title->id, $video->episode_id);
            if ($episode->revision !== $request->episode_revision || ! $this->seasonIsPublished($episode->season_id)) {
                return;
            }
            $this->publishEpisode($actor->id, $title->id, $episode->id, $episode->revision, $video->id);
        }
        $this->publishTitle($actor->id, $title->id, $title->revision, $request->art_id, $video->episode_id === null ? $video->id : null);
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
            if ($title->type === 'series') {
                $this->advanceEpisodeRequests($titleId, $revision, $artId);
            }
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
            DB::table('pending_publications')->where('title_id', $titleId)->delete();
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
            DB::table('pending_publications')->where('episode_id', $episodeId)->delete();
            $values = ['withdrawn_at' => now(), 'revision' => $revision + 1];
            if ($version !== null) {
                $video = AvailableMedia::query('video')->where('episode_id', $episodeId)->where('id', $version);
                abort_unless($video->exists(), 422, 'Aguarde o processamento do vídeo.');
                abort_unless($this->seasonIsPublished($episode->season_id), 422, 'Publique a temporada antes do episódio.');
                $values = ['active_video_id' => $version, 'published_at' => now(), 'withdrawn_at' => null, 'revision' => $revision + 1];
            }
            DB::table('episodes')->where('id', $episodeId)->update($values);
            Audit::record($actor, $version === null ? 'episode.withdrawn' : 'episode.published', $episodeId, ['video' => $version, 'revision' => $revision + 1]);
        });
    }

    private function seasonIsPublished(int $id): bool
    {
        return DB::table('seasons')->where('id', $id)->where('published_at', '<=', now())->whereNull('withdrawn_at')->exists();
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
