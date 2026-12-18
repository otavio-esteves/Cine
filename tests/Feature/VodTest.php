<?php

use App\Vod\Reconcile;
use App\Vod\VodGateway;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(DatabaseTransactions::class);

it('emite autorização renovável e encerra catálogo, arte, vídeo e legendas ao retirar a obra', function () {
    $this->seed(AuditCatalogSeeder::class);
    $version = AuditCatalogSeeder::VIDEO;
    $route = "/playback/$version/authorize";
    $allowed = "/__cine/vod/allowed/$version";
    $gateway = ['Authorization' => 'Bearer '.config('cine.vod_key')];

    $this->freezeTime();
    $ticket = $this->postJson($route)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('expiresAt', now()->addSeconds(120)->utc()->format('Y-m-d\TH:i:s\Z'));
    $captions = $ticket->json('tracks.0.url');
    $this->get($captions)->assertOk();
    $this->get($allowed)->assertNotFound();
    $this->get($allowed, $gateway)->assertNoContent();

    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['withdrawn_at' => now()]);
    $this->postJson($route)->assertNotFound();
    $this->get($allowed, $gateway)->assertNotFound();
    $this->get($captions)->assertNotFound();
    $this->get('/art/'.AuditCatalogSeeder::ART)->assertNotFound();
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
});

it('autentica o callback, deduplica a recepção e reconcilia sem reativar versão retirada', function () {
    $this->seed(AuditCatalogSeeder::class);
    $id = '10000000-0000-4000-8000-000000000008';
    DB::table('media_versions')->insert([
        'id' => $id, 'title_id' => AuditCatalogSeeder::FILM, 'kind' => 'video', 'provider' => 'local',
        'source_ref' => 'original de teste', 'state' => 'withdrawn',
    ]);
    DB::table('ingestions')->insert(['version_id' => $id, 'state' => 'pending', 'created_at' => now(), 'next_attempt_at' => now()->addMinute()]);
    $data = ['id' => 'audit-event-001', 'version' => $id, 'environment' => 'local'];
    $this->postJson('/webhooks/media/local', $data)->assertUnauthorized();
    expect(DB::table('vod_events')->where('version_id', $id)->count())->toBe(0);
    Http::fake(['vod:8099/*' => Http::response(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    $timestamp = (string) now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.json_encode($data, JSON_THROW_ON_ERROR), (string) config('cine.vod_event_key'));
    $headers = ['X-Cine-Timestamp' => $timestamp, 'X-Cine-Signature' => $signature];
    $this->postJson('/webhooks/media/local', $data, $headers)->assertNoContent();
    $this->postJson('/webhooks/media/local', $data, $headers)->assertNoContent();
    app(Reconcile::class)->run(app(VodGateway::class));
    expect(DB::table('vod_events')->where('version_id', $id)->count())->toBe(1)
        ->and(DB::table('ingestions')->where('version_id', $id)->value('state'))->toBe('processed')
        ->and(DB::table('media_versions')->where('id', $id)->value('state'))->toBe('withdrawn');
});

it('recupera retorno perdido consultando o estado atual do provedor', function () {
    $this->seed(AuditCatalogSeeder::class);
    $id = '10000000-0000-4000-8000-000000000009';
    DB::table('media_versions')->insert([
        'id' => $id, 'title_id' => AuditCatalogSeeder::FILM, 'kind' => 'video', 'provider' => 'local',
        'source_ref' => 'original sintético', 'state' => 'uploading',
    ]);
    DB::table('ingestions')->insert(['version_id' => $id, 'state' => 'pending', 'created_at' => now(), 'next_attempt_at' => now()->subSecond()]);
    Http::fake(['vod:8099/*' => Http::response(['state' => 'processed', 'sha256' => str_repeat('b', 64)])]);
    app(Reconcile::class)->run(app(VodGateway::class));
    expect(DB::table('media_versions')->where('id', $id)->value('state'))->toBe('ready');
    $this->postJson('/playback/'.$id.'/authorize')->assertNotFound();
});

it('usa o gateway HTTPS em produção e exclui versões do provedor sintético', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->app->instance('env', 'production');
    $vod = app(VodGateway::class);
    config(['cine.vod_gateway_url' => 'http://gateway.cine.invalid']);
    expect($vod->enabled())->toBeFalse();

    config(['cine.vod_gateway_url' => 'https://gateway.cine.invalid', 'cine.vod_upload_max_bytes' => 200000000]);
    expect($vod->enabled())->toBeTrue()->and($vod->provider())->toBe('gateway')
        ->and($vod->supports('audit'))->toBeFalse()->and($vod->uploadLimit())->toBe(200000000);

    $version = AuditCatalogSeeder::VIDEO;
    $csrf = bin2hex(random_bytes(32));
    $this->withSession(['_token' => $csrf])->withHeader('X-CSRF-TOKEN', $csrf);
    $this->postJson("/playback/$version/authorize")->assertNotFound();
    DB::table('media_versions')->where('id', AuditCatalogSeeder::ART)->update(['provider' => 'art']);
    DB::table('media_versions')->where('id', $version)->update(['provider' => 'gateway']);
    $this->postJson("/playback/$version/authorize")->assertOk()->assertJsonPath('versionId', $version);

    Http::fake(["https://gateway.cine.invalid/internal/status/$version" => Http::response(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    expect($vod->status($version))->toBe(['state' => 'processed', 'sha256' => str_repeat('a', 64)]);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.config('cine.vod_key')));
});
