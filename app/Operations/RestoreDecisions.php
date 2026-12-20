<?php

namespace App\Operations;

use App\Editorial\TitleDeletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;

final class RestoreDecisions
{
    public const TYPES = [
        'media.withdrawn', 'captions.withdrawn', 'captions.submitted', 'identity.permissions_updated', 'title.published', 'title.withdrawn', 'title.deleted',
        'vod.withdrawn_for_deletion', 'vod.files_deleted',
        'episode.published', 'episode.withdrawn', 'season.withdrawn', 'season.published',
        'identity.invite_consumed', 'identity.invite_revoked', 'identity.RecoveryCodeReplaced', 'identity.RecoveryCodesGenerated',
        'identity.TwoFactorAuthenticationEnabled', 'identity.TwoFactorAuthenticationConfirmed', 'identity.TwoFactorAuthenticationDisabled',
        'identity.email_updated', 'identity.password_updated', 'identity.sessions_revoked', 'identity.email_code_enabled',
        'identity.operator_recovery',
    ];

    /** @param array{id: int, action: string, resource: string} $event */
    public function apply(array $event): void
    {
        $resource = $event['resource'];
        $action = match ($event['action']) {
            'rights.revoked' => 'media.withdrawn',
            'captions.revoked' => 'captions.withdrawn',
            default => $event['action'],
        };
        $numeric = str_starts_with($action, 'identity.') || str_starts_with($action, 'season.');
        if (! in_array($action, self::TYPES, true) || $event['id'] < 1 || ($numeric ? ! ctype_digit($resource) : ! Str::isUuid($resource))) {
            throw new \InvalidArgumentException('Decisão de recuperação inválida.');
        }
        DB::transaction(function () use ($event, $resource, $action): void {
            $snapshot = DB::table('audit_events')->where('id', $event['id'])->first(['action', 'resource']);
            if ($snapshot !== null) {
                if ($snapshot->action !== $action || $snapshot->resource !== $resource) {
                    throw new \InvalidArgumentException('O arquivo de decisões e a cópia do banco têm eventos incompatíveis.');
                }

                return;
            }
            $recorded = DB::table('restore_receipts')->insertOrIgnore([
                'event_id' => $event['id'], 'restored_at' => now(), 'action' => $action, 'resource' => $resource,
            ]);
            if ($recorded !== 1) {
                $existing = DB::table('restore_receipts')->where('event_id', $event['id']);
                $receipt = (clone $existing)->lockForUpdate()->first();
                if ($receipt?->action === null && $receipt?->resource === null) {
                    $existing->update(['action' => $action, 'resource' => $resource]);
                } elseif ($receipt->action !== $action || $receipt->resource !== $resource) {
                    throw new \InvalidArgumentException('O arquivo contém uma decisão incompatível com o registro de restauração.');
                }

                return;
            }
            match ($action) {
                'media.withdrawn' => DB::table('media_versions')->where('id', $resource)->update(['state' => 'withdrawn']),
                'vod.withdrawn_for_deletion', 'vod.files_deleted' => DB::table('media_versions')->where('id', $resource)
                    ->where('kind', 'video')->update(['state' => 'withdrawn', 'updated_at' => now()]),
                'captions.submitted' => DB::table('caption_tracks')->where('version_id', $resource)
                    ->whereNull('withdrawn_at')->update(['needs_review' => true]),
                'captions.withdrawn' => DB::table('caption_tracks')->where('version_id', $resource)->update(['withdrawn_at' => now()]),
                'identity.permissions_updated', 'identity.email_updated', 'identity.password_updated' => DB::table('users')->where('id', $resource)->update([
                    'active' => false, 'session_version' => DB::raw('session_version + 1'), 'remember_token' => null,
                ]),
                'identity.sessions_revoked' => DB::table('users')->where('id', $resource)->update([
                    'session_version' => DB::raw('session_version + 1'), 'remember_token' => null,
                ]),
                'identity.RecoveryCodeReplaced', 'identity.RecoveryCodesGenerated',
                'identity.TwoFactorAuthenticationEnabled', 'identity.TwoFactorAuthenticationConfirmed',
                'identity.TwoFactorAuthenticationDisabled', 'identity.email_code_enabled', 'identity.operator_recovery' => DB::table('users')->where('id', $resource)->update([
                    'active' => false, 'session_version' => DB::raw('session_version + 1'), 'remember_token' => null,
                    'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
                    'email_code_confirmed_at' => null,
                ]),
                'identity.invite_consumed' => DB::table('editorial_invites')->where('id', $resource)->whereNull('used_at')->update(['used_at' => now()]),
                'identity.invite_revoked' => DB::table('editorial_invites')->where('id', $resource)->whereNull('used_at')->whereNull('revoked_at')
                    ->update(['revoked_at' => now(), 'expires_at' => now()]),
                'title.deleted' => TitleDeletion::remove($resource),
                'title.published', 'title.withdrawn' => DB::table('titles')->where('id', $resource)->update([
                    'withdrawn_at' => now(), 'revision' => DB::raw('revision + 1'),
                ]),
                'episode.published', 'episode.withdrawn' => DB::table('episodes')->where('id', $resource)->update([
                    'withdrawn_at' => now(), 'revision' => DB::raw('revision + 1'),
                ]),
                'season.published', 'season.withdrawn' => $this->withdrawSeason($resource),
            };
        });
    }

    /** @return LazyCollection<int, \stdClass> */
    public function export(): LazyCollection
    {
        $receipts = DB::table('restore_receipts');
        if ((clone $receipts)->where(fn ($query) => $query->whereNull('action')->orWhereNull('resource'))->exists()) {
            throw new \RuntimeException('Reaplique os arquivos originais de decisões para completar a recuperação antes de exportar.');
        }

        return DB::table('audit_events')->whereIn('action', self::TYPES)->select(['id', 'action', 'resource'])
            ->unionAll($receipts->select(['event_id as id', 'action', 'resource']))
            ->orderBy('id')->cursor();
    }

    public function finish(): void
    {
        // A later edit can invalidate an approval without generating a withdrawal.
        DB::table('pending_publications')->delete();

        // Invites issued by releases before consumption was audited may have been used since the snapshot.
        DB::table('editorial_invites')->whereNull('used_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);

        // Preserve the identity of restored decisions when the recovered database starts writing again.
        DB::selectOne("SELECT setval(pg_get_serial_sequence('audit_events', 'id'), GREATEST(
            (SELECT last_value FROM audit_events_id_seq),
            COALESCE((SELECT MAX(event_id) FROM restore_receipts), 1)
        ))");
    }

    private function withdrawSeason(string $id): void
    {
        DB::table('seasons')->where('id', $id)->update(['withdrawn_at' => now()]);
        DB::table('episodes')->where('season_id', $id)->whereNotNull('published_at')->whereNull('withdrawn_at')
            ->update(['withdrawn_at' => now(), 'revision' => DB::raw('revision + 1')]);
    }
}
