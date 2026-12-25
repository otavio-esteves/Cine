<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\Publication;
use App\Vod\VodGateway;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use stdClass;

final class StorageController
{
    public function __invoke(Request $request, VodGateway $vod): Response
    {
        Gate::authorize('editorial', 'identity');
        $term = $request->query('q', '');
        abort_unless(is_string($term) && mb_strlen($term) <= 255, 422);
        $term = trim($term);
        $unlinkedOnly = $request->boolean('sem_vinculo');
        $inventory = $vod->storageInventory();
        $entries = collect($inventory['entries'] ?? []);

        $media = $entries->pluck('id')->chunk(500)->flatMap(fn ($ids) => $this->media()->whereIn('media.id', $ids)->get())->keyBy('id');

        $unlinked = $entries->reject(fn ($entry) => $media->has($entry['id']))->count();
        $search = Catalog::normalize($term);
        $matched = $entries->map(function (array $entry) use ($media, $vod): array {
            $record = $media->get($entry['id']);
            $protection = $entry['state'] === 'processing' ? 'O vídeo está em processamento.' : $this->protection($record, $vod);

            return $entry + ['media' => $record, 'total' => array_sum($entry['bytes']), 'protection' => $protection];
        })->filter(function (array $entry) use ($search, $unlinkedOnly): bool {
            if ($unlinkedOnly && $entry['media'] !== null) {
                return false;
            }
            $media = $entry['media'];

            return $search === '' || str_contains(Catalog::normalize(implode(' ', [
                $entry['id'], $media?->title_name, $media?->episode_name, $media?->source_ref,
            ])), $search);
        })->sortByDesc('total');

        $size = 20;
        $page = max(1, min($request->integer('page', 1), (int) ceil($matched->count() / $size)));
        $rows = new LengthAwarePaginator($matched->forPage($page, $size)->values(), $matched->count(), $size, $page, [
            'path' => route('admin.storage'),
        ]);
        $rows->appends(array_filter(['q' => $term, 'sem_vinculo' => $unlinkedOnly ? '1' : null],
            fn (?string $value): bool => $value !== '' && $value !== null));

        $databaseBytes = (int) DB::selectOne('select pg_database_size(current_database()) as bytes')->bytes;
        $covers = DB::table('art_contents')->count();
        $captions = DB::table('caption_tracks')->count();

        return response()->view('admin.storage', compact('inventory', 'rows', 'unlinked', 'term', 'unlinkedOnly', 'databaseBytes', 'covers', 'captions'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, string $version, VodGateway $vod, Publication $publication): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        abort_unless($vod->enabled() && $vod->provider() === 'local', 503);
        $destination = $this->deleteDestination($request);
        $actor = (int) $request->user()?->getAuthIdentifier();

        $protection = DB::transaction(function () use ($version, $vod, $publication, $actor): ?string {
            $media = $this->media()->where('media.id', $version)->first();
            if ($media?->title_id !== null) {
                $publication->lockTitle($media->title_id);
                $media = $this->media()->where('media.id', $version)->first();
            }
            $reason = $this->protection($media, $vod);
            if ($reason !== null) {
                return $reason;
            }
            if ($media !== null && $media->state !== 'withdrawn') {
                // Remove the version from publication candidates before removing its files.
                DB::table('media_versions')->where('id', $version)->update(['state' => 'withdrawn', 'updated_at' => now()]);
                Audit::record($actor, 'vod.withdrawn_for_deletion', $version);
            }

            return null;
        });
        if ($protection !== null) {
            return $destination->withErrors(['storage' => $protection]);
        }

        $status = $vod->deleteStoredVideo($version);
        if ($status !== 204) {
            return $destination->withErrors(['storage' => $status === 409
                ? 'Aguarde o fim do envio ou do processamento para deletar o vídeo.'
                : 'Não foi possível confirmar a exclusão no servidor. Atualize a lista e tente novamente.']);
        }
        Audit::record($actor, 'vod.files_deleted', $version);

        return $destination->with('status', 'Arquivos do vídeo deletados.');
    }

    public function destroyOriginal(Request $request, string $version, VodGateway $vod): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        $destination = $this->deleteDestination($request);

        $status = $vod->deleteStoredOriginal($version);
        if ($status !== 204) {
            return $destination->withErrors(['storage' => match ($status) {
                409 => 'O original está em uso ou a reprodução completa ainda precisa ser verificada.',
                412 => 'Confira uma cópia independente e íntegra antes de deletar o original.',
                default => 'Não foi possível confirmar a exclusão no servidor. Atualize a lista e tente novamente.',
            }]);
        }
        Audit::record((int) $request->user()->getAuthIdentifier(), 'vod.original_deleted', $version);

        return $destination->with('status', 'Original deletado. A reprodução continua disponível.');
    }

    private function deleteDestination(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'confirm' => 'accepted', 'q' => 'nullable|string|max:255',
            'sem_vinculo' => 'nullable|boolean', 'page' => 'nullable|integer|min:1',
        ]);

        return to_route('admin.storage', array_diff_key($data, ['confirm' => null]));
    }

    private function media(): Builder
    {
        return DB::table('media_versions as media')
            ->leftJoin('episodes', 'episodes.id', '=', 'media.episode_id')
            ->leftJoin('seasons', 'seasons.id', '=', 'episodes.season_id')
            ->leftJoin('titles', 'titles.id', '=', DB::raw('coalesce(media.title_id, seasons.title_id)'))
            ->select([
                'media.id', 'media.kind', 'media.provider', 'media.state', 'media.source_ref',
                'titles.id as title_id', 'titles.name as title_name', 'episodes.name as episode_name',
                DB::raw('coalesce(episodes.active_video_id, titles.active_video_id) = media.id as active'),
                DB::raw('exists (select 1 from pending_publications where video_id = media.id) as scheduled'),
                DB::raw("exists (select 1 from ingestions where version_id = media.id and state = 'pending') as ingesting"),
            ]);
    }

    private function protection(?stdClass $media, VodGateway $vod): ?string
    {
        if ($media === null) {
            return null;
        }

        return match (true) {
            $media->kind !== 'video' || ! $vod->supports($media->provider) => 'O arquivo pertence a outro provedor.',
            (bool) $media->active => 'Selecione outra versão na ficha antes de deletar este vídeo.',
            (bool) $media->scheduled => 'Há uma publicação agendada para este vídeo.',
            $media->ingesting || in_array($media->state, ['pending', 'uploading'], true) => 'O vídeo está em envio ou processamento.',
            default => null,
        };
    }
}
