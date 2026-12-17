<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('art_contents', function (Blueprint $table) {
            $table->foreignUuid('version_id')->primary()->constrained('media_versions')->cascadeOnDelete();
            $table->string('mime_type', 32);
            $table->text('encoded');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('art_contents');
    }
};
