<?php

use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('busca sem acentos, filtra e mantém texto editorial literal sob CSP', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->get('/search?q=estacao+das+orquideas&category=ficcao')
        ->assertOk()->assertSee('Estação das Orquídeas')->assertDontSee('Relógio de Papel');
    $this->get('/title/estacao-das-orquideas')->assertOk()
        ->assertSee('Autor &lt;Exemplo&gt;', false)->assertDontSee('javascript:invalid', false)
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($this->get('/')->headers->get('Content-Security-Policy'))->not->toContain('unsafe-eval');
});

it('aplica retirada antes de busca, detalhe, destaque, lista e visibilidade de séries', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->get('/title/relogio-de-papel')->assertOk()->assertSee('O Primeiro Ponteiro');
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['rights_until' => now()->subSecond()]);
    DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->update(['withdrawn_at' => now()]);
    $this->get('/')->assertOk()->assertDontSee('Destaques')->assertSee('Nenhum título disponível');
    $this->get('/search?q=estacao')->assertOk()->assertSee('Nenhum título encontrado');
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    $this->get('/title/relogio-de-papel')->assertNotFound();
    $this->get('/library')->assertOk()->assertDontSee('Estação das Orquídeas');
    $this->get('/legacy/title/fixture-estacao')->assertRedirect('/');
});

it('limita clientes distintos por IP encaminhado apenas pelo proxy confiável', function () {
    config(['trustedproxy.proxies' => ['192.0.2.10']]);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->withHeaders(['X-Forwarded-For' => '198.51.100.1'])
        ->get('/search')->assertHeader('X-RateLimit-Remaining', '89');
    $this->withHeaders(['X-Forwarded-For' => '198.51.100.2'])->get('/search')->assertHeader('X-RateLimit-Remaining', '89');
    $this->get('/highlights')->assertHeader('X-RateLimit-Remaining', '89');
    $this->get('/search')->assertHeader('X-RateLimit-Remaining', '88');

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])->withHeaders(['X-Forwarded-For' => '198.51.100.3'])
        ->get('/search')->assertHeader('X-RateLimit-Remaining', '89');
    $this->withHeaders(['X-Forwarded-For' => '198.51.100.4'])->get('/search')->assertHeader('X-RateLimit-Remaining', '88');
});
