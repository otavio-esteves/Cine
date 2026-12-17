<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);

        DB::table('environment_checks')->insertOrIgnore([
            'name' => 'installation',
            'value' => 'cine-m0',
        ]);
    }
}
