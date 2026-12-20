<?php

use App\Catalog\Catalog;
use App\Vod\Playback;
use App\Vod\Reconcile;
use App\Vod\ReconcileUpload;
use App\Vod\VodGateway;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(DatabaseTransactions::class);

it('verifica filme, temporada e episódio em uma consulta e dispensa sessão no canal privado', function () {
    $this->seed(AuditCatalogSeeder::class);
    $playback = app(Playback::class);
    $catalog = app(Catalog::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        foreach ([AuditCatalogSeeder::VIDEO, AuditCatalogSeeder::EPISODE_VIDEO] as $version) {
            expect($playback->publicVersion($version, $catalog)?->id)->toBe($version);
        }
        expect(DB::getQueryLog())->toHaveCount(2);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $version = AuditCatalogSeeder::EPISODE_VIDEO;
    $path = "/__cine/vod/allowed/$version";
    $headers = ['Authorization' => 'Bearer '.config('cine.vod_key')];
    $response = $this->get($path, $headers)->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
    expect($response->headers->getCookies())->toBe([]);

    $season = DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->value('season_id');
    DB::table('seasons')->where('id', $season)->update(['withdrawn_at' => now()]);
    $this->get($path, $headers)->assertNotFound();
    DB::table('seasons')->where('id', $season)->update(['withdrawn_at' => null]);
    DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->update(['withdrawn_at' => now()]);
    $this->get($path, $headers)->assertNotFound();
});

it('transmite apenas filmes publicados e encontra a mesma posição ao sintonizar o Cinne TV', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->travelTo(now()->setTimestamp(1_800_000_005));

    $this->get('/')->assertOk()->assertSee('Cinne TV');
    $this->get('/tv')->assertOk()->assertSee('Ao vivo')->assertSee('Estação das Orquídeas')
        ->assertSee('data-tv-position="5"', false)->assertDontSee('data-player-seek', false);
    $this->getJson('/tv')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('position', 5)->assertJsonPath('remaining', 25)
        ->assertJsonPath('name', 'Estação das Orquídeas')->assertJsonPath('upNext', 'Estação das Orquídeas');
    $this->travel(26)->seconds();
    $this->getJson('/tv')->assertOk()->assertJsonPath('position', 1)->assertJsonPath('remaining', 29);
    $this->get('/watch/estacao-das-orquideas')->assertOk()->assertSee('data-player-seek', false);

    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['withdrawn_at' => now()]);
    $this->get('/tv')->assertOk()->assertSee('A programação está indisponível');
    $this->getJson('/tv')->assertNotFound();
});

