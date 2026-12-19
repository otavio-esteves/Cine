<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_publications', function (Blueprint $table) {
            $table->foreignUuid('title_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('video_id')->constrained('media_versions')->cascadeOnDelete();
            $table->foreignUuid('art_id')->constrained('media_versions')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('actor_version');
            $table->unsignedInteger('title_revision');
            $table->unsignedInteger('episode_revision')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_publications');
    }
};
