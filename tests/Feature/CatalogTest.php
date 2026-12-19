<?php

use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

it('sugere títulos disponíveis por nome e gênero sem confundir destaques com resultados', function () {
    $this->seed(AuditCatalogSeeder::class);

    foreach (['/search', '/search/suggestions'] as $url) {
        $this->get($url.'?q=relogio')->assertOk()->assertSee('Relógio de Papel')->assertDontSee('Títulos relacionados');
        foreach (['relogiu', 'drama'] as $query) {
            $this->get($url.'?q='.$query)->assertOk()
                ->assertSeeInOrder(['Nenhum título encontrado.', 'Títulos relacionados', 'Relógio de Papel'])
                ->assertDontSee('Estação das Orquídeas');
        }
        $this->get($url.'?q=galaxia')->assertOk()->assertSee('Destaques do catálogo')
            ->assertSee('Estação das Orquídeas')->assertSee('Relógio de Papel')->assertDontSee('Títulos relacionados');
    }

    $this->get('/search?q=galaxia&category=drama')->assertOk()->assertSee('Títulos relacionados')
        ->assertSee('Relógio de Papel')->assertDontSee('Estação das Orquídeas');
    DB::table('titles')->where('id', AuditCatalogSeeder::SERIES)->update(['withdrawn_at' => now()]);
    $this->get('/search/suggestions?q=relogiu')->assertOk()->assertSee('Destaques do catálogo')
        ->assertSee('Estação das Orquídeas')->assertDontSee('Relógio de Papel');
});

it('aplica retirada antes de busca, detalhe, destaque, lista e visibilidade de séries', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->get('/title/relogio-de-papel')->assertOk()->assertSee('O Primeiro Ponteiro');
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['withdrawn_at' => now()->subSecond()]);
    DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->update(['withdrawn_at' => now()]);
    $this->get('/')->assertOk()->assertDontSee('Destaques')->assertSee('Nenhum título disponível');
    $this->get('/search?q=estacao')->assertOk()->assertSee('Nenhum título encontrado');
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    $this->get('/title/relogio-de-papel')->assertNotFound();
    $this->get('/library')->assertOk()->assertDontSee('Estação das Orquídeas');
    $this->get('/legacy/title/fixture-estacao')->assertRedirect('/');
});

it('exibe os episódios iniciais da temporada selecionada e pagina só as temporadas disponíveis', function () {
    $this->seed(AuditCatalogSeeder::class);
    $title = AuditCatalogSeeder::SERIES;
    $firstSeason = DB::table('seasons')->where('title_id', $title)->value('id');
    $secondSeason = DB::table('seasons')->insertGetId(['title_id' => $title, 'number' => 2, 'published_at' => now()]);
    $unavailableSeason = DB::table('seasons')->insertGetId(['title_id' => $title, 'number' => 3]);
    $addEpisode = function (int $season, int $number, string $name): string {
        $episode = (string) Str::uuid();
        $version = (string) Str::uuid();
        DB::table('episodes')->insert([
            'id' => $episode, 'season_id' => $season, 'number' => $number,
            'name' => $name, 'duration_seconds' => 30, 'published_at' => now(),
        ]);
        DB::table('media_versions')->insert([
            'id' => $version, 'episode_id' => $episode, 'kind' => 'video', 'provider' => 'audit', 'source_ref' => 'audit-hls',
            'state' => 'ready',
        ]);
        DB::table('episodes')->where('id', $episode)->update(['active_video_id' => $version]);

        return $episode;
    };
    foreach (range(2, 5) as $number) {
        $addEpisode($firstSeason, $number, "Episódio da primeira temporada $number");
    }
    $secondEpisode = $addEpisode($secondSeason, 1, 'Abertura da segunda temporada');
    $addEpisode($unavailableSeason, 1, 'Temporada indisponível');

    $url = '/title/relogio-de-papel';
    $this->get($url)->assertOk()->assertSee('O Primeiro Ponteiro')->assertSee('Episódio da primeira temporada 4')
        ->assertSee('Temporada 2')->assertSee('Próximos')->assertDontSee('Episódio da primeira temporada 5')
        ->assertDontSee('Abertura da segunda temporada')->assertDontSee('Temporada 3');
    $this->get($url.'?temporada=1&pagina=2')->assertOk()->assertSee('Episódio da primeira temporada 5')->assertDontSee('O Primeiro Ponteiro');
    $this->get($url.'?temporada=2')->assertOk()->assertSee('Abertura da segunda temporada')->assertDontSee('O Primeiro Ponteiro');
    $this->get($url.'?temporada=3')->assertOk()->assertSee('O Primeiro Ponteiro')->assertDontSee('Temporada indisponível');
    $this->get('/watch/relogio-de-papel/episodes/'.$secondEpisode)->assertOk()
        ->assertSee(route('catalog.title', ['slug' => 'relogio-de-papel', 'temporada' => 2]).'#episodes-title');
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

it('compartilha o limite de busca entre as páginas que aceitam o termo', function () {
    $this->get('/search?q=relogio')->assertHeader('X-RateLimit-Remaining', '89');
    foreach (['/', '/explorar', '/filmes', '/series', '/curtas', '/search/suggestions'] as $index => $url) {
        $this->get($url.'?q=relogio')->assertHeader('X-RateLimit-Remaining', (string) (88 - $index));
    }
    $this->get('/explorar')->assertOk()->assertHeaderMissing('X-RateLimit-Remaining');
});

it('exibe créditos sem função sem acrescentar um separador vazio', function () {
    $this->seed(AuditCatalogSeeder::class);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['credits' => '[{"name":"Telecine","role":null,"url":null}]']);

    $response = $this->get('/title/estacao-das-orquideas')->assertOk();
    expect($response->getContent())->toMatch('/<li>\s*Telecine\s*<\/li>/u');
});

it('mantém curtas e coleções elegíveis mesmo fora dos 24 destaques', function () {
    $this->seed(AuditCatalogSeeder::class);
    $title = DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->first();
    $this->get('/')->assertOk()->assertSee('Curtas para assistir')->assertSee('Ficção');
    DB::table('titles')->where('id', $title->id)->update(['highlight_rank' => 99]);
    $cover = DB::table('art_contents')->where('version_id', $title->active_art_id)->first();
    for ($rank = 3; $rank <= 25; $rank++) {
        $id = (string) Str::uuid();
        $image = (string) Str::uuid();
        $video = (string) Str::uuid();
        DB::table('titles')->insert([
            'id' => $id, 'slug' => "filme-$rank", 'name' => "Filme $rank", 'search_name' => "filme $rank",
            'type' => 'film', 'highlight_rank' => $rank, 'published_at' => now(),
        ]);
        foreach (['art' => $image, 'video' => $video] as $kind => $version) {
            DB::table('media_versions')->insert([
                'id' => $version, 'title_id' => $id, 'kind' => $kind, 'provider' => 'audit',
                'source_ref' => "teste-$rank", 'state' => 'ready',
            ]);
        }
        DB::table('art_contents')->insert(['version_id' => $image, 'mime_type' => $cover->mime_type, 'encoded' => $cover->encoded]);
        DB::table('titles')->where('id', $id)->update(['active_art_id' => $image, 'active_video_id' => $video]);
    }

    $response = $this->get('/')->assertOk();
    expect($response->viewData('titles')->pluck('id'))->not->toContain($title->id);
    expect($response->viewData('shorts')->pluck('id')->all())->toBe([$title->id]);
    expect($response->viewData('collections')->pluck('art_id'))->toContain($title->active_art_id);
});
