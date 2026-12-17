<?php

use App\Models\User;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

uses(DatabaseTransactions::class);

function editorialUser(array $roles, bool $confirmed = true): User
{
    $user = User::query()->create([
        'name' => 'Conta de auditoria', 'email' => 'auditoria-'.bin2hex(random_bytes(8)).'@cine.invalid',
        'password' => 'senha-sintetica-de-auditoria', 'roles' => $roles,
    ]);
    if ($confirmed) {
        $user->forceFill([
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => encrypt(json_encode(['codigo-de-recuperacao-sintetico'], JSON_THROW_ON_ERROR)),
        ])->save();
    }

    return $user->refresh();
}

it('exige MFA e papel mesmo nas rotas enviadas diretamente', function () {
    $title = AuditCatalogSeeder::FILM;
    $this->seed(AuditCatalogSeeder::class);
    $this->get('/register')->assertNotFound();
    $publisher = editorialUser(['publisher'], false);
    $this->actingAs($publisher)->withSession(['identity.version' => 1])
        ->post("/admin/titles/{$title}/withdraw", ['revision' => 1])->assertRedirect('/admin/security');
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]])
        ->post("/admin/titles/{$title}/withdraw", ['revision' => 1])->assertForbidden();
    $this->withSession(['identity.version' => 0])->get('/admin')->assertRedirect('/login');
});

it('exige o segundo fator no login e consome código de recuperação uma vez', function () {
    $user = editorialUser(['editor']);
    $this->post('/login', ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->post('/two-factor-challenge', ['recovery_code' => 'codigo-de-recuperacao-sintetico'])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);
    $this->get('/admin')->assertOk();
    expect($user->fresh()->recoveryCodes())->not->toContain('codigo-de-recuperacao-sintetico');
    $this->post('/logout')->assertRedirect();
    $this->assertGuest();
});

it('bloqueia substituição sem revisão, detecta revisão desatualizada e efetiva revogação', function () {
    $this->seed(AuditCatalogSeeder::class);
    $title = AuditCatalogSeeder::FILM;
    $replacement = '10000000-0000-4000-8000-000000000008';
    DB::table('media_versions')->insert([
        'id' => $replacement, 'title_id' => $title, 'kind' => 'video', 'provider' => 'local', 'source_ref' => 'original-pendente',
    ]);
    $publisher = editorialUser(['publisher']);
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]])
        ->post("/admin/titles/{$title}/publish", ['revision' => 1, 'art' => AuditCatalogSeeder::ART, 'video' => $replacement])->assertUnprocessable();
    $this->post("/admin/titles/{$title}/withdraw", ['revision' => 2])->assertConflict();
    $rights = editorialUser(['rights']);
    $this->actingAs($rights)->withSession(['identity.version' => 1, 'identity.mfa' => [$rights->id, 1]])
        ->post("/admin/titles/{$title}/media/".AuditCatalogSeeder::VIDEO.'/revoke', ['reason' => 'Auditoria local'])->assertRedirect();
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    $this->get('/title/relogio-de-papel')->assertOk();
    expect(DB::table('audit_events')->where('action', 'rights.revoked')->where('resource', AuditCatalogSeeder::VIDEO)->exists())->toBeTrue();
});

it('entrega somente a arte armazenada e selecionada enquanto vigente', function () {
    $this->seed(AuditCatalogSeeder::class);
    $original = route('catalog.art', AuditCatalogSeeder::ART);
    $this->get($original)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');

    $title = AuditCatalogSeeder::FILM;
    $admin = editorialUser(['editor', 'reviewer', 'rights', 'publisher']);
    $file = base_path('cine-fixtures/catalog-cover.png');
    $this->actingAs($admin)->withSession(['identity.version' => 1, 'identity.mfa' => [$admin->id, 1]])->post("/admin/titles/$title/media", [
        'kind' => 'art', 'source_ref' => 'Registro do original', 'image' => new UploadedFile($file, 'capa.png', test: true),
    ])->assertRedirect();
    $version = DB::table('media_versions')->where('source_ref', 'Registro do original')->value('id');
    $url = route('catalog.art', $version);
    $this->get($url)->assertNotFound();
    $base = "/admin/titles/$title/media/$version";
    $this->post("$base/review", ['sha256' => str_repeat('0', 64)])->assertUnprocessable();
    $this->post("$base/review", ['sha256' => hash_file('sha256', $file)])->assertRedirect();
    $this->post("$base/approve", ['rights_ref' => 'Licença de teste', 'withdrawal_limit_seconds' => 30])->assertRedirect();
    $this->post("/admin/titles/$title/publish", ['revision' => 1, 'art' => $version, 'video' => AuditCatalogSeeder::VIDEO])->assertRedirect();
    $this->get($original)->assertNotFound();
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->post("$base/revoke", ['reason' => 'Retirada de arte no teste'])->assertRedirect();
    $this->get($url)->assertNotFound();
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
});

it('entrega a legenda editorial após o envio, a revisão e a aprovação dos direitos', function () {
    $this->seed(AuditCatalogSeeder::class);
    $title = AuditCatalogSeeder::FILM;
    $version = AuditCatalogSeeder::VIDEO;
    DB::table('caption_tracks')->where('version_id', $version)->delete();
    $base = "/admin/titles/$title/media/$version/captions";
    $editor = editorialUser(['editor', 'reviewer', 'rights']);
    $content = "WEBVTT\n\n00:00:00.000 --> 00:00:03.000\n[Som editorial]\n";
    $digest = hash('sha256', $content);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->post($base, [
        'captions' => UploadedFile::fake()->createWithContent('pt-BR.vtt', $content),
        'source_ref' => 'Legenda produzida para o teste',
    ])->assertRedirect();
    $this->get($base)->assertOk()->assertSee('[Som editorial]');
    $this->post("$base/review", ['sha256' => $digest])->assertRedirect();
    $this->post("$base/approve", ['sha256' => $digest, 'rights_ref' => 'Autorização de teste'])->assertRedirect();
    $ticket = $this->postJson("/playback/$version/authorize")->assertOk();
    $url = $ticket->json('tracks.0.url');
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/vtt; charset=UTF-8')->assertSee('[Som editorial]');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBeLessThanOrEqual(now()->addSeconds(30)->timestamp);
    $this->post("$base/revoke", ['reason' => 'Retirada da legenda de teste'])->assertRedirect();
    $this->get(URL::temporarySignedRoute('playback.captions', now()->addMinute(), ['version' => $version], absolute: false))->assertNotFound();
    $this->postJson("/playback/$version/authorize")->assertJsonPath('tracks', []);
});
