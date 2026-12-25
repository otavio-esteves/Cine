<?php

use App\Mail\EditorialInvite;
use App\Mail\EmailChangeNotice;
use App\Mail\SignInCode;
use App\Models\User;
use App\Operations\RestoreDecisions;
use App\Vod\Reconcile;
use App\Vod\VodGateway;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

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

it('pagina os controles de séries longas e mantém os episódios disponíveis para envio', function () {
    $this->seed(AuditCatalogSeeder::class);
    $titleId = AuditCatalogSeeder::SERIES;
    $seasonId = DB::table('seasons')->where('title_id', $titleId)->value('id');
    $extraEpisodes = array_map(static fn (int $number): array => [
        'id' => Str::uuid()->toString(), 'season_id' => $seasonId, 'number' => $number, 'name' => "Episódio {$number}",
    ], range(10, 70));
    DB::table('episodes')->insert($extraEpisodes);
    $lastEpisode = end($extraEpisodes)['id'];
    $anchor = 'id="episodio-'.$lastEpisode.'"';

    $editor = editorialUser(['editor', 'publisher']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->get(route('admin.title', $titleId))->assertOk()->assertSee('1–60 de')
        ->assertSee('value="'.$lastEpisode.'"', false)->assertDontSee($anchor, false);
    $this->get(route('admin.title', ['title' => $titleId, 'pagina-episodios' => 2]))
        ->assertOk()->assertSee($anchor, false);
    $this->get(route('admin.title', ['title' => $titleId, 'episode' => $lastEpisode]))
        ->assertOk()->assertSee($anchor, false);
});

it('restringe a consulta de armazenamento e distingue vídeos vinculados de arquivos sem vínculo', function () {
    $this->seed(AuditCatalogSeeder::class);
    $url = route('admin.storage');
    $bytes = ['original' => 4096, 'playback' => 2048, 'light' => 512, 'audio' => 1024, 'temporary' => 0, 'other' => 32];
    $orphan = (string) Str::uuid();
    $data = [
        'sampled_at' => now()->timestamp, 'volume' => ['total' => 10737418240, 'used' => 1073741824, 'free' => 9663676416],
        'allocated' => 8192, 'entries' => [
            ['id' => AuditCatalogSeeder::VIDEO, 'state' => 'processed', 'format' => 'mkv', 'files' => 5, 'bytes' => $bytes, 'original_removable' => true],
            ['id' => $orphan, 'state' => 'processed', 'format' => 'mp4', 'files' => 5, 'bytes' => $bytes],
        ],
    ];
    Http::fake(['http://vod:8099/internal/storage' => Http::sequence()->push($data)->push($data)->push($data)->pushStatus(503)]);

    $this->get($url)->assertRedirect(route('login'));
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->get($url)->assertForbidden();
    $this->get(route('admin.index'))->assertDontSee('Armazenamento');
    Http::assertNothingSent();

    $identity = editorialUser(['identity']);
    $this->actingAs($identity)->withSession(['identity.version' => 1, 'identity.mfa' => [$identity->id, 1]]);
    $this->get($url)->assertOk()->assertSee('Volume de vídeo')->assertSee('9,0 GiB livres')
        ->assertSee('Estação das Orquídeas')->assertSee('Arquivo sem vínculo')->assertSee('Faixas de áudio')
        ->assertSee(route('admin.storage.destroy-original', AuditCatalogSeeder::VIDEO))
        ->assertDontSee(route('admin.storage.destroy-original', $orphan))
        ->assertDontSee('/srv/media');
    $this->get(route('admin.storage', ['q' => 'estacao']))->assertOk()
        ->assertSee('Estação das Orquídeas')->assertDontSee('Arquivo sem vínculo');
    $this->get(route('admin.storage', ['sem_vinculo' => '1']))->assertOk()
        ->assertSee($orphan)->assertDontSee('Estação das Orquídeas');
    $this->get($url)->assertOk()->assertSee('O inventário do provedor de vídeo está indisponível.')->assertSee('Banco do Cine');
});

it('preserva a versão ativa, a publicação e as legendas ao deletar o arquivo original', function () {
    $this->seed(AuditCatalogSeeder::class);
    $version = AuditCatalogSeeder::VIDEO;
    $url = route('admin.storage.destroy-original', $version);
    $endpoint = "http://vod:8099/internal/storage/$version/original";
    Http::fake([$endpoint => Http::sequence()->pushStatus(409)->pushStatus(412)->pushStatus(204)]);

    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->delete($url, ['confirm' => 1])->assertForbidden();

    $identity = editorialUser(['identity']);
    $this->actingAs($identity)->withSession(['identity.version' => 1, 'identity.mfa' => [$identity->id, 1]]);
    $this->delete($url)->assertSessionHasErrors('confirm');
    Http::assertNothingSent();
    $this->delete($url, ['confirm' => 1])->assertSessionHasErrors('storage');
    $this->delete($url, ['confirm' => 1])->assertSessionHasErrors([
        'storage' => 'Confira uma cópia independente e íntegra antes de deletar o original.',
    ]);
    $this->assertDatabaseMissing('audit_events', ['action' => 'vod.original_deleted', 'resource' => $version]);

    $captions = DB::table('caption_tracks')->get();
    $this->delete($url, ['confirm' => 1, 'q' => 'estação'])
        ->assertRedirect(route('admin.storage', ['q' => 'estação']))
        ->assertSessionHas('status', 'Original deletado. A reprodução continua disponível.');
    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && $request->url() === $endpoint);
    $this->assertDatabaseHas('titles', ['id' => AuditCatalogSeeder::FILM, 'active_video_id' => $version]);
    $this->assertDatabaseHas('media_versions', ['id' => $version, 'state' => 'ready']);
    $this->assertDatabaseHas('audit_events', ['action' => 'vod.original_deleted', 'resource' => $version, 'actor_id' => $identity->id]);
    expect(DB::table('caption_tracks')->get()->all())->toEqual($captions->all());
});

it('deleta arquivos sem vínculo e versões fora de uso após confirmação', function () {
    $this->seed(AuditCatalogSeeder::class);
    $active = AuditCatalogSeeder::VIDEO;
    $inactive = (string) Str::uuid();
    $orphan = (string) Str::uuid();
    DB::table('media_versions')->insert([
        'id' => $inactive, 'title_id' => AuditCatalogSeeder::FILM, 'kind' => 'video',
        'provider' => 'local', 'source_ref' => 'original-anterior.mkv', 'state' => 'ready',
    ]);
    Http::fake(['http://vod:8099/internal/storage/*' => Http::response('', 204)]);
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->delete(route('admin.storage.destroy', $orphan), ['confirm' => 1])->assertForbidden();

    $identity = editorialUser(['identity']);
    $this->actingAs($identity)->withSession(['identity.version' => 1, 'identity.mfa' => [$identity->id, 1]]);
    $this->delete(route('admin.storage.destroy', $orphan))->assertSessionHasErrors('confirm');
    $this->delete(route('admin.storage.destroy', $active), ['confirm' => 1])->assertSessionHasErrors('storage');
    DB::table('pending_publications')->insert([
        'title_id' => AuditCatalogSeeder::FILM, 'video_id' => $inactive, 'art_id' => AuditCatalogSeeder::ART,
        'actor_id' => $identity->id, 'actor_version' => 1, 'title_revision' => 1,
    ]);
    $this->delete(route('admin.storage.destroy', $inactive), ['confirm' => 1])
        ->assertSessionHasErrors(['storage' => 'Há uma publicação agendada para este vídeo.']);
    DB::table('pending_publications')->where('video_id', $inactive)->delete();
    DB::table('media_versions')->where('id', $inactive)->update(['state' => 'uploading']);
    $this->delete(route('admin.storage.destroy', $inactive), ['confirm' => 1])
        ->assertSessionHasErrors(['storage' => 'O vídeo está em envio ou processamento.']);
    DB::table('media_versions')->where('id', $inactive)->update(['state' => 'ready']);
    Http::assertNothingSent();

    DB::beginTransaction();
    $this->delete(route('admin.storage.destroy', $orphan), ['confirm' => 1, 'sem_vinculo' => '1'])
        ->assertRedirect(route('admin.storage', ['sem_vinculo' => '1']))->assertSessionHas('status', 'Arquivos do vídeo deletados.');
    $this->delete(route('admin.storage.destroy', $inactive), ['confirm' => 1])->assertRedirect(route('admin.storage'));
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/'.$inactive));
    $this->assertDatabaseHas('titles', ['id' => AuditCatalogSeeder::FILM, 'active_video_id' => $active]);
    $this->assertDatabaseHas('media_versions', ['id' => $inactive, 'state' => 'withdrawn']);
    $this->assertDatabaseHas('audit_events', ['action' => 'vod.files_deleted', 'resource' => $orphan]);

    $restore = app(RestoreDecisions::class);
    $decisions = $restore->export()->where('resource', $inactive)->values()->all();
    expect(array_column($decisions, 'action'))->toBe(['vod.withdrawn_for_deletion', 'vod.files_deleted']);
    DB::rollBack();
    $this->assertDatabaseHas('media_versions', ['id' => $inactive, 'state' => 'ready']);
    foreach ([...$decisions, ...$decisions] as $decision) {
        $restore->apply((array) $decision);
    }
    $this->assertDatabaseHas('media_versions', ['id' => $inactive, 'state' => 'withdrawn']);
    $this->assertDatabaseHas('titles', ['id' => AuditCatalogSeeder::FILM, 'active_video_id' => $active]);
});