it('preenche a duração de uma versão existente e mantém o metadado editorial separado', function () {
    $this->seed(AuditCatalogSeeder::class);
    $version = AuditCatalogSeeder::VIDEO;
    $checksum = str_repeat('b', 64);
    DB::table('media_versions')->where('id', $version)->update(['provider' => 'local', 'sha256' => $checksum]);
    Http::fake(["vod:8099/internal/status/$version" => Http::response([
        'state' => 'processed', 'sha256' => $checksum, 'duration_seconds' => 2460,
    ])]);

    $this->artisan('cine:backfill-video-durations')->assertSuccessful();
    $this->artisan('cine:backfill-video-durations')->assertSuccessful();
    Http::assertSentCount(1);
    $this->assertDatabaseHas('media_versions', ['id' => $version, 'duration_seconds' => 2460]);
    $this->assertDatabaseHas('titles', ['id' => AuditCatalogSeeder::FILM, 'duration_seconds' => 30]);
    $this->get('/curtas')->assertOk()->assertDontSee('Estação das Orquídeas');
    $this->get('/title/estacao-das-orquideas')->assertOk()->assertSee('41 min');
});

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
    Queue::fake();
    Http::fake(['vod:8099/*' => Http::response(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    $timestamp = (string) now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.json_encode($data, JSON_THROW_ON_ERROR), (string) config('cine.vod_event_key'));
    $headers = ['X-Cine-Timestamp' => $timestamp, 'X-Cine-Signature' => $signature];
    $this->postJson('/webhooks/media/local', $data, $headers)->assertNoContent();
    $this->postJson('/webhooks/media/local', $data, $headers)->assertNoContent();
    Http::assertNothingSent();
    Queue::assertPushed(ReconcileUpload::class, 1);
    $job = Queue::pushed(ReconcileUpload::class)->sole();
    expect($job->version)->toBe($id);
    $job->handle(app(Reconcile::class), app(VodGateway::class));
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

it('persiste o evento sem fila e adia a ingestão enquanto o gateway está indisponível', function () {
    $this->seed(AuditCatalogSeeder::class);
    $id = '10000000-0000-4000-8000-000000000009';
    DB::table('media_versions')->insert([
        'id' => $id, 'title_id' => AuditCatalogSeeder::FILM, 'kind' => 'video', 'provider' => 'local',
        'source_ref' => 'original sintético', 'state' => 'uploading',
    ]);
    DB::table('ingestions')->insert(['version_id' => $id, 'state' => 'pending', 'created_at' => now(), 'next_attempt_at' => now()->addHour()]);
    Queue::swap(new class
    {
        public function connection(string $name): never
        {
            expect($name)->toBe('redis');

            throw new RedisException('Fila indisponível no ensaio');
        }
    });
    Http::fake(["vod:8099/internal/status/$id" => Http::sequence()->pushStatus(503)->push(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    $data = ['id' => 'audit-event-queue-offline', 'version' => $id, 'environment' => 'local'];
    $timestamp = (string) now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.json_encode($data, JSON_THROW_ON_ERROR), (string) config('cine.vod_event_key'));
    $this->postJson('/webhooks/media/local', $data, ['X-Cine-Timestamp' => $timestamp, 'X-Cine-Signature' => $signature])->assertNoContent();
    $this->assertDatabaseHas('vod_events', ['event_id' => $data['id'], 'processed_at' => null]);
    Http::assertNothingSent();

    $reconcile = app(Reconcile::class);
    $vod = app(VodGateway::class);
    $reconcile->run($vod);
    $this->assertDatabaseHas('media_versions', ['id' => $id, 'state' => 'uploading']);
    $this->travel(16)->seconds();
    $reconcile->run($vod);
    $this->assertDatabaseHas('media_versions', ['id' => $id, 'state' => 'ready']);
});

it('só expira envios sem confirmação de recebimento e preserva conversões demoradas', function () {
    $this->seed(AuditCatalogSeeder::class);
    $responses = [
        '10000000-0000-4000-8000-000000000010' => [['state' => 'waiting'], 200, 'expired'],
        '10000000-0000-4000-8000-000000000011' => [['state' => 'processing', 'progress' => 81], 200, 'uploading'],
        '10000000-0000-4000-8000-000000000012' => [['state' => 'processed', 'sha256' => str_repeat('b', 64)], 200, 'ready'],
        '10000000-0000-4000-8000-000000000013' => [[], 503, 'uploading'],
        '10000000-0000-4000-8000-000000000014' => [['state' => 'failed'], 200, 'failed'],
    ];
    $provider = [];
    foreach ($responses as $id => [$body, $code]) {
        DB::table('media_versions')->insert([
            'id' => $id, 'title_id' => AuditCatalogSeeder::FILM, 'kind' => 'video', 'provider' => 'local',
            'source_ref' => 'vídeo sintético', 'state' => 'uploading',
        ]);
        DB::table('ingestions')->insert([
            'version_id' => $id, 'state' => 'pending', 'attempts' => 12, 'created_at' => now()->subHours(2),
            'next_attempt_at' => now()->subSecond(),
        ]);
        $provider["vod:8099/internal/status/$id"] = Http::response($body, $code);
    }

    Http::fake($provider);
    app(Reconcile::class)->run(app(VodGateway::class));

    foreach ($responses as $id => [, , $state]) {
        $this->assertDatabaseHas('media_versions', ['id' => $id, 'state' => $state]);
    }
});

it('usa o gateway HTTPS em produção e exclui versões do provedor sintético', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->app->instance('env', 'production');
    $vod = app(VodGateway::class);
    config(['cine.vod_gateway_url' => 'http://gateway.cine.invalid']);
    expect($vod->enabled())->toBeFalse();

    config(['cine.vod_gateway_url' => 'https://gateway.cine.invalid', 'cine.vod_upload_max_bytes' => 200000000]);
    expect($vod->enabled())->toBeFalse();
    config(['cine.vod_gateway_ips' => ['192.0.2.10']]);
    expect($vod->enabled())->toBeTrue()->and($vod->provider())->toBe('gateway')
        ->and($vod->supports('audit'))->toBeFalse()->and($vod->uploadLimit())->toBe(200000000);

    $version = AuditCatalogSeeder::VIDEO;
    $csrf = bin2hex(random_bytes(32));
    $this->withSession(['_token' => $csrf])->withHeader('X-CSRF-TOKEN', $csrf);
    $this->postJson("/playback/$version/authorize")->assertNotFound();
    DB::table('media_versions')->where('id', AuditCatalogSeeder::ART)->update(['provider' => 'art']);
    DB::table('media_versions')->where('id', $version)->update(['provider' => 'gateway']);
    $this->postJson("/playback/$version/authorize")->assertOk()->assertJsonPath('versionId', $version);
    $gateway = ['Authorization' => 'Bearer '.config('cine.vod_key')];
    $this->get("/__cine/vod/allowed/$version", $gateway)->assertNotFound();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get("/__cine/vod/allowed/$version", $gateway)->assertNoContent();

    Http::fake(["https://gateway.cine.invalid/internal/status/$version" => Http::response(['state' => 'processed', 'sha256' => str_repeat('a', 64)])]);
    expect($vod->status($version))->toBe(['state' => 'processed', 'sha256' => str_repeat('a', 64)]);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.config('cine.vod_key')));
});
