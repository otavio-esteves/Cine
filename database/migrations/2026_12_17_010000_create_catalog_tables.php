<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('titles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('legacy_id')->nullable()->unique();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('search_name');
            $table->string('type', 12);
            $table->unsignedSmallInteger('year');
            $table->text('synopsis')->default('');
            $table->jsonb('credits')->default('[]');
            $table->string('classification', 12)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('art_url', 2048)->nullable();
            $table->string('art_alt')->default('');
            $table->boolean('art_approved')->default(false);
            $table->unsignedSmallInteger('highlight_rank')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampTz('rights_until')->nullable();
            $table->timestampsTz();
            $table->index(['published_at', 'id']);
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
        });
        Schema::create('category_title', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('title_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'title_id']);
            $table->index('title_id');
        });
        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('title_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->unique(['title_id', 'number']);
        });
        Schema::create('episodes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('name');
            $table->text('synopsis')->default('');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampTz('rights_until')->nullable();
            $table->unique(['season_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episodes');
        Schema::dropIfExists('seasons');
        Schema::dropIfExists('category_title');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('titles');
    }
};
