<?php

use Illuminate\Support\Facades\DB;

it('serve o catálogo inicial sem expor o acervo legado', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Nenhum título disponível no momento.')
        ->assertDontSee('assets/catalog.js');
});

it('retorna pela aplicação a revisão e um valor lido do PostgreSQL', function () {
    $marker = DB::table('environment_checks')->where('name', 'installation')->value('value');

    expect($marker)->toBe('cine-m0');
    $this->getJson('/__cine/verify')
        ->assertOk()
        ->assertJsonPath('revision', config('cine.revision'))
        ->assertJsonPath('database_marker', $marker);
});
