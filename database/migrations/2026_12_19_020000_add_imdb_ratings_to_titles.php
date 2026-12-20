<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('titles', function (Blueprint $table): void {
            $table->string('imdb_id', 14)->nullable();
            $table->decimal('imdb_rating', 3, 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('titles', function (Blueprint $table): void {
            $table->dropColumn(['imdb_id', 'imdb_rating']);
        });
    }
};
