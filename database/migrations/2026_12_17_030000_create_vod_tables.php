<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingestions', function (Blueprint $table) {
            $table->foreignUuid('version_id')->primary()->constrained('media_versions')->restrictOnDelete();
            $table->string('state', 24);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at');
            $table->timestampTz('created_at');
            $table->index(['state', 'next_attempt_at']);
        });
        Schema::create('vod_events', function (Blueprint $table) {
            $table->string('event_id', 120)->primary();
            $table->foreignUuid('version_id')->constrained('media_versions')->restrictOnDelete();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
        });
        Schema::table('media_versions', function (Blueprint $table) {
            $table->boolean('captions_approved')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('media_versions', fn (Blueprint $table) => $table->dropColumn('captions_approved'));
        Schema::dropIfExists('vod_events');
        Schema::dropIfExists('ingestions');
    }
};
