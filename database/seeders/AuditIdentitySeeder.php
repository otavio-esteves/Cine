<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class AuditIdentitySeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local') && config('cine.audit_catalog'), 403);
        $password = config('cine.audit_password');
        abort_unless(is_string($password) && strlen($password) >= 32, 422);
        $user = User::query()->firstOrCreate(['email' => 'auditoria@cine.invalid'], [
            'name' => 'Auditoria local', 'password' => $password, 'roles' => User::ROLES,
        ]);
        $user->forceFill([
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['auditoria-local-uso-unico'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();
        DB::table('media_versions')->insertOrIgnore([
            'id' => '10000000-0000-4000-8000-000000000008', 'title_id' => AuditCatalogSeeder::FILM,
            'kind' => 'video', 'provider' => 'local', 'source_ref' => 'Original sintético para a auditoria de upload',
        ]);
    }
}