it('publica um player externo permitido e isola a incorporação da reprodução HLS', function () {
    $this->seed(AuditCatalogSeeder::class);
    config(['cine.embed_hosts' => ['player.example.invalid', 'secondary.example.invalid']]);
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $title = AuditCatalogSeeder::FILM;
    $route = route('admin.upload.update', $title);
    $metadata = ['name' => 'Estação das Orquídeas', 'slug' => 'estacao-das-orquideas', 'revision' => 1, 'publish' => 1];
    $url = 'https://player.example.invalid/watch/42';
    $this->get(route('admin.title', $title))->assertOk()->assertSee('Link do player externo');

    foreach (['https://player.example.invalid.other.invalid/watch/42', 'http://player.example.invalid/watch/42', '<iframe src="'.$url.'"></iframe>'] as $invalid) {
        $this->postJson($route, $metadata + ['embed_url' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('embed_url');
    }
    $this->postJson($route, $metadata + ['embed_url' => $url, 'video_name' => 'original.mkv'])
        ->assertUnprocessable()->assertJsonValidationErrors('embed_url');

    $this->postJson($route, $metadata + ['embed_url' => $url])->assertOk()->assertJsonPath('ticketUrl', null);
    $version = DB::table('titles')->where('id', $title)->value('active_video_id');
    $this->assertDatabaseHas('media_versions', ['id' => $version, 'provider' => 'embed', 'source_ref' => $url, 'state' => 'ready']);
    $this->assertDatabaseMissing('pending_publications', ['video_id' => $version]);
    $watch = $this->get('/watch/estacao-das-orquideas')->assertOk()->assertSee('src="'.$url.'"', false)
        ->assertSee('sandbox="allow-scripts allow-same-origin"', false)->assertDontSee('data-player', false);
    expect($watch->headers->get('Content-Security-Policy'))->toEndWith('frame-src https://player.example.invalid;');
    $this->postJson('/playback/'.$version.'/authorize')->assertNotFound();
    $this->get('/title/estacao-das-orquideas')->assertOk()->assertSee('Assistir agora');

    $series = AuditCatalogSeeder::SERIES;
    $episode = AuditCatalogSeeder::EPISODE;
    $seriesMetadata = ['name' => 'Relógio de Papel', 'slug' => 'relogio-de-papel', 'revision' => 1, 'publish' => 1, 'embed_url' => $url];
    $this->postJson(route('admin.upload.update', $series), $seriesMetadata)->assertUnprocessable()->assertJsonValidationErrors('embed_url');
    $this->postJson(route('admin.upload.update', $series), $seriesMetadata + ['episode_id' => $episode])->assertOk()->assertJsonPath('ticketUrl', null);
    $this->get('/watch/relogio-de-papel/episodes/'.$episode)->assertOk()->assertSee('src="'.$url.'"', false);

    config(['cine.vod_enabled' => false]);
    $this->get('/watch/estacao-das-orquideas')->assertOk()->assertSee('src="'.$url.'"', false);
    config(['cine.embed_hosts' => ['secondary.example.invalid']]);
    $this->get('/watch/estacao-das-orquideas')->assertNotFound();
    $this->get('/watch/relogio-de-papel/episodes/'.$episode)->assertNotFound();
});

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
    $this->get('/')->assertOk()->assertDontSee('Painel editorial');
    $this->post('/two-factor-challenge', ['recovery_code' => 'codigo-de-recuperacao-sintetico'])->assertRedirect('/conta');
    $this->assertAuthenticatedAs($user);
    $this->get('/')->assertOk()->assertSeeInOrder(['header-action header-editorial', 'header-action header-account']);
    $this->get('/conta')->assertOk()->assertSee($user->email)->assertSee('Verificação em duas etapas ativa')->assertSee('Painel editorial');
    $this->get('/admin')->assertOk();
    expect($user->fresh()->recoveryCodes())->not->toContain('codigo-de-recuperacao-sintetico');
    $this->post('/logout')->assertRedirect();
    $this->assertGuest();
});

it('descarta a confirmação pendente quando a versão da conta muda ou o prazo termina', function () {
    $user = editorialUser(['editor']);
    $credentials = ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'];
    $this->post('/login', $credentials)->assertRedirect('/two-factor-challenge');
    $this->get('/two-factor-challenge')->assertOk();
    $user->increment('session_version');
    $this->post('/two-factor-challenge', ['recovery_code' => 'codigo-de-recuperacao-sintetico'])
        ->assertRedirect('/login')->assertSessionMissing('identity.totp');
    $this->assertGuest();
    expect($user->fresh()->recoveryCodes())->toContain('codigo-de-recuperacao-sintetico');

    $this->post('/login', $credentials)->assertRedirect('/two-factor-challenge');
    $this->travel(5)->minutes();
    $this->get('/two-factor-challenge')->assertRedirect('/login')->assertSessionMissing('login.id');
    $this->assertGuest();
});

it('entra com senha por padrão e exige uma sessão verificada no painel editorial', function () {
    config(['cine.email_code_enabled' => true, 'mail.default' => 'smtp']);
    Mail::fake();
    $user = editorialUser(['editor'], false);
    $user->forceFill(['email_code_confirmed_at' => now()])->save();
    $credentials = ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'];

    $this->withSession(['identity.mfa' => [$user->id, $user->session_version]])
        ->post('/login', $credentials)->assertRedirect('/conta')->assertSessionMissing('identity.mfa');
    $this->assertAuthenticatedAs($user);
    $this->get('/conta')->assertOk()->assertSee('Configurar segundo fator')->assertDontSee('Painel editorial');
    $this->get('/admin')->assertRedirect('/admin/security');
    $this->post('/conta/sessoes', ['current_password' => $credentials['password']])
        ->assertRedirect('/conta/sessoes')->assertSessionMissing('identity.mfa');
    $this->get('/admin')->assertRedirect('/admin/security');
    $this->get('/admin/security')->assertOk()->assertSee('Ativar segundo fator')->assertDontSee('Enviar código por e-mail');
    Mail::assertNothingSent();
});

