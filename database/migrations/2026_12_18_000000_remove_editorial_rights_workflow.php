<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE media_versions ALTER COLUMN created_at TYPE timestamp(6) with time zone');

        DB::table('media_versions')->where('rights_state', 'revoked')->update(['state' => 'withdrawn']);
        DB::table('media_versions')->where('rights_until', '<=', now())->where('state', '!=', 'withdrawn')
            ->update(['state' => 'withdrawn']);
        DB::table('media_versions')->where('kind', 'art')->where('state', 'pending')
            ->whereIn('id', DB::table('art_contents')->select('version_id'))->update(['state' => 'ready']);
        DB::table('media_versions')->where('kind', 'video')->where('state', 'processed')->update(['state' => 'ready']);

        foreach (['titles', 'episodes'] as $name) {
            $withdrawn = DB::table('media_versions')->where('state', 'withdrawn')->select('id');
            DB::table($name)->whereNotNull('published_at')->whereNull('withdrawn_at')
                ->where(function ($query) use ($name, $withdrawn): void {
                    $query->where('rights_until', '<=', now())->orWhereIn('active_video_id', clone $withdrawn);
                    if ($name === 'titles') {
                        $query->orWhereIn('active_art_id', clone $withdrawn);
                    }
                })
                ->update(['withdrawn_at' => now(), 'revision' => DB::raw('revision + 1')]);
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('rights_until'));
        }

        DB::table('caption_tracks')->whereNull('revoked_at')->where('rights_until', '<=', now())->update(['revoked_at' => now()]);
        Schema::table('caption_tracks', function (Blueprint $table) {
            $table->renameColumn('revoked_at', 'withdrawn_at');
            $table->dropColumn(['reviewed_at', 'rights_ref', 'rights_until', 'rights_use', 'rights_territories']);
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->renameColumn('rights_notes', 'editorial_notes');
            $table->dropColumn('art_approved');
        });
        Schema::table('media_versions', fn (Blueprint $table) => $table->dropColumn([
            'rights_state', 'rights_ref', 'rights_from', 'rights_until', 'rights_use', 'rights_territories', 'withdrawal_limit_seconds', 'captions_approved',
        ]));

        foreach (['audit_events', 'restore_receipts'] as $name) {
            foreach (['rights.revoked' => 'media.withdrawn', 'captions.revoked' => 'captions.withdrawn'] as $old => $new) {
                $values = $name === 'audit_events' ? ['action' => $new, 'details' => '{}'] : ['action' => $new];
                DB::table($name)->where('action', $old)->update($values);
            }
            DB::table($name)->where(fn ($query) => $query->where('action', 'like', 'rights.%')
                ->orWhereIn('action', ['media.technical_review', 'captions.reviewed', 'captions.approved']))->delete();
        }

        foreach (['users', 'editorial_invites'] as $name) {
            DB::table($name)->where(fn ($query) => $query->whereJsonContains('roles', 'rights')->orWhereJsonContains('roles', 'reviewer'))
                ->update(['roles' => DB::raw("roles - 'rights' - 'reviewer'")]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restaure a cópia de recuperação anterior à remoção para recuperar os dados descartados.');
    }
};
