<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('editorial_invites', function (Blueprint $table) {
            $table->timestampTz('revoked_at')->nullable();
        });
        DB::table('editorial_invites')->whereNull('used_at')->where('expires_at', '>', now())
            ->update(['revoked_at' => now(), 'expires_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('editorial_invites', fn (Blueprint $table) => $table->dropColumn('revoked_at'));
    }
};