it('libera o painel e o upload após confirmar o código por e-mail de uma conta editorial', function () {
    config(['cine.email_code_enabled' => true, 'cine.email_code_login_required' => true, 'mail.default' => 'smtp']);
    Mail::fake();
    $this->seed(AuditCatalogSeeder::class);
    $title = AuditCatalogSeeder::FILM;
    $upload = "/admin/titles/$title/upload";
    $user = editorialUser(['editor'], false);
    $credentials = ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'];
    $this->post('/login', $credentials)->assertRedirect('/conta');
    $this->get('/admin')->assertRedirect('/admin/security');
    $this->post('/admin/security/email-code')->assertRedirect('/user/confirm-password');
    $this->post('/user/confirm-password', ['password' => $credentials['password']])->assertRedirect();
    $this->get('/admin/security')->assertOk()->assertSee('Enviar código por e-mail');
    $this->post('/admin/security/email-code')->assertRedirect('/admin/security');
    Mail::assertSent(SignInCode::class, fn (SignInCode $message) => $message->hasTo($user->email));
    $enrollment = Mail::sent(SignInCode::class)->last()->code;
    $this->get('/admin')->assertRedirect('/admin/security');
    $this->post('/admin/security/email-code/confirm', ['code' => $enrollment])->assertRedirect('/admin/security');
    expect($user->refresh()->usesEmailCode())->toBeTrue();
    $this->get('/admin')->assertOk();
    $this->post('/logout')->assertRedirect();

    $this->post('/login', $credentials)->assertRedirect('/login/codigo-email');
    $this->assertGuest();
    $this->get($upload)->assertRedirect('/login');
    $this->get('/login/codigo-email')->assertOk()->assertSee('Confira seu e-mail');
    Mail::assertSentCount(2);
    $login = Mail::sent(SignInCode::class)->last()->code;
    $wrong = $login === '000000' ? '111111' : '000000';
    $this->post('/two-factor-challenge', ['code' => $login]);
    $this->assertGuest();
    $this->post('/login/codigo-email', ['code' => $wrong])->assertSessionHasErrors('code');
    $this->assertGuest();
    $this->post('/login/codigo-email', ['code' => $login])->assertRedirect($upload);
    $this->assertAuthenticatedAs($user);
    $this->get('/')->assertOk()->assertSee('Painel editorial');
    $this->get('/admin')->assertOk();
    $this->get($upload)->assertRedirect(route('admin.title', $title));
    $this->get(route('admin.title', $title))->assertOk()->assertSee('Anexar vídeo');
    $this->get('/conta')->assertOk()->assertSee('Painel editorial');
    $this->post("/admin/titles/$title/withdraw", ['revision' => 1])->assertForbidden();
    $this->post('/conta/email', ['email' => 'novo@cine.invalid', 'current_password' => $credentials['password']])
        ->assertRedirect('/conta/perfil');
    expect($user->fresh()->email)->toBe($credentials['email']);
    expect($user->fresh()->usesEmailCode())->toBeTrue();
    Mail::assertSent(EmailChangeNotice::class, fn (EmailChangeNotice $message) => $message->hasTo($credentials['email']));
    Mail::assertSent(SignInCode::class, fn (SignInCode $message) => $message->emailChange && $message->hasTo('novo@cine.invalid'));
    $previous = Mail::sent(EmailChangeNotice::class)->sole()->code;
    $new = Mail::sent(SignInCode::class)->last()->code;
    $this->post('/conta/email/confirmar', ['code' => $new])->assertSessionHasErrors('previous_code');
    $this->post('/conta/email/confirmar', ['code' => $new, 'previous_code' => $previous])->assertRedirect('/conta/perfil');
    expect($user->fresh()->email)->toBe('novo@cine.invalid');
    expect($user->fresh()->usesEmailCode())->toBeTrue();
    $this->post('/conta/email/confirmar', ['code' => $new, 'previous_code' => $previous])->assertSessionHasErrors('code');
    $this->get('/admin')->assertOk();
    $this->post('/logout')->assertRedirect();
    $this->post('/login/codigo-email', ['code' => $login])->assertRedirect('/login');
    $this->assertGuest();
    $this->travel(1)->minutes();
    $this->post('/login', ['email' => 'novo@cine.invalid', 'password' => $credentials['password']])->assertRedirect('/login/codigo-email');
    $this->assertGuest();
    $this->post('/login/codigo-email', ['code' => Mail::sent(SignInCode::class)->last()->code])->assertRedirect('/admin');
    $this->get(route('admin.title', $title))->assertOk();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('mantém o painel fechado para conta sem papel editorial mesmo após confirmar o código por e-mail', function () {
    config(['cine.email_code_enabled' => true, 'cine.email_code_login_required' => true, 'mail.default' => 'smtp']);
    Mail::fake();
    $user = editorialUser([], false);
    $user->forceFill(['email_code_confirmed_at' => now()])->save();

    $this->post('/login', ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'])->assertRedirect('/login/codigo-email');
    $this->post('/login/codigo-email', ['code' => Mail::sent(SignInCode::class)->sole()->code])->assertRedirect('/conta');
    $this->get('/conta')->assertOk()->assertDontSee('Painel editorial');
    $this->get('/')->assertOk()->assertDontSee('Painel editorial');
    $this->get('/admin')->assertForbidden();
});

it('expira o código de e-mail e vincula a confirmação à sessão e à versão da conta', function () {
    config(['cine.email_code_enabled' => true, 'cine.email_code_login_required' => true, 'mail.default' => 'smtp']);
    Mail::fake();
    $user = editorialUser(['editor'], false);
    $user->forceFill(['email_code_confirmed_at' => now()])->save();
    $credentials = ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'];
    $this->post('/login', $credentials)->assertRedirect('/login/codigo-email');
    $expired = Mail::sent(SignInCode::class)->last()->code;
    $this->travel(6)->minutes();
    $this->post('/login/codigo-email', ['code' => $expired])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post('/login', $credentials)->assertRedirect('/login/codigo-email');
    $code = Mail::sent(SignInCode::class)->last()->code;
    $user->increment('session_version');
    $this->post('/login/codigo-email', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
    $this->flushSession();
    $this->post('/login/codigo-email', ['code' => $code])->assertRedirect('/login');
    $this->assertGuest();
});

it('mostra a área da conta com acesso à configuração do segundo fator', function () {
    $this->get('/conta')->assertRedirect('/login');
    $user = editorialUser(['editor'], false);
    $this->post('/login', ['email' => $user->email, 'password' => 'senha-sintetica-de-auditoria'])->assertRedirect('/conta');
    $this->get('/conta')->assertOk()->assertSee($user->name)->assertSee('Configurar segundo fator')->assertDontSee('Painel editorial');
    $this->get('/admin/security')->assertRedirect('/user/confirm-password');
    $this->post('/user/confirm-password', ['password' => 'senha-sintetica-de-auditoria'])->assertRedirect('/admin/security');
    $this->get('/admin/security')->assertOk()->assertSee('Ativar segundo fator');
    $this->withSession(['identity.version' => 0])->get('/conta')->assertRedirect('/login');
    $this->assertGuest();
});

it('salva um avatar do catálogo somente para a conta autenticada e oferece a inicial como opção', function () {
    $this->post('/conta/avatar', ['avatar' => 'capivara'])->assertRedirect('/login');
    $user = editorialUser(['editor'], false);
    $other = editorialUser(['editor'], false);
    $this->actingAs($user)->withSession(['identity.version' => 1]);

    $this->get('/conta/perfil')->assertOk()->assertSee('Salvar avatar')->assertSee('Capivara')->assertSee('Inicial do nome');
    $this->post('/conta/avatar', ['avatar' => 'capivara', 'user_id' => $other->id])->assertRedirect('/conta/perfil');
    expect($user->fresh()->avatar)->toBe('capivara');
    expect($other->fresh()->avatar)->toBeNull();
    $this->get('/conta/perfil')->assertOk()->assertSee('Avatar atualizado.')->assertSee('profile-avatar-capivara');

    $this->post('/conta/avatar', ['avatar' => 'https://example.invalid/avatar.jpg'])->assertSessionHasErrors('avatar');
    expect($user->fresh()->avatar)->toBe('capivara');

    $this->post('/conta/avatar', ['avatar' => 'astronauta'])->assertRedirect('/conta/perfil');
    expect($user->fresh()->avatar)->toBe('astronauta');
    $this->get('/conta')->assertOk()->assertSee('profile-avatar-astronauta');

    $this->post('/conta/avatar', ['avatar' => 'initials'])->assertRedirect('/conta/perfil');
    expect($user->fresh()->avatar)->toBeNull();
    $this->get('/conta')->assertOk()->assertDontSee('profile-avatar-astronauta');
});

it('altera o perfil, confirma a senha e invalida as outras sessões mantendo o segundo fator atual', function () {
    config(['mail.default' => 'smtp']);
    Mail::fake();
    $user = editorialUser(['editor']);
    $other = editorialUser(['editor']);
    $this->actingAs($user)->withSession(['identity.version' => 1, 'identity.mfa' => [$user->id, 1]]);
    $this->post('/conta/nome', ['name' => 'Nome atualizado'])->assertRedirect('/conta/perfil');
    $this->get('/conta/perfil')->assertOk()->assertSee('Nome atualizado')->assertSee('Nome salvo.');

    $this->post('/conta/email', ['email' => 'novo@cine.invalid', 'current_password' => 'incorreta'])->assertSessionHasErrors('current_password');
    $this->post('/conta/email', ['email' => $other->email, 'current_password' => 'senha-sintetica-de-auditoria'])->assertSessionHasErrors('email');
    expect($user->fresh()->email)->toBe($user->email);
    $change = ['email' => 'Novo@cine.invalid', 'current_password' => 'senha-sintetica-de-auditoria'];
    $this->post('/conta/email', $change)->assertSessionHasErrors('authenticator_code');
    $this->post('/conta/email', $change + ['authenticator_code' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')])
        ->assertRedirect('/conta/perfil')->assertSessionHas('identity.mfa', [$user->id, 1]);
    expect($user->fresh()->email)->toBe($user->email);
    Mail::assertSent(EmailChangeNotice::class, fn (EmailChangeNotice $message) => $message->code === null && $message->hasTo($user->email));
    $this->get('/conta/perfil')->assertOk()->assertSee('Confirmar novo e-mail');
    $this->post('/conta/email/confirmar', ['code' => Mail::sent(SignInCode::class)->sole()->code])
        ->assertRedirect('/conta/perfil')->assertSessionHas('identity.mfa', [$user->id, 2]);
    expect($user->fresh()->email)->toBe('novo@cine.invalid');
    $this->get('/conta/perfil')->assertOk()->assertSee('E-mail alterado. As outras sessões foram encerradas.');
    $this->travel(1)->minutes();

    $password = 'uma-nova-senha-de-teste';
    $this->post('/conta/senha', ['current_password' => 'senha-sintetica-de-auditoria', 'password' => $password, 'password_confirmation' => $password])
        ->assertRedirect('/admin/security')->assertSessionHas('identity.version', 3);
    expect(Hash::check($password, $user->fresh()->password))->toBeTrue();
    $this->get('/admin/security')->assertOk()->assertSee('Senha alterada. As outras sessões foram encerradas.');
    $this->get('/conta')->assertOk()->assertSee(route('account.sessions'));
    $this->post('/conta/sessoes', ['current_password' => 'incorreta'])
        ->assertRedirect('/conta/sessoes')->assertSessionHasErrors('current_password');
    $this->get('/conta/sessoes')->assertOk()->assertSee('aria-describedby="account-session-password-error"', false)
        ->assertSee('A senha atual está incorreta.');
    $this->post('/conta/sessoes', ['current_password' => $password])->assertRedirect('/conta/sessoes')->assertSessionHas('identity.version', 4);
    $this->get('/conta/sessoes')->assertOk()->assertSee('As outras sessões foram encerradas.');
    $this->get('/admin')->assertOk();
    $this->withSession(['identity.version' => 3, 'identity.mfa' => [$user->id, 3]])->get('/conta')->assertRedirect('/login');
    expect(DB::table('audit_events')->where('actor_id', $user->id)->whereIn('action', ['identity.email_updated', 'identity.password_updated', 'identity.sessions_revoked'])->count())->toBe(3);
});

it('confirma a alteração de acesso na mesma conta e página', function () {
    $manager = editorialUser(['identity']);
    $accounts = [];
    for ($index = 1; $index <= 23; $index++) {
        $accounts[] = ['name' => "Conta $index", 'email' => "a$index@cine.invalid", 'password' => $manager->password, 'roles' => '[]'];
    }
    DB::table('users')->insert($accounts);
    $target = User::query()->create(['name' => 'Última conta', 'email' => 'z@cine.invalid', 'password' => $manager->password, 'roles' => []]);
    $this->actingAs($manager)->withSession([
        'identity.version' => 1, 'identity.mfa' => [$manager->id, 1], 'auth.password_confirmed_at' => now()->timestamp,
    ]);
    $this->post(route('identity.accounts.update', $manager->id), ['active' => 1, 'roles' => ['editor']])->assertUnprocessable();
    expect($manager->fresh()->roles)->toBe(['identity']);

    $page = route('identity.accounts', ['page' => 2]);
    $form = route('identity.accounts.update', ['id' => $target->id, 'page' => 2]);
    $this->from($page)->post($form, ['active' => 0, 'roles' => ['inválido']])
        ->assertRedirect($page)->assertSessionHasErrors('roles.0', null, 'editorialAccount'.$target->id);
    $this->post($form, ['active' => 0, 'roles' => ['editor']])->assertRedirect($page.'#conta-'.$target->id);
    $this->get($page)->assertOk()->assertSeeInOrder(['Última conta', 'Suspensa', 'Acesso atualizado.']);
    expect($target->fresh()->roles)->toBe(['editor']);
});

it('envia o convite somente ao destinatário e recusa convites consumidos, revogados ou vencidos', function () {
    config(['mail.default' => 'smtp']);
    Mail::fake();
    $manager = editorialUser(['identity']);
    $this->actingAs($manager)->withSession([
        'identity.version' => 1, 'identity.mfa' => [$manager->id, 1], 'auth.password_confirmed_at' => now()->timestamp,
    ]);

    $links = [];
    foreach (['novo', 'revogado', 'vencido'] as $name) {
        $email = "$name@cine.invalid";
        $this->post('/admin/accounts', ['email' => $email, 'roles' => ['identity']])
            ->assertRedirect('/admin/accounts')->assertSessionMissing('invite');
        $message = Mail::sent(EditorialInvite::class, fn (EditorialInvite $mail) => $mail->hasTo($email))->sole();
        $links[$name] = $message->url;
        $this->get('/admin/accounts')->assertOk()->assertDontSee($message->url);
    }
    $id = DB::table('editorial_invites')->where('email', 'revogado@cine.invalid')->value('id');
    $this->delete(route('identity.invites.revoke', $id))->assertRedirect('/admin/accounts');
    DB::table('editorial_invites')->where('email', 'vencido@cine.invalid')->update(['expires_at' => now()]);
    $this->post('/logout')->assertRedirect();

    $password = 'senha-sintetica-de-auditoria';
    $data = ['name' => 'Nova conta', 'password' => $password, 'password_confirmation' => $password];
    $this->get($links['novo'])->assertOk();
    $this->post($links['novo'], $data)->assertRedirect('/login');
    foreach ($links as $url) {
        $this->post($url, $data)->assertNotFound();
    }
    expect(User::query()->where('email', 'novo@cine.invalid')->sole()->roles)->toBe(['identity']);
    $this->assertDatabaseMissing('users', ['email' => 'revogado@cine.invalid']);
    $this->assertDatabaseMissing('users', ['email' => 'vencido@cine.invalid']);
});

it('exige autenticador para a gestão de contas e restringe a leitura editorial aos seus papéis', function () {
    $manager = editorialUser(['identity'], false);
    $manager->forceFill(['email_code_confirmed_at' => now()])->save();
    $this->actingAs($manager)->withSession([
        'identity.version' => 1, 'identity.mfa' => [$manager->id, 1], 'auth.password_confirmed_at' => now()->timestamp,
    ]);
    $this->get('/admin')->assertRedirect('/admin/security');
    $this->get('/admin/accounts')->assertForbidden();
    $this->get('/admin/titles/'.AuditCatalogSeeder::FILM)->assertForbidden();
});

it('preserva o endereço atual se o SMTP estiver indisponível ou a confirmação expirar', function () {
    Mail::fake();
    $user = editorialUser([], false);
    $this->actingAs($user)->withSession(['identity.version' => 1]);
    $change = ['email' => 'pendente@cine.invalid', 'current_password' => 'senha-sintetica-de-auditoria'];

    config(['mail.default' => 'log']);
    $this->post('/conta/email', $change)->assertSessionHasErrors('email');
    Mail::assertNothingSent();
    expect($user->fresh()->email)->toBe($user->email);

    config(['mail.default' => 'smtp']);
    $this->post('/conta/email', $change)->assertRedirect('/conta/perfil');
    $this->travel(5)->minutes();
    $this->post('/conta/email/confirmar', [
        'code' => Mail::sent(SignInCode::class)->sole()->code,
        'previous_code' => Mail::sent(EmailChangeNotice::class)->sole()->code,
    ])->assertSessionHasErrors('code');
    expect($user->fresh()->email)->toBe($user->email);
    expect($user->fresh()->session_version)->toBe(1);
});

it('mantém os dados do rascunho no formulário ao rejeitar créditos, categorias ou slug', function () {
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $draft = ['name' => 'Teste de rascunho', 'slug' => 'teste-de-rascunho', 'type' => 'film', 'year' => 2026];

    $this->post('/admin/titles', $draft + ['credits_text' => "Ana Silva | Direção\n | Roteiro"])
        ->assertRedirect(route('admin.new-title'))
        ->assertSessionHasErrors(['credits_text' => 'Informe um nome na linha 2 dos créditos.'])
        ->assertSessionHasInput('name', $draft['name'])
        ->assertSessionHasInput('credits_text', "Ana Silva | Direção\n | Roteiro");
    $this->get(route('admin.new-title'))->assertOk()->assertSee('Informe um nome na linha 2 dos créditos.');
    $this->post('/admin/titles', $draft + ['credits_text' => 'Ana Silva | Direção | https://origem-nao-autorizada.cine.invalid'])
        ->assertRedirect(route('admin.new-title'))->assertSessionHasErrors('credits_text');
    $this->post('/admin/titles', $draft + ['categories' => 'Um, Dois, Três, Quatro, Cinco, Seis, Sete, Oito, Nove'])
        ->assertRedirect(route('admin.new-title'))->assertSessionHasErrors('categories');
    $this->post('/admin/titles', $draft + ['categories' => [PHP_INT_MAX]])
        ->assertRedirect(route('admin.new-title'))->assertSessionHasErrors('categories.0');
    $this->post('/admin/titles', array_replace($draft, ['slug' => 'Slug inválido']))
        ->assertRedirect(route('admin.new-title'))->assertSessionHasErrors('slug');
    $this->assertDatabaseMissing('titles', ['slug' => $draft['slug']]);

    $credits = "Telecine\nAna Silva | Direção\n\nDistribuidora | | /licencas";
    $drama = DB::table('categories')->where('slug', 'drama')->value('id');
    $this->post('/admin/titles', $draft + ['credits_text' => $credits, 'categories' => [$drama]])
        ->assertRedirect();
    $saved = DB::table('titles')->where('slug', $draft['slug'])->first();
    expect($saved->published_at)->toBeNull()
        ->and(json_decode($saved->credits, true, flags: JSON_THROW_ON_ERROR))->toEqual([
            ['name' => 'Telecine', 'role' => null, 'url' => null],
            ['name' => 'Ana Silva', 'role' => 'Direção', 'url' => null],
            ['name' => 'Distribuidora', 'role' => null, 'url' => '/licencas'],
        ]);
    $this->assertDatabaseHas('category_title', ['title_id' => $saved->id, 'category_id' => $drama]);
    $this->get(route('admin.title', $saved->id))->assertOk()->assertSee("Telecine\nAna Silva | Direção\nDistribuidora |  | /licencas")
        ->assertSee('data-category-picker', false)->assertSee('name="categories[]" value="'.$drama.'" checked', false);
    $this->post('/admin/titles', $draft)->assertRedirect(route('admin.new-title'))
        ->assertSessionHasErrors(['slug' => 'Esse slug já está em uso. Escolha outro para a obra.']);
    $this->post("/admin/titles/{$saved->id}", $draft + ['revision' => 1, 'credits_text' => '| Roteiro'])
        ->assertRedirect(route('admin.title', $saved->id).'#metadados')->assertSessionHasErrors('credits_text');
    $this->post('/admin/titles', array_replace($draft, ['slug' => 'rascunho-sem-creditos']) + ['credits_text' => ''])
        ->assertRedirect();
    expect(json_decode(DB::table('titles')->where('slug', 'rascunho-sem-creditos')->value('credits'), true, flags: JSON_THROW_ON_ERROR))->toBe([]);
});

it('registra upload de filme e de episódio com as permissões editoriais e a entrega existentes', function () {
    $this->seed(AuditCatalogSeeder::class);
    $film = AuditCatalogSeeder::FILM;
    $series = AuditCatalogSeeder::SERIES;
    $episode = AuditCatalogSeeder::EPISODE;
    $publisher = editorialUser(['publisher']);
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]]);
    $this->get("/admin/titles/$film/upload")->assertForbidden();
    $this->post("/admin/titles/$film/upload", ['kind' => 'video', 'source_ref' => 'Original'])->assertForbidden();

    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->get("/admin/titles/$film/upload")->assertRedirect(route('admin.title', $film));
    $this->get(route('admin.title', $film))->assertOk()->assertSee('Anexar vídeo');
    $this->get(route('admin.title', $series))->assertOk()->assertSee('O Primeiro Ponteiro');
    $this->post("/admin/titles/$series/upload", ['kind' => 'video', 'source_ref' => 'Vídeo sem episódio'])->assertUnprocessable();
    $this->post("/admin/titles/$film/upload", ['kind' => 'video', 'source_ref' => 'Episódio de outra obra', 'episode_id' => $episode])->assertNotFound();

    foreach ([[$film, null, 'Original do filme'], [$series, $episode, 'Original do episódio']] as [$title, $episodeId, $reference]) {
        $result = $this->post("/admin/titles/$title/upload", ['kind' => 'video', 'source_ref' => $reference, 'episode_id' => $episodeId]);
        $version = DB::table('media_versions')->where('source_ref', $reference)->first();
        expect($version->episode_id)->toBe($episodeId);
        expect($version->title_id)->toBe($episodeId === null ? $title : null);
        $result->assertRedirect(route('admin.title', ['title' => $title, 'envio' => $version->id]));
        $this->get(route('admin.title', ['title' => $title, 'envio' => $version->id]))->assertOk()->assertSee($reference)->assertSee('Aguardando envio');
        $this->postJson("/admin/titles/$title/media/{$version->id}/upload")->assertOk()->assertJsonPath('maxBytes', 8 * 1024 * 1024)
            ->assertJsonMissingPath('chunkBytes');
        expect(DB::table('ingestions')->where('version_id', $version->id)->exists())->toBeTrue();
    }

    config(['cine.vod_upload_max_bytes' => 20 * 1024 ** 3]);
    DB::table('ingestions')->where('version_id', $version->id)->update(['attempts' => 12]);
    $this->get(route('admin.title', ['title' => $series, 'episode' => $episode]))->assertOk()->assertSee('20,0 GiB');
    $this->postJson("/admin/titles/$series/media/{$version->id}/upload")->assertOk()
        ->assertJsonPath('maxBytes', 20 * 1024 ** 3)->assertJsonPath('chunkBytes', 8 * 1024 * 1024);
    $this->assertDatabaseHas('ingestions', ['version_id' => $version->id, 'attempts' => 0]);
});

it('salva os dados, a capa e a versão de vídeo no formulário de upload', function () {
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $notes = 'Autorização da distribuidora <em>pendente</em>.';
    $synopsis = 'Uma aventura em busca de um filme perdido.';
    $cover = file_get_contents(base_path('cine-fixtures/catalog-cover.png'));
    $categories = DB::table('categories')->whereIn('slug', ['aventura', 'ficcao'])->pluck('id')->all();
    $form = [
        'name' => 'Obra enviada', 'slug' => 'obra-enviada', 'categories' => $categories, 'synopsis' => $synopsis,
        'image' => UploadedFile::fake()->createWithContent('capa.png', $cover), 'video_name' => 'original.mp4', 'editorial_notes' => $notes,
    ];

    $this->get('/admin')->assertOk()->assertSee('Nova obra')->assertDontSee('Anexar vídeo');
    $this->get(route('admin.new-title'))->assertOk()->assertSee('Nova obra')->assertSee('Anexar capa')->assertSee('Anexar vídeo')
        ->assertSee('Sinopse')->assertSee('Observações')->assertSee('MP4 ou MKV')->assertDontSee('Duração em segundos');
    $this->post('/admin/upload', array_replace($form, ['image' => UploadedFile::fake()->createWithContent('grande.png', $cover)->size(769)]), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->post('/admin/upload', array_replace($form, ['video_name' => 'original.avi']), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('video_name');
    $this->assertDatabaseMissing('titles', ['slug' => 'obra-enviada']);
    $response = $this->post('/admin/upload', $form, ['Accept' => 'application/json'])->assertOk();
    $title = DB::table('titles')->where('slug', 'obra-enviada')->first();
    $media = DB::table('media_versions')->where('title_id', $title->id)->get()->keyBy('kind');
    expect($title->editorial_notes)->toBe($notes)->and($title->year)->toBeNull()->and($title->published_at)->toBeNull();
    expect($title->synopsis)->toBe($synopsis);
    $this->assertDatabaseHas('art_contents', ['version_id' => $media['art']->id, 'mime_type' => 'image/png']);
    $this->assertDatabaseHas('media_versions', ['id' => $media['video']->id, 'source_ref' => 'original.mp4', 'state' => 'pending']);
    $this->assertDatabaseCount('category_title', 2);
    $response->assertJsonPath('destination', route('admin.title', ['title' => $title->id, 'envio' => $media['video']->id]));
    $response->assertJsonPath('ticketUrl', route('admin.video.ticket', ['title' => $title->id, 'version' => $media['video']->id]));
    $this->postJson($response->json('ticketUrl'))->assertOk();
    $this->get($response->json('destination'))->assertOk()->assertSee($synopsis)->assertSee($notes)->assertSee('Verificando envio')->assertDontSee($notes, false)
        ->assertDontSee('Versões de mídia')->assertDontSee('Registrar versão manualmente');
    $this->get('/admin/titles/'.$title->id.'/review')->assertNotFound();
});

it('cria uma série como rascunho e só aceita vídeo quando há um episódio', function () {
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $metadata = ['name' => 'Nova série', 'slug' => 'nova-serie', 'type' => 'series', 'publish' => '0'];
    $this->postJson(route('admin.upload.create'), $metadata + ['video_name' => 'teste.mp4'])
        ->assertUnprocessable()->assertJsonValidationErrors('video_name');
    $this->postJson(route('admin.upload.create'), $metadata)->assertOk()->assertJsonPath('message', 'Ficha salva.');
    $title = DB::table('titles')->where('slug', 'nova-serie')->first();
    expect($title->type)->toBe('series')->and($title->published_at)->toBeNull();
    $this->assertDatabaseMissing('pending_publications', ['title_id' => $title->id]);
    $this->get(route('admin.title', $title->id))->assertOk()->assertSeeInOrder(['Nova série', 'Rascunho', 'Temporadas e episódios']);
});

it('edita e apaga a sinopse pela ficha e a preserva em formulários sem o campo', function () {
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $form = ['name' => 'Obra com sinopse', 'slug' => 'obra-com-sinopse'];
    $this->postJson(route('admin.upload.create'), $form)->assertOk();
    $title = DB::table('titles')->where('slug', $form['slug'])->first();
    $upload = route('admin.upload.update', $title->id);
    $synopsis = "A viagem começa à meia-noite.\nO destino ainda é um mistério.";

    $this->postJson($upload, $form + ['revision' => 1, 'synopsis' => str_repeat('x', 4001)])
        ->assertUnprocessable()->assertJsonValidationErrors('synopsis');
    $this->postJson($upload, $form + ['revision' => 1, 'synopsis' => $synopsis])->assertOk();
    $this->get(route('admin.title', $title->id))->assertOk()->assertSee($synopsis);

    $this->post('/admin/titles/'.$title->id, $form + ['revision' => 2, 'type' => 'film', 'year' => 2026])
        ->assertRedirect(route('admin.title', $title->id).'#metadados');
    $this->postJson($upload, $form + ['revision' => 3])->assertOk();
    $this->assertDatabaseHas('titles', ['id' => $title->id, 'synopsis' => $synopsis]);

    $this->postJson($upload, $form + ['revision' => 4, 'synopsis' => ''])->assertOk();
    $this->assertDatabaseHas('titles', ['id' => $title->id, 'synopsis' => '']);
});

it('agenda a publicação no mesmo envio e consulta o progresso até o vídeo ficar pronto', function () {
    $this->seed(AuditCatalogSeeder::class);
    $title = AuditCatalogSeeder::FILM;
    $editor = editorialUser(['editor']);
    $publisher = editorialUser(['editor', 'publisher']);
    $route = route('admin.upload.update', $title);
    $form = ['name' => 'Estação das Orquídeas', 'slug' => 'estacao-das-orquideas', 'revision' => 1,
        'video_name' => 'novo-original.mkv', 'publish' => true];
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]])
        ->postJson($route, $form)->assertForbidden();
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]]);

    $save = $this->postJson($route, $form)->assertOk()
        ->assertJsonPath('message', 'Publicação agendada para quando o vídeo estiver pronto.');
    $version = DB::table('media_versions')->where('source_ref', $form['video_name'])->value('id');
    $this->postJson($save->json('ticketUrl'))->assertOk();
    $this->get($save->json('destination'))->assertOk()->assertSee('Salvar e publicar')->assertSee('data-media-meter', false);
    $progress = route('admin.video.progress', ['title' => $title, 'version' => $version]);
    Http::fake(['vod:8099/*' => Http::sequence()
        ->push(['state' => 'waiting'])
        ->push(['state' => 'processing', 'progress' => 37])
        ->push(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    $this->getJson($progress)->assertOk()->assertJsonPath('state', 'pending')->assertJsonPath('progress', null);
    $this->getJson($progress)->assertOk()->assertJsonPath('state', 'processing')->assertJsonPath('progress', 37);
    $this->assertDatabaseHas('titles', ['id' => $title, 'active_video_id' => AuditCatalogSeeder::VIDEO]);
    app(Reconcile::class)->run(app(VodGateway::class));
    $this->assertDatabaseHas('titles', ['id' => $title, 'active_video_id' => $version]);
    $this->assertDatabaseMissing('pending_publications', ['title_id' => $title]);
    $this->getJson($progress)->assertOk()->assertJsonPath('progress', 100)->assertJsonPath('state', 'ready');
    $this->get($save->json('destination'))->assertOk()->assertSee('data-editorial-toast', false)->assertSee('Obra publicada.');
    $this->get($save->json('destination'))->assertOk()->assertDontSee('data-editorial-toast', false);
});

it('usa a duração da versão publicada no curta e na programação da TV', function () {
    $publisher = editorialUser(['editor', 'publisher']);
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]]);
    $cover = file_get_contents(base_path('cine-fixtures/catalog-cover.png'));
    $save = $this->post('/admin/upload', [
        'name' => 'Curta sintético novo', 'slug' => 'curta-sintetico-novo', 'publish' => true,
        'video_name' => 'curta.mp4', 'image' => UploadedFile::fake()->createWithContent('capa.png', $cover),
    ], ['Accept' => 'application/json'])->assertOk();
    $this->postJson($save->json('ticketUrl'))->assertOk();
    Http::fake(['vod:8099/*' => Http::response([
        'state' => 'processed', 'sha256' => str_repeat('a', 64), 'duration_seconds' => 90,
    ])]);
    app(Reconcile::class)->run(app(VodGateway::class));
    $title = DB::table('titles')->where('slug', 'curta-sintetico-novo')->first();
    $this->assertDatabaseHas('media_versions', ['id' => $title->active_video_id, 'duration_seconds' => 90]);
    $this->get('/title/curta-sintetico-novo')->assertOk()->assertSee('1 min');
    $this->get('/curtas')->assertOk()->assertSee('Curta sintético novo');
    $this->getJson('/tv')->assertOk()->assertJsonPath('name', 'Curta sintético novo');

    $replacement = (string) Str::uuid();
    DB::table('media_versions')->insert([
        'id' => $replacement, 'title_id' => $title->id, 'kind' => 'video', 'provider' => 'local',
        'state' => 'ready', 'source_ref' => 'longa.mp4', 'duration_seconds' => 2700,
    ]);
    $this->post("/admin/titles/{$title->id}/publish", ['revision' => $title->revision, 'video' => $replacement])->assertRedirect();
    $this->get('/curtas')->assertOk()->assertDontSee('Curta sintético novo');
    $this->get('/title/curta-sintetico-novo')->assertOk()->assertSee('45 min');
});

