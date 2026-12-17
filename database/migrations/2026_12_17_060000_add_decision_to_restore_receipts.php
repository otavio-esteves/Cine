<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restore_receipts', function (Blueprint $table) {
            $table->string('action', 80)->nullable();
            $table->string('resource', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('restore_receipts', fn (Blueprint $table) => $table->dropColumn(['action', 'resource']));
    }
};
