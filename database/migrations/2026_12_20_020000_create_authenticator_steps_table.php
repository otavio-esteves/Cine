<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authenticator_steps', function (Blueprint $table) {
            $table->string('authenticator', 64)->primary();
            $table->unsignedBigInteger('time_step');
            $table->timestampTz('used_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authenticator_steps');
    }
};