it('mantém a edição e o envio de novas versões de obras e episódios pelo mesmo formulário', function () {
    $this->seed(AuditCatalogSeeder::class);
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $title = DB::table('titles')->where('id', AuditCatalogSeeder::SERIES)->first();
    $synopsis = 'Uma nova descrição pública para a série.';
    $fantasia = DB::table('categories')->where('slug', 'fantasia')->value('id');
    $form = [
        'name' => 'Tentativa de alterar o título publicado', 'slug' => 'outro-slug', 'revision' => $title->revision,
        'video_name' => 'episodio.MKV', 'editorial_notes' => 'Contrato de exibição.', 'categories' => [$fantasia],
        'synopsis' => $synopsis,
    ];

    $this->get(route('admin.title', $title->id))->assertOk()->assertSee('name="synopsis" maxlength="4000" rows="4">', false);
    $this->postJson(route('admin.upload.update', $title->id), $form)->assertUnprocessable()->assertJsonValidationErrors('video_name');
    $this->postJson(route('admin.upload.update', $title->id), $form + ['episode_id' => AuditCatalogSeeder::EPISODE])->assertOk();
    $this->assertDatabaseHas('titles', ['id' => $title->id, 'name' => $title->name, 'slug' => $title->slug, 'synopsis' => $synopsis, 'editorial_notes' => 'Contrato de exibição.']);
    $this->assertDatabaseMissing('category_title', ['title_id' => $title->id, 'category_id' => $fantasia]);
    $this->assertDatabaseHas('media_versions', ['episode_id' => AuditCatalogSeeder::EPISODE, 'source_ref' => 'episodio.MKV']);
    $this->postJson(route('admin.upload.update', $title->id), $form + ['episode_id' => AuditCatalogSeeder::EPISODE])->assertConflict();
    $this->get('/title/'.$title->slug)->assertOk()->assertSee($synopsis)->assertDontSee('Contrato de exibição.');
});

