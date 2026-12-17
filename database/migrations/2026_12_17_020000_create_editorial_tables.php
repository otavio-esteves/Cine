<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->jsonb('roles');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('session_version')->default(1);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
        });
        Schema::create('editorial_invites', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->jsonb('roles');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
        });
        Schema::create('media_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('title_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('episode_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('provider', 24);
            $table->string('external_id')->nullable();
            $table->string('source_ref', 2048);
            $table->string('sha256', 64)->nullable();
            $table->string('state', 20)->default('pending');
            $table->string('rights_state', 20)->default('pending');
            $table->string('rights_ref', 2048)->nullable();
            $table->timestampTz('rights_from')->nullable();
            $table->timestampTz('rights_until')->nullable();
            $table->unsignedSmallInteger('withdrawal_limit_seconds')->nullable();
            $table->timestampsTz();
            $table->unique(['provider', 'external_id']);
        });
        DB::statement('ALTER TABLE media_versions ADD CONSTRAINT media_versions_owner CHECK (num_nonnulls(title_id, episode_id) = 1)');
        Schema::table('titles', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
            $table->foreignUuid('active_art_id')->nullable()->constrained('media_versions')->restrictOnDelete();
            $table->foreignUuid('active_video_id')->nullable()->constrained('media_versions')->restrictOnDelete();
        });
        Schema::table('episodes', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
            $table->foreignUuid('active_video_id')->nullable()->constrained('media_versions')->restrictOnDelete();
        });
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 80);
            $table->string('resource', 80);
            $table->jsonb('details')->default('{}');
            $table->timestampTz('occurred_at');
            $table->index(['resource', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::table('episodes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_video_id');
            $table->dropColumn('revision');
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_art_id');
            $table->dropConstrainedForeignId('active_video_id');
            $table->dropColumn('revision');
        });
        Schema::dropIfExists('media_versions');
        Schema::dropIfExists('editorial_invites');
        Schema::dropIfExists('users');
    }
};
