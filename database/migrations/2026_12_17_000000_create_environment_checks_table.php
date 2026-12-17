<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('environment_checks', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->string('value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('environment_checks');
    }
};