it('oferece na página pública um atalho de edição para a sessão editorial verificada', function () {
    $this->seed(AuditCatalogSeeder::class);
    $publicUrl = route('catalog.title', 'estacao-das-orquideas');
    $editorialUrl = route('admin.title', AuditCatalogSeeder::FILM);
    $this->get($publicUrl)->assertOk()->assertDontSee('Editar obra');

    $publisher = editorialUser(['publisher']);
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]]);
    $this->get($publicUrl)->assertOk()->assertDontSee('Editar obra');

    $editor = editorialUser(User::ROLES);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => null]);
    $this->get($publicUrl)->assertOk()->assertDontSee('Editar obra');
    $this->withSession(['identity.version' => 0, 'identity.mfa' => [$editor->id, 1]])
        ->get($publicUrl)->assertOk()->assertDontSee('Editar obra');

    $this->withSession(['identity.version' => 1])->get($publicUrl)->assertOk()
        ->assertSee('Editar obra')->assertSee('href="'.$editorialUrl.'#ficha"', false);
    $this->get($editorialUrl)->assertOk()->assertSee('Sinopse');
});

it('publica uma ficha simples quando os dois arquivos estão prontos', function () {
    $this->seed(AuditCatalogSeeder::class);
    $publisher = editorialUser(['publisher']);
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]]);

    $film = AuditCatalogSeeder::FILM;
    $video = AuditCatalogSeeder::VIDEO;
    DB::table('titles')->where('id', $film)->update(['published_at' => null, 'year' => null, 'duration_seconds' => null, 'art_alt' => '']);
    DB::table('media_versions')->where('id', $video)->update(['state' => 'uploading']);
    $this->get(route('admin.title', $film))->assertOk()
        ->assertSee('Envie um vídeo e aguarde o processamento.')->assertSee('disabled>Publicar', false);
    $this->post("/admin/titles/$film/publish", ['revision' => 1])->assertUnprocessable();
    DB::table('media_versions')->where('id', $video)->update(['state' => 'ready']);
    $this->get(route('admin.title', $film))->assertOk()->assertSee('>Publicar</button>', false)->assertDontSee('Arquivos e direitos');
    $this->post("/admin/titles/$film/publish", ['revision' => 1])
        ->assertRedirect(route('admin.title', $film).'#publicacao')->assertSessionHas('status', 'Obra publicada.');
    $this->get(route('admin.title', $film))->assertSee('data-editorial-toast', false)->assertSee('Obra publicada.')
        ->assertDontSee('data-account-feedback', false);
    $this->get('/title/estacao-das-orquideas')->assertOk();

    $series = AuditCatalogSeeder::SERIES;
    $episode = AuditCatalogSeeder::EPISODE;
    $this->post("/admin/titles/$series/episodes/$episode", ['revision' => 1, 'video' => AuditCatalogSeeder::EPISODE_VIDEO])
        ->assertRedirect(route('admin.title', $series).'#episodio-'.$episode);
    $this->post("/admin/titles/$series/publish", ['revision' => 1])->assertRedirect(route('admin.title', $series).'#publicacao');
});

