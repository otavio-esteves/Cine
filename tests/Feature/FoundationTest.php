<?php

use Illuminate\Support\Facades\DB;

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
