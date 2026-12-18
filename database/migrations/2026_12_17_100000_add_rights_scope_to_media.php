<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['media_versions', 'caption_tracks'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('rights_use', 24)->nullable();
                $table->jsonb('rights_territories')->nullable();
            });
        }
        // Only the synthetic provider has a known worldwide scope in existing databases.
        DB::table('media_versions')->where('provider', 'audit')->where('rights_state', 'approved')->update([
            'rights_use' => DB::raw("CASE kind WHEN 'art' THEN 'catalog_art' WHEN 'video' THEN 'playback' END"),
            'rights_territories' => '["*"]',
        ]);
        DB::table('caption_tracks')->whereNotNull('rights_ref')->whereIn('version_id', DB::table('media_versions')
            ->where('provider', 'audit')->select('id'))->update(['rights_use' => 'captions', 'rights_territories' => '["*"]']);
    }

    public function down(): void
    {
        foreach (['media_versions', 'caption_tracks'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['rights_use', 'rights_territories']));
        }
    }
};
