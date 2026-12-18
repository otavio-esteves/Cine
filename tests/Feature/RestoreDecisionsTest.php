<?php

use App\Editorial\Audit;
use App\Models\User;
use App\Operations\RestoreDecisions;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(DatabaseTransactions::class);

it('reaplica decisões ausentes mesmo com ID anterior a eventos presentes na cópia', function () {
    $this->seed(AuditCatalogSeeder::class);
    $earlier = DB::selectOne("SELECT nextval(pg_get_serial_sequence('audit_events', 'id')) AS id")->id;
    Audit::record(null, 'title.published', AuditCatalogSeeder::SERIES);
    $inSnapshot = DB::table('audit_events')->where('resource', AuditCatalogSeeder::SERIES)->max('id');
    expect($inSnapshot)->toBeGreaterThan($earlier);

    $restore = app(RestoreDecisions::class);
    $restore->apply(['id' => $inSnapshot, 'action' => 'title.published', 'resource' => AuditCatalogSeeder::SERIES]);
    $restore->apply(['id' => $earlier, 'action' => 'rights.revoked', 'resource' => AuditCatalogSeeder::VIDEO]);
    $restore->apply(['id' => $earlier, 'action' => 'rights.revoked', 'resource' => AuditCatalogSeeder::VIDEO]);

    $this->get('/title/relogio-de-papel')->assertOk();
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    expect(DB::table('restore_receipts')->where('event_id', $earlier)->count())->toBe(1);
    expect($restore->export()->keyBy('id')->get($earlier))->toMatchObject([
        'action' => 'media.withdrawn', 'resource' => AuditCatalogSeeder::VIDEO,
    ]);
});

it('invalida convites e credenciais de recuperação anteriores', function () {
    $user = User::query()->create([
        'name' => 'Auditoria', 'email' => 'restauracao@cine.invalid', 'password' => 'senha-sintetica-de-auditoria', 'roles' => ['identity'],
    ]);
    $user->forceFill(['two_factor_secret' => encrypt('sintetico'), 'two_factor_confirmed_at' => now()])->save();
    $invites = [];
    foreach (['consumido', 'anterior'] as $name) {
        $invites[$name] = DB::table('editorial_invites')->insertGetId([
            'email' => "$name@cine.invalid", 'roles' => '["editor"]', 'token_hash' => hash('sha256', $name),
            'invited_by' => $user->id, 'expires_at' => now()->addHour(),
        ]);
    }

    $restore = app(RestoreDecisions::class);
    $identity = ['id' => DB::selectOne("SELECT nextval(pg_get_serial_sequence('audit_events', 'id')) AS id")->id,
        'action' => 'identity.RecoveryCodeReplaced', 'resource' => (string) $user->id];
    $restore->apply($identity);
    $restore->apply($identity);
    $restore->apply(['id' => DB::selectOne("SELECT nextval(pg_get_serial_sequence('audit_events', 'id')) AS id")->id,
        'action' => 'identity.invite_consumed', 'resource' => (string) $invites['consumido']]);
    $restore->finish();

    expect($user->refresh()->active)->toBeFalse()->and($user->session_version)->toBe(2)
        ->and($user->two_factor_secret)->toBeNull();
    expect(DB::table('editorial_invites')->where('id', $invites['consumido'])->value('used_at'))->not->toBeNull();
    expect(DB::table('editorial_invites')->where('id', $invites['anterior'])->where('expires_at', '>', now())->exists())->toBeFalse();
});

it('recupera a última conta de identidade no banco de restauração e exige novo autenticador', function () {
    $user = User::query()->create([
        'name' => 'Identidade restaurada', 'email' => 'identidade@cine.invalid',
        'password' => 'senha-antiga-sintetica', 'roles' => ['identity'], 'active' => false,
    ]);
    $user->forceFill(['two_factor_secret' => encrypt('anterior'), 'two_factor_confirmed_at' => now()])->save();
    $arguments = ['email' => $user->email, '--new-email' => 'identidade-recuperada@cine.invalid'];
    $this->artisan('cine:recover-identity', $arguments)->assertFailed();
    config(['cine.restore_mode' => true]);
    $password = 'senha-nova-sintetica';
    $this->artisan('cine:recover-identity', $arguments)
        ->expectsQuestion('Nova senha administrativa (mínimo 14 caracteres e máximo 72 bytes)', $password)
        ->expectsQuestion('Confirme a nova senha', $password)->assertSuccessful();

    expect($user->refresh()->active)->toBeTrue()->and($user->session_version)->toBe(2)
        ->and($user->two_factor_secret)->toBeNull()->and(Hash::check($password, $user->password))->toBeTrue();
    $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect('/conta');
    $this->get('/admin')->assertRedirect('/admin/security');
    expect(DB::table('audit_events')->where('action', 'identity.operator_recovery')->where('resource', (string) $user->id)->exists())->toBeTrue();
});
