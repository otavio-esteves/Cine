<?php

use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('simula e importa por ID legado sem duplicar nem publicar', function () {
    $path = tempnam(sys_get_temp_dir(), 'cine-import-');
    $id = str_repeat('a', 120);
    try {
        file_put_contents($path, json_encode([[
            'legacy_id' => $id, 'slug' => 'ficha-de-teste', 'name' => 'Ficha de teste', 'type' => 'film', 'year' => 2026,
        ]], JSON_THROW_ON_ERROR));
        $this->artisan('cine:import-catalog', ['file' => $path])->assertSuccessful();
        expect(DB::table('titles')->where('legacy_id', $id)->exists())->toBeFalse();
        $this->artisan('cine:import-catalog', ['file' => $path, '--apply' => true])->assertSuccessful();
        $this->artisan('cine:import-catalog', ['file' => $path, '--apply' => true])->assertSuccessful();
        expect(DB::table('titles')->where('legacy_id', $id)->count())->toBe(1);
        $this->get('/title/ficha-de-teste')->assertNotFound();
    } finally {
        unlink($path);
    }
});

it('aceita o limite de 120 caracteres do ID legado na rota de redirecionamento', function () {
    $this->seed(AuditCatalogSeeder::class);
    $id = str_repeat('a', 120);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['legacy_id' => $id]);
    $this->get("/legacy/title/$id")->assertRedirect('/title/estacao-das-orquideas');
    $this->get("/legacy/title/{$id}a")->assertNotFound();
});
