<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(DatabaseTransactions::class);

it('serve o catálogo inicial sem expor o acervo legado', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Nenhum título disponível no momento.')
        ->assertDontSee('assets/catalog.js');
});

it('usa HTTPS para o CSS ao receber a requisição do proxy autorizado', function () {
    config(['trustedproxy.proxies' => ['192.0.2.10']]);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'outro.invalid'])
        ->get('http://cine.example/')
        ->assertOk()
        ->assertSee('https://cine.example/build/assets/', false)
        ->assertDontSee('outro.invalid');
});

it('preserva o esquema de origem para conexões diretas', function () {
    config(['trustedproxy.proxies' => ['192.0.2.10']]);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
        ->withHeader('X-Forwarded-Proto', 'https')
        ->get('http://cine.example/')
        ->assertOk()
        ->assertSee('http://cine.example/build/assets/', false)
        ->assertDontSee('https://cine.example/build/assets/', false);
});

it('retorna pela aplicação a revisão e um valor lido do PostgreSQL', function () {
    $marker = DB::table('environment_checks')->where('name', 'installation')->value('value');

    expect($marker)->toBe('cine-m0');
    $this->getJson('/__cine/verify')
        ->assertOk()
        ->assertJsonPath('revision', config('cine.revision'))
        ->assertJsonPath('database_marker', $marker);
});

it('persiste falhas da fila no mecanismo padrão do Laravel', function () {
    $uuid = '10000000-0000-4000-8000-000000000010';
    $id = app('queue.failer')->log('redis', 'default', json_encode(['uuid' => $uuid], JSON_THROW_ON_ERROR), new RuntimeException('Falha sintética.'));

    expect($id)->toBe($uuid);
    $this->assertDatabaseHas('failed_jobs', ['uuid' => $uuid, 'connection' => 'redis', 'queue' => 'default']);
});

it('remove os campos de aprovação preservando o vínculo com os arquivos publicados', function () {
    expect(Schema::hasColumn('media_versions', 'rights_state'))->toBeFalse()
        ->and(Schema::hasColumn('media_versions', 'rights_territories'))->toBeFalse()
        ->and(Schema::hasColumn('caption_tracks', 'rights_ref'))->toBeFalse()
        ->and(Schema::hasColumn('titles', 'rights_until'))->toBeFalse()
        ->and(Schema::hasColumn('episodes', 'rights_until'))->toBeFalse()
        ->and(Schema::hasColumn('titles', 'editorial_notes'))->toBeTrue()
        ->and(Schema::hasColumn('titles', 'active_art_id'))->toBeTrue()
        ->and(Schema::hasColumn('titles', 'active_video_id'))->toBeTrue();
});