it('publica o vídeo pronto mais recente do episódio sem pedir para escolher uma versão', function () {
    $this->seed(AuditCatalogSeeder::class);
    $publisher = editorialUser(['publisher']);
    $this->actingAs($publisher)->withSession(['identity.version' => 1, 'identity.mfa' => [$publisher->id, 1]]);
    $series = AuditCatalogSeeder::SERIES;
    $episode = AuditCatalogSeeder::EPISODE;
    $titleUrl = route('admin.title', $series);
    $episodeUrl = "/admin/titles/$series/episodes/$episode";
    $ready = (string) Str::uuid();
    $uploading = (string) Str::uuid();
    $media = ['episode_id' => $episode, 'kind' => 'video', 'provider' => 'audit'];
    DB::table('media_versions')->insert([
        $media + ['id' => $ready, 'state' => 'ready', 'source_ref' => 'pronto.mp4', 'created_at' => now()->subMinute()],
        $media + ['id' => $uploading, 'state' => 'uploading', 'source_ref' => 'processando.mkv', 'created_at' => now()],
    ]);

    $this->get($titleUrl)->assertOk()
        ->assertDontSee('Versão de vídeo')->assertDontSee('Aplicar decisão')
        ->assertSee('Publicar novo vídeo')->assertSee('name="video" value="'.$ready.'"', false)
        ->assertDontSee('name="video" value="'.$uploading.'"', false);
    $this->post($episodeUrl, ['revision' => 1, 'video' => $ready])
        ->assertRedirect($titleUrl.'#episodio-'.$episode)->assertSessionHas('status', 'Episódio publicado.');
    $this->assertDatabaseHas('episodes', ['id' => $episode, 'active_video_id' => $ready, 'withdrawn_at' => null]);
    $this->get($titleUrl)->assertOk()->assertSee('Retirar episódio')->assertDontSee('Publicar novo vídeo');

    $this->post($episodeUrl, ['revision' => 2, 'video' => ''])
        ->assertRedirect($titleUrl.'#episodio-'.$episode)->assertSessionHas('status', 'Episódio retirado.');
    $this->get($titleUrl)->assertOk()->assertSee('Publicar episódio')->assertSee('name="video" value="'.$ready.'"', false)
        ->assertDontSee('Retirar episódio');
});

it('bloqueia vídeo pendente, detecta revisão desatualizada e retira o título', function () {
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
    $this->post("/admin/titles/$title/withdraw", ['revision' => 1])->assertRedirect();
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    $this->get('/title/relogio-de-papel')->assertOk();
    expect(DB::table('audit_events')->where('action', 'title.withdrawn')->where('resource', $title)->exists())->toBeTrue();
});

it('entrega somente a arte armazenada e selecionada até a retirada da obra', function () {
    $this->seed(AuditCatalogSeeder::class);
    $original = route('catalog.art', AuditCatalogSeeder::ART);
    $this->get($original)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');

    $title = AuditCatalogSeeder::FILM;
    $admin = editorialUser(['editor', 'publisher']);
    $digest = str_repeat('b', 64);
    DB::table('media_versions')->where('id', AuditCatalogSeeder::VIDEO)->update(['sha256' => $digest]);
    DB::table('media_versions')->insert([
        'id' => (string) Str::uuid(), 'title_id' => $title, 'kind' => 'video', 'provider' => 'local',
        'source_ref' => 'original-reenviado.mp4', 'state' => 'ready', 'sha256' => $digest, 'created_at' => now(),
    ]);
    $cover = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a2uoAAAAASUVORK5CYII=', true);
    $upload = $this->actingAs($admin)->withSession(['identity.version' => 1, 'identity.mfa' => [$admin->id, 1]])
        ->post("/admin/titles/$title/files", [
            'name' => 'Estação das Orquídeas', 'slug' => 'estacao-das-orquideas', 'revision' => 1,
            'image' => UploadedFile::fake()->createWithContent('capa-nova.png', $cover), 'publish' => true,
        ], ['Accept' => 'application/json'])->assertOk();
    $version = DB::table('media_versions')->where('source_ref', 'capa-nova.png')->value('id');
    $url = route('catalog.art', $version);
    $this->get($upload->json('destination'))->assertOk()->assertSee('Salvar e publicar')
        ->assertDontSee('Arquivos e direitos')->assertDontSee('Atualizar publicação');
    $upload->assertJsonPath('message', 'Publicação atualizada com a nova capa.');
    $this->post("/admin/titles/$title/media/$version/approve")->assertNotFound();
    $this->assertDatabaseHas('titles', ['id' => $title, 'active_art_id' => $version, 'active_video_id' => AuditCatalogSeeder::VIDEO]);
    $this->get($original)->assertNotFound();
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->post("/admin/titles/$title/withdraw", ['revision' => 3])->assertRedirect();
    $this->get($url)->assertNotFound();
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
});

