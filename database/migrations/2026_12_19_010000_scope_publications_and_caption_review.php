<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_publications', function (Blueprint $table) {
            $table->foreignUuid('episode_id')->nullable()->constrained()->cascadeOnDelete();
            $table->dropPrimary();
        });
        DB::statement('UPDATE pending_publications p SET episode_id = m.episode_id FROM media_versions m WHERE m.id = p.video_id');
        Schema::table('pending_publications', function (Blueprint $table) {
            $table->primary('video_id');
            $table->index('title_id');
        });
        DB::statement('CREATE UNIQUE INDEX pending_publications_target ON pending_publications (title_id, episode_id) NULLS NOT DISTINCT');
        Schema::table('caption_tracks', fn (Blueprint $table) => $table->boolean('needs_review')->default(false));
        DB::statement("CREATE INDEX media_pending_uploads ON media_versions (provider, created_at) WHERE state = 'pending' AND kind = 'video'");
    }

    public function down(): void
    {
        if (DB::table('pending_publications')->select('title_id')->groupBy('title_id')->havingRaw('count(*) > 1')->exists()
            || DB::table('caption_tracks')->where('needs_review', true)->exists()) {
            throw new RuntimeException('Resolva os agendamentos simultâneos e as legendas em revisão antes da reversão.');
        }

        DB::statement('DROP INDEX media_pending_uploads');
        Schema::table('caption_tracks', fn (Blueprint $table) => $table->dropColumn('needs_review'));
        DB::statement('DROP INDEX pending_publications_target');
        Schema::table('pending_publications', function (Blueprint $table) {
            $table->dropPrimary();
            $table->dropIndex(['title_id']);
            $table->dropConstrainedForeignId('episode_id');
        });
        Schema::table('pending_publications', fn (Blueprint $table) => $table->primary('title_id'));
    }
};
