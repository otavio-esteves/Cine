<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('simula e importa por ID legado sem duplicar nem publicar', function () {
    $path = tempnam(sys_get_temp_dir(), 'cine-import-');
    try {
        file_put_contents($path, json_encode([[
            'legacy_id' => 'ficha-de-teste', 'slug' => 'ficha-de-teste', 'name' => 'Ficha de teste', 'type' => 'film', 'year' => 2026,
        ]], JSON_THROW_ON_ERROR));
        $this->artisan('cine:import-catalog', ['file' => $path])->assertSuccessful();
        expect(DB::table('titles')->where('legacy_id', 'ficha-de-teste')->exists())->toBeFalse();
        $this->artisan('cine:import-catalog', ['file' => $path, '--apply' => true])->assertSuccessful();
        $this->artisan('cine:import-catalog', ['file' => $path, '--apply' => true])->assertSuccessful();
        expect(DB::table('titles')->where('legacy_id', 'ficha-de-teste')->count())->toBe(1);
        $this->get('/title/ficha-de-teste')->assertNotFound();
    } finally {
        unlink($path);
    }
});