it('entrega a legenda editorial após validação e permite a retirada', function () {
    $this->seed(AuditCatalogSeeder::class);
    $title = AuditCatalogSeeder::FILM;
    $version = AuditCatalogSeeder::VIDEO;
    DB::table('caption_tracks')->where('version_id', $version)->delete();
    $base = "/admin/titles/$title/media/$version/captions";
    $editor = editorialUser(['editor', 'publisher']);
    $content = "WEBVTT\n\n00:00:00.000 --> 00:00:03.000\n[Som editorial]\n";
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->post($base, [
        'captions' => UploadedFile::fake()->createWithContent('pt-BR.vtt', $content),
        'source_ref' => 'Legenda produzida para o teste',
    ])->assertRedirect();
    $ticket = $this->postJson("/playback/$version/authorize")->assertOk();
    $url = $ticket->json('tracks.0.url');
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/vtt; charset=UTF-8')->assertSee('[Som editorial]');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBeLessThanOrEqual(now()->addSeconds(120)->timestamp);
    $this->post("$base/withdraw")->assertRedirect();
    $this->get(URL::temporarySignedRoute('playback.captions', now()->addMinute(), ['version' => $version], absolute: false))->assertNotFound();
    $this->postJson("/playback/$version/authorize")->assertJsonPath('tracks', []);
});

