<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caption_tracks', function (Blueprint $table) {
            $table->foreignUuid('version_id')->primary()->constrained('media_versions')->restrictOnDelete();
            $table->text('content');
            $table->string('source_ref', 2048);
            $table->char('sha256', 64);
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('rights_ref', 2048)->nullable();
            $table->timestampTz('rights_until')->nullable();
            $table->timestampTz('revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caption_tracks');
    }
};