it('publica dois episódios da mesma série independentemente da ordem de conclusão', function (bool $reverse) {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $title = AuditCatalogSeeder::SERIES;
    $second = (string) Str::uuid();
    DB::table('episodes')->insert([
        'id' => $second, 'season_id' => DB::table('seasons')->where('title_id', $title)->value('id'),
        'number' => 2, 'name' => 'Segundo',
    ]);
    $uploads = [];
    foreach ([AuditCatalogSeeder::EPISODE, $second] as $index => $episode) {
        $save = $this->postJson(route('admin.upload.update', $title), [
            'name' => 'Relógio de Papel', 'slug' => 'relogio-de-papel', 'episode_id' => $episode,
            'video_name' => "ep$index.mp4", 'revision' => 1 + $index, 'publish' => true,
        ])->assertOk()->assertJsonPath('message', 'Publicação agendada para quando o vídeo estiver pronto.');
        $this->postJson($save->json('ticketUrl'))->assertOk();
        $uploads[$episode] = DB::table('pending_publications')->where('episode_id', $episode)->value('video_id');
    }
    $this->assertDatabaseCount('pending_publications', 2);
    $this->get(route('admin.title', $title))->assertOk()->assertSee('ep0.mp4')->assertSee('ep1.mp4');
    $this->post("/admin/titles/$title/media", [
        'kind' => 'art', 'source_ref' => 'Nova capa',
        'image' => UploadedFile::fake()->createWithContent('capa.png', file_get_contents(base_path('cine-fixtures/catalog-cover.png'))),
    ])->assertRedirect();
    $this->post("/admin/titles/$title/publish", ['revision' => 3])->assertConflict();
    $this->assertDatabaseHas('titles', ['id' => $title, 'revision' => 3, 'active_art_id' => AuditCatalogSeeder::SERIES_ART]);
    $this->assertDatabaseCount('pending_publications', 2);
    Http::fake(['vod:8099/*' => Http::response(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    DB::table('ingestions')->update(['next_attempt_at' => now()->addHour()]);
    foreach ($reverse ? array_reverse($uploads, true) : $uploads as $episode => $video) {
        DB::table('ingestions')->where('version_id', $video)->update(['next_attempt_at' => now()]);
        app(Reconcile::class)->run(app(VodGateway::class));
        $this->assertDatabaseHas('episodes', ['id' => $episode, 'active_video_id' => $video]);
    }
    $this->assertDatabaseCount('pending_publications', 0);
})->with([true, false]);

it('permite enviar um arquivo ao criar um episódio ou em um episódio existente sem publicar o vídeo', function () {
    $this->seed(AuditCatalogSeeder::class);
    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $series = AuditCatalogSeeder::SERIES;
    $existingEpisode = AuditCatalogSeeder::EPISODE;
    $season = DB::table('seasons')->where('title_id', $series)->value('id');
    $episodeUrl = "/admin/titles/$series/episodes";
    $metadata = ['season_id' => $season, 'number' => 2, 'name' => 'Segundo episódio', 'duration_seconds' => 30];

    $this->get(route('admin.title', $series))->assertOk()
        ->assertSee('Arquivo do episódio (opcional)')->assertSee('Enviar vídeo');
    $this->postJson($episodeUrl, $metadata + ['video_name' => 'episodio.txt'])
        ->assertUnprocessable()->assertJsonValidationErrors('video_name');
    $this->assertDatabaseMissing('episodes', ['season_id' => $season, 'number' => 2]);

    $created = $this->postJson($episodeUrl, $metadata + ['video_name' => 'segundo-episodio.mkv'])->assertOk();
    $episode = DB::table('episodes')->where('season_id', $season)->where('number', 2)->value('id');
    $video = DB::table('media_versions')->where('episode_id', $episode)->value('id');
    $created->assertJsonPath('ticketUrl', route('admin.video.ticket', ['title' => $series, 'version' => $video]))
        ->assertJsonPath('destination', route('admin.title', ['title' => $series, 'episode' => $episode, 'envio' => $video]).'#episodio-'.$episode);
    $this->assertDatabaseHas('episodes', ['id' => $episode, 'published_at' => null, 'active_video_id' => null]);
    $this->assertDatabaseHas('media_versions', ['id' => $video, 'title_id' => null, 'source_ref' => 'segundo-episodio.mkv', 'state' => 'pending']);
    $this->postJson($created->json('ticketUrl'))->assertOk();

    $existing = $this->postJson(route('admin.upload.store', $series), [
        'episode_id' => $existingEpisode, 'kind' => 'video', 'source_ref' => 'nova-versao.mp4',
    ])->assertOk();
    $newVideo = DB::table('media_versions')->where('episode_id', $existingEpisode)->where('source_ref', 'nova-versao.mp4')->value('id');
    $existing->assertJsonPath('ticketUrl', route('admin.video.ticket', ['title' => $series, 'version' => $newVideo]));
    $this->assertDatabaseHas('episodes', ['id' => $existingEpisode, 'active_video_id' => AuditCatalogSeeder::EPISODE_VIDEO]);
    $this->assertDatabaseCount('pending_publications', 0);
});

it('rejeita números repetidos no mesmo escopo sem perder os dados do formulário', function () {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $title = AuditCatalogSeeder::SERIES;
    $season = DB::table('seasons')->where('title_id', $title)->value('id');
    $this->postJson("/admin/titles/$title/seasons", ['number' => 1])->assertUnprocessable()->assertJsonValidationErrors('number');
    $data = ['season_id' => $season, 'number' => 1, 'name' => 'Episódio repetido', 'duration_seconds' => 12];
    $this->postJson("/admin/titles/$title/episodes", $data)->assertUnprocessable()->assertJsonValidationErrors('number');
    $this->from(route('admin.title', $title))->post("/admin/titles/$title/episodes", $data)
        ->assertSessionHasErrors('number')->assertSessionHasInput('name', $data['name']);
    $this->get(route('admin.title', $title))->assertOk()->assertSee('Episódio repetido')->assertSee('Relógio de Papel');
});

it('expira reservas sem ticket e permite cancelar um envio sem alterar o vídeo publicado', function () {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $id = AuditCatalogSeeder::FILM;
    $form = ['name' => 'Filme', 'slug' => 'estacao-das-orquideas', 'publish' => true];
    $first = $this->postJson(route('admin.upload.update', $id), $form + ['revision' => 1, 'video_name' => 'interrompido.mkv'])->assertOk();
    DB::table('media_versions')->where('source_ref', 'interrompido.mkv')->update(['created_at' => now()->subDays(2)]);
    app(Reconcile::class)->run(app(VodGateway::class));
    $this->assertDatabaseHas('media_versions', ['source_ref' => 'interrompido.mkv', 'state' => 'expired']);
    $this->assertDatabaseCount('pending_publications', 0);
    $this->postJson($first->json('ticketUrl'))->assertConflict();
    $next = $this->postJson(route('admin.upload.update', $id), $form + ['revision' => 2, 'video_name' => 'novo.mkv'])->assertOk();
    $this->postJson($next->json('ticketUrl'))->assertOk();
    $video = DB::table('pending_publications')->value('video_id');
    $this->post(route('admin.video.cancel', [$id, $video]))->assertRedirect();
    $this->assertDatabaseHas('ingestions', ['version_id' => $video, 'state' => 'expired']);
    $this->assertDatabaseCount('pending_publications', 0);
    $this->post(route('admin.video.cancel', [$id, AuditCatalogSeeder::VIDEO]))->assertConflict();
    $this->assertDatabaseHas('titles', ['id' => $id, 'active_video_id' => AuditCatalogSeeder::VIDEO]);
});

it('descarta aprovações antigas ao restaurar e bloqueia legendas substituídas depois da cópia', function () {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $id = AuditCatalogSeeder::FILM;
    $form = ['name' => 'Filme', 'slug' => 'estacao-das-orquideas'];
    DB::table('titles')->where('id', $id)->update(['published_at' => null]);
    $save = $this->postJson(route('admin.upload.update', $id), $form + ['revision' => 1, 'publish' => true, 'video_name' => 'rascunho.mkv'])->assertOk();
    $this->postJson($save->json('ticketUrl'))->assertOk();
    $restore = app(RestoreDecisions::class);
    $video = AuditCatalogSeeder::EPISODE_VIDEO;
    $captionUrl = '/admin/titles/'.AuditCatalogSeeder::SERIES."/media/$video/captions";
    $caption = fn () => ['captions' => UploadedFile::fake()->createWithContent('revisao.vtt', "WEBVTT\n\n00:00:00.000 --> 00:00:03.000\nCorreção\n"), 'source_ref' => 'Revisão'];

    DB::beginTransaction();
    $this->postJson(route('admin.upload.update', $id), $form + ['revision' => 2, 'synopsis' => 'Revisar'])->assertOk();
    $this->post($captionUrl, $caption())->assertRedirect();
    $decisions = $restore->export()->all();
    DB::rollBack();
    $this->assertDatabaseCount('pending_publications', 1);
    for ($i = 0; $i < 2; $i++) {
        foreach ($decisions as $event) {
            $restore->apply((array) $event);
        }
        $restore->finish();
    }
    Http::fake(['vod:8099/*' => Http::response(['state' => 'processed', 'sha256' => str_repeat('b', 64)])]);
    app(Reconcile::class)->run(app(VodGateway::class));
    $this->assertDatabaseHas('media_versions', ['source_ref' => 'rascunho.mkv', 'state' => 'ready']);
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    $this->postJson("/playback/$video/authorize")->assertJsonPath('tracks', []);
    $this->post($captionUrl, $caption())->assertRedirect();
    $track = $this->postJson("/playback/$video/authorize")->json('tracks.0.url');
    $this->get($track)->assertOk()->assertSee('Correção');
});

it('impede a publicação tardia após retirada ou perda de permissão', function (bool $withdraw) {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $id = AuditCatalogSeeder::FILM;
    $save = $this->postJson(route('admin.upload.update', $id), [
        'name' => 'Filme', 'slug' => 'estacao-das-orquideas', 'publish' => true, 'revision' => 1, 'video_name' => 'substituto.mkv',
    ])->assertOk();
    $this->postJson($save->json('ticketUrl'))->assertOk();
    if ($withdraw) {
        $this->post("/admin/titles/$id/withdraw", ['revision' => 2])->assertRedirect();
    } else {
        $actor->update(['roles' => ['editor']]);
    }
    Http::fake(['vod:8099/*' => Http::response(['state' => 'processed', 'sha256' => str_repeat('c', 64)])]);
    app(Reconcile::class)->run(app(VodGateway::class));
    $this->assertDatabaseCount('pending_publications', 0);
    $this->assertDatabaseHas('titles', ['id' => $id, 'active_video_id' => AuditCatalogSeeder::VIDEO]);
    $this->get('/title/estacao-das-orquideas')->assertStatus($withdraw ? 404 : 200);
    $this->get($save->json('destination'))->assertOk()->assertDontSee('Obra publicada.');
})->with([true, false]);

it('pesquisa a lista completa por título ou slug e preserva a pesquisa na paginação', function () {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    foreach (range(1, 25) as $number) {
        DB::table('titles')->insert([
            'id' => (string) Str::uuid(), 'name' => "Ficção $number", 'search_name' => "ficcao $number",
            'slug' => "filme-$number", 'type' => 'film', 'year' => 2025,
        ]);
    }
    $this->get('/admin?q=FICCAO')->assertOk()->assertSee('25 resultados')->assertSee('q=FICCAO')->assertDontSee('Relógio de Papel');
    $this->get('/admin?q=FICCAO&page=2')->assertOk()->assertSee('Ficção 9');
    $this->get('/admin?q=filme-25')->assertOk()->assertSee('Ficção 25')->assertSee('1 resultado');
    $this->get('/admin?q=RELOGIO')->assertOk()->assertSee('Relógio de Papel');
    $this->get('/admin?q=FICCAO', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('id="work-results"', false)->assertSee('25 resultados')->assertSee('q=FICCAO')
        ->assertDontSee('Painel editorial')->assertDontSee('Nova obra');
    $this->get('/admin?q=%25')->assertOk()->assertSee('Nenhuma obra encontrada')->assertSee('Ver todas as obras');
    $this->get('/admin?q[]=x')->assertUnprocessable();

    DB::table('titles')->where('id', AuditCatalogSeeder::SERIES)->update(['withdrawn_at' => now()]);
    $this->get('/admin?publicacao=publicadas')->assertOk()->assertSee('Estação das Orquídeas')
        ->assertDontSee('Relógio de Papel')->assertDontSee('Ficção 25');
    $this->get('/admin?publicacao=nao-publicadas&q=FICCAO')->assertOk()->assertSee('25 resultados')
        ->assertSee('publicacao=nao-publicadas')->assertSee('q=FICCAO')->assertDontSee('Estação das Orquídeas');
    $this->get('/admin?publicacao=nao-publicadas&q=FICCAO&page=2')->assertOk()->assertSee('Ficção 9');
    $this->get('/admin?publicacao=nao-publicadas&q=Relogio', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Relógio de Papel')->assertSee('Retirada')->assertSee('1 resultado');
    $this->get('/admin?publicacao=publicadas&q=Relogio')->assertOk()->assertSee('Nenhuma obra encontrada');
    $this->get('/admin?publicacao[]=publicadas')->assertUnprocessable();
});

it('mostra a miniatura do rascunho apenas para quem pode consultar a capa editorial', function () {
    $this->seed(AuditCatalogSeeder::class);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['published_at' => null, 'active_art_id' => null]);
    $preview = route('admin.cover.preview', [AuditCatalogSeeder::FILM, AuditCatalogSeeder::ART]);
    $publicCover = route('catalog.art', AuditCatalogSeeder::ART);
    $seriesCover = route('catalog.art', AuditCatalogSeeder::SERIES_ART);

    $editor = editorialUser(['editor']);
    $this->actingAs($editor)->withSession(['identity.version' => 1, 'identity.mfa' => [$editor->id, 1]]);
    $this->get('/admin')->assertOk()->assertSee($seriesCover)->assertSee($preview)->assertDontSee($publicCover);
    $this->get('/admin?publicacao=nao-publicadas', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee($preview);
    $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get($publicCover)->assertNotFound();

    $identity = editorialUser(['identity']);
    $this->actingAs($identity)->withSession(['identity.version' => 1, 'identity.mfa' => [$identity->id, 1]]);
    $this->get('/admin')->assertRedirect('/admin/accounts');
    $this->get('/admin/titles/'.AuditCatalogSeeder::FILM)->assertForbidden();
    $this->get($preview)->assertForbidden();
});

it('exige edição e publicação juntas para deletar uma obra', function (string $role) {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser([$role]);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $id = AuditCatalogSeeder::FILM;
    $this->get(route('admin.title', $id))->assertStatus($role === 'identity' ? 403 : 200)->assertDontSee('Deletar obra');
    $this->delete(route('admin.title.destroy', $id), ['revision' => 1, 'confirm' => 1])->assertForbidden();
    $this->assertDatabaseHas('titles', ['id' => $id]);
})->with(['editor', 'publisher', 'identity']);

it('confirma a exclusão da série e remove apenas os vínculos dela inclusive após recuperação', function () {
    $this->seed(AuditCatalogSeeder::class);
    $actor = editorialUser(['editor', 'publisher']);
    $this->actingAs($actor)->withSession(['identity.version' => 1, 'identity.mfa' => [$actor->id, 1]]);
    $id = AuditCatalogSeeder::SERIES;
    $url = route('admin.title.destroy', $id);
    $this->get(route('admin.title', $id))->assertOk()
        ->assertSeeInOrder(['Deletar obra', 'Remover publicação', 'Salvar e publicar']);
    $this->deleteJson($url, ['revision' => 1])->assertJsonValidationErrors('confirm');
    $save = $this->postJson(route('admin.upload.update', $id), [
        'name' => 'Relógio de Papel', 'slug' => 'relogio-de-papel', 'episode_id' => AuditCatalogSeeder::EPISODE,
        'video_name' => 'segundo.mkv', 'revision' => 1, 'publish' => true,
    ])->assertOk();
    $this->postJson($save->json('ticketUrl'))->assertOk();
    $pending = DB::table('pending_publications')->where('title_id', $id)->value('video_id');
    DB::table('vod_events')->insert(['event_id' => 'exclusao', 'version_id' => $pending, 'received_at' => now()]);
    $this->delete($url, ['revision' => 1, 'confirm' => 1])->assertConflict();
    $this->assertDatabaseHas('titles', ['id' => $id]);
    $restore = app(RestoreDecisions::class);
    DB::beginTransaction();
    $this->delete($url, ['revision' => 2, 'confirm' => 1])->assertRedirect(route('admin.index'));
    $this->get(route('admin.index'))->assertSee('data-editorial-toast', false)->assertSee('Obra deletada.');
    $this->assertDatabaseMissing('titles', ['id' => $id]);
    $this->assertDatabaseMissing('episodes', ['id' => AuditCatalogSeeder::EPISODE]);
    $this->assertDatabaseMissing('caption_tracks', ['version_id' => AuditCatalogSeeder::EPISODE_VIDEO]);
    $this->assertDatabaseMissing('media_versions', ['id' => $pending]);
    $this->assertDatabaseMissing('ingestions', ['version_id' => $pending]);
    $this->assertDatabaseMissing('vod_events', ['version_id' => $pending]);
    $this->assertDatabaseMissing('pending_publications', ['title_id' => $id]);
    $this->assertDatabaseHas('audit_events', ['actor_id' => $actor->id, 'resource' => $id, 'action' => 'title.deleted']);
    $event = $restore->export()->firstWhere('action', 'title.deleted');
    DB::rollBack();
    $this->assertDatabaseHas('titles', ['id' => $id]);
    $restore->apply((array) $event);
    $restore->apply((array) $event);
    $this->get(route('admin.title', $id))->assertNotFound();
    $this->get('/title/relogio-de-papel')->assertNotFound();
    $this->get('/title/estacao-das-orquideas')->assertOk();
});
