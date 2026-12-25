<?php

use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

it('avalia cada provedor de vídeo independentemente da configuração dos outros', function () {
    $this->seed(AuditCatalogSeeder::class);
    $url = '/title/estacao-das-orquideas';

    config(['cine.vod_enabled' => false, 'cine.embed_hosts' => []]);
    $this->get($url)->assertNotFound();
    config(['cine.embed_hosts' => ['player.example.invalid']]);
    $this->get($url)->assertNotFound();
    config(['cine.vod_enabled' => true]);
    $this->get($url)->assertOk();

    DB::table('media_versions')->where('id', AuditCatalogSeeder::VIDEO)->update([
        'provider' => 'embed', 'source_ref' => 'https://player.example.invalid/film',
    ]);
    config(['cine.vod_enabled' => false]);
    $this->get($url)->assertOk();
    config(['cine.embed_hosts' => ['other.example.invalid']]);
    $this->get($url)->assertNotFound();
});

it('mostra notas do IMDb somente na ficha e nos endereços de teste habilitados', function () {
    $this->seed(AuditCatalogSeeder::class);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['imdb_id' => 'tt0000123', 'imdb_rating' => 8.7]);
    $title = '/title/estacao-das-orquideas';

    $this->get($title)->assertOk()->assertDontSee('IMDb 8,7');
    config(['cine.imdb_ratings' => true]);

    $this->get($title)->assertOk()->assertSee('IMDb 8,7/10')->assertSee('https://www.imdb.com/title/tt0000123/');
    $this->get('/filmes')->assertOk()->assertDontSee('IMDb 8,7');
    $this->get('/')->assertOk()->assertDontSee('IMDb 8,7');
    $this->get('/licencas')->assertOk()->assertSee('Information courtesy of IMDb')->assertSee('Used with permission.');
    $this->get('http://cine.example.test'.$title)->assertOk()->assertDontSee('IMDb 8,7');
    $this->get('http://cine.example.test/licencas')->assertOk()->assertDontSee('Information courtesy of IMDb');
    config(['cine.catalog_preview_host' => 'tunnel.example.test']);
    $this->get('https://tunnel.example.test'.$title)->assertOk()->assertSee('Ver no IMDb')->assertDontSee('IMDb 8,7');
});

it('entrega só o próximo lote do catálogo e mantém os filtros no link seguinte', function () {
    $this->seed(AuditCatalogSeeder::class);
    config(['cine.catalog_preview' => true]);
    $category = DB::table('categories')->where('slug', 'ficcao')->value('id');
    $image = DB::table('art_contents')->where('version_id', AuditCatalogSeeder::ART)->sole();
    foreach (range(1, 49) as $number) {
        $id = Str::uuid()->toString();
        $art = Str::uuid()->toString();
        $name = sprintf('Coleção %02d', $number);
        DB::table('titles')->insert([
            'id' => $id, 'legacy_id' => "tmdb-movie-{$number}", 'slug' => "colecao-{$number}",
            'name' => $name, 'search_name' => str_replace('Coleção', 'colecao', $name), 'type' => 'film', 'year' => 2026,
        ]);
        DB::table('media_versions')->insert([
            'id' => $art, 'kind' => 'art', 'provider' => 'art', 'title_id' => $id, 'state' => 'ready', 'source_ref' => 'teste',
        ]);
        DB::table('art_contents')->insert(['version_id' => $art, 'mime_type' => $image->mime_type, 'encoded' => $image->encoded]);
        DB::table('titles')->where('id', $id)->update(['active_art_id' => $art]);
        DB::table('category_title')->insert(['title_id' => $id, 'category_id' => $category]);
    }

    $path = '/explorar?category=ficcao&q=colecao&sort=name';
    $this->get($path)->assertOk()->assertSee('49 títulos')->assertSee('Coleção 24')->assertDontSee('Coleção 25');
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->get($path.'&page=2', $ajax)->assertOk()->assertSee('data-page-index="2"', false)
        ->assertSee('Coleção 25')->assertSee('Coleção 48')->assertDontSee('Coleção 49')->assertDontSee('Coleção 24')
        ->assertSee('page=3')->assertSee('q=colecao')->assertSee('category=ficcao')->assertSee('sort=name')
        ->assertDontSee('<main', false);
    $this->get($path.'&page=3', $ajax)->assertOk()->assertSee('Coleção 49')->assertSee('data-page-next=""', false);

    $home = $this->get('/?sort=name')->assertOk()->assertSee('data-home-timeline', false)->assertSee('offset=12');
    expect($home->viewData('timeline')['rows'][0]['items']->pluck('name'))->toHaveCount(12)
        ->toContain('Coleção 12')->not->toContain('Coleção 13');
    $cards = collect($home->viewData('timeline')['rows'])->flatMap(fn ($row) => $row['items']->pluck('id'));
    expect($cards->unique()->count())->toBe($cards->count());
    $this->get('/inicio/estantes?page=2&offset=12&sort=name', $ajax)->assertOk()
        ->assertSee('id="timeline-2-film"', false)->assertSee('Coleção 13')->assertSee('Coleção 24')
        ->assertSee('offset=24')->assertDontSee('<main', false);
    $this->get('/inicio/estantes?page=5&offset=48&sort=name', $ajax)->assertOk()
        ->assertSee('Coleção 49')->assertSee('page=6')->assertSee('offset=0')->assertSee('sort=name');
    $this->get('/inicio/estantes?page=6&offset=0&sort=name', $ajax)->assertOk()
        ->assertSee('id="timeline-6-film"', false)->assertSee('Coleção 01');
});

it('mostra metadados do TMDB nos endereços de teste sem liberar reprodução', function () {
    $this->seed(AuditCatalogSeeder::class);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update([
        'legacy_id' => 'tmdb-movie-1', 'published_at' => null, 'active_video_id' => null,
    ]);
    DB::table('titles')->where('id', AuditCatalogSeeder::SERIES)->update(['legacy_id' => 'tmdb-tv-1']);
    $season = DB::table('seasons')->where('title_id', AuditCatalogSeeder::SERIES)->value('id');
    $episode = Str::uuid()->toString();
    DB::table('episodes')->insert([
        'id' => $episode, 'season_id' => $season, 'number' => 2, 'name' => 'Episódio sem arquivo',
    ]);

    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    config(['cine.catalog_preview' => true]);
    $this->get('/')->assertOk()->assertSee('Catálogo de teste')->assertSee('Estação das Orquídeas');
    $this->get('/filmes?category=ficcao')->assertOk()->assertSee('Estação das Orquídeas')->assertDontSee('Relógio de Papel');
    $this->get('/title/estacao-das-orquideas')->assertOk()->assertDontSee('Assistir agora');
    $this->get('/art/'.AuditCatalogSeeder::ART)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/title/relogio-de-papel')->assertOk()->assertSee('Episódio sem arquivo')
        ->assertDontSee('Assistir Episódio sem arquivo')->assertSee('Assistir O Primeiro Ponteiro');
    $this->get('/watch/estacao-das-orquideas')->assertNotFound();
    $this->get('/watch/relogio-de-papel/episodes/'.$episode)->assertNotFound();
    $this->get('http://cine.example.test/title/estacao-das-orquideas')->assertNotFound();
    $this->get('http://cine.example.test/art/'.AuditCatalogSeeder::ART)->assertNotFound();

    config(['cine.catalog_preview_host' => 'tunnel.example.test']);
    $this->get('https://tunnel.example.test/')->assertOk()->assertSee('Catálogo de teste');
    $this->get('https://tunnel.example.test/title/estacao-das-orquideas')->assertOk()->assertDontSee('Assistir agora');
    $this->get('https://tunnel.example.test/art/'.AuditCatalogSeeder::ART)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('https://tunnel.example.test/watch/estacao-das-orquideas')->assertNotFound();

    DB::table('titles')->where('id', AuditCatalogSeeder::SERIES)->update(['published_at' => null]);
    $this->get('/title/relogio-de-papel')->assertOk()->assertSee('O Primeiro Ponteiro')
        ->assertDontSee('Assistir O Primeiro Ponteiro');
    $this->get('/title/relogio-de-papel?temporada=1&pagina=1', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('O Primeiro Ponteiro')->assertDontSee('Assistir O Primeiro Ponteiro');
    $this->get('/watch/relogio-de-papel/episodes/'.AuditCatalogSeeder::EPISODE)->assertNotFound();

    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['withdrawn_at' => now()]);
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
});

it('busca sem acentos, filtra e mantém texto editorial literal sob CSP', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->get('/search?q=estacao+das+orquideas&category=ficcao')
        ->assertOk()->assertSee('Estação das Orquídeas')->assertDontSee('Relógio de Papel');
    $this->get('/title/estacao-das-orquideas')->assertOk()
        ->assertSee('Autor &lt;Exemplo&gt;', false)->assertDontSee('javascript:invalid', false)
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($this->get('/')->headers->get('Content-Security-Policy'))->not->toContain('unsafe-eval');
});

it('mostra a imagem de cada episódio e identifica os episódios sem imagem', function () {
    $this->seed(AuditCatalogSeeder::class);
    DB::table('titles')->where('id', AuditCatalogSeeder::SERIES)->update(['legacy_id' => 'tmdb-tv-1']);
    DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->update(['tmdb_still_path' => '/primeiro.jpg']);
    $season = DB::table('seasons')->where('title_id', AuditCatalogSeeder::SERIES)->value('id');
    DB::table('episodes')->insert([
        ['id' => Str::uuid()->toString(), 'season_id' => $season, 'number' => 2, 'name' => 'Segundo', 'tmdb_still_path' => '/segundo.jpg'],
        ['id' => Str::uuid()->toString(), 'season_id' => $season, 'number' => 3, 'name' => 'Terceiro', 'tmdb_still_path' => null],
    ]);

    config(['cine.catalog_preview' => true]);
    $url = 'https://image.tmdb.org/t/p/w300/';
    $page = $this->get('/title/relogio-de-papel')->assertOk();
    expect($page->headers->get('Content-Security-Policy'))->toContain("img-src 'self' {$url};");
    $this->get('/title/relogio-de-papel?temporada=1&pagina=1', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSeeInOrder(['O Primeiro Ponteiro', $url.'primeiro.jpg', 'Segundo', $url.'segundo.jpg', 'Terceiro', 'Episódio 3'])
        ->assertDontSee(route('catalog.art', AuditCatalogSeeder::ART), false);
});

it('lista fichas e episódios publicados no catálogo enquanto os vídeos estão pendentes', function () {
    $this->seed(AuditCatalogSeeder::class);
    DB::table('titles')->whereIn('id', [AuditCatalogSeeder::FILM, AuditCatalogSeeder::SERIES])->update([
        'list_without_video' => true, 'published_at' => now()->subSecond(), 'active_video_id' => null,
    ]);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['active_art_id' => null]);
    DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->update(['active_video_id' => null, 'published_at' => null]);

    $this->get('/')->assertOk()->assertSee('Estação das Orquídeas')->assertDontSee('Assistir agora');
    $this->get('/filmes')->assertOk()->assertSee('Estação das Orquídeas');
    $this->get('/title/estacao-das-orquideas')->assertOk()->assertSee('Vídeo ainda indisponível.');
    $this->get('/title/relogio-de-papel')->assertOk()->assertSee('O Primeiro Ponteiro')->assertDontSee('Assistir O Primeiro Ponteiro');
    $this->get('/watch/estacao-das-orquideas')->assertNotFound();
    $this->get('/watch/relogio-de-papel/episodes/'.AuditCatalogSeeder::EPISODE)->assertNotFound();

    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['withdrawn_at' => now()]);
    DB::table('episodes')->where('id', AuditCatalogSeeder::EPISODE)->update(['withdrawn_at' => now()]);
    $this->get('/title/estacao-das-orquideas')->assertNotFound();
    $this->get('/title/relogio-de-papel')->assertOk()->assertDontSee('O Primeiro Ponteiro');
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
    foreach (range(2, 13) as $number) {
        $addEpisode($firstSeason, $number, "Episódio da primeira temporada $number");
    }
    $secondEpisode = $addEpisode($secondSeason, 1, 'Abertura da segunda temporada');
    $addEpisode($unavailableSeason, 1, 'Temporada indisponível');

    $url = '/title/relogio-de-papel';
    $this->get($url)->assertOk()->assertSee('O Primeiro Ponteiro')->assertSee('Episódio da primeira temporada 10')
        ->assertSee('1–12 de 13 episódios')->assertSee('Temporada 2')->assertSee('Próximos')
        ->assertDontSee('Episódio da primeira temporada 13')
        ->assertDontSee('Abertura da segunda temporada')->assertDontSee('Temporada 3');
    $this->get($url.'?temporada=1&pagina=2')->assertOk()->assertSee('Episódio da primeira temporada 13')->assertDontSee('O Primeiro Ponteiro');
    $this->get($url.'?temporada=1&pagina=2', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('data-page-index="2"', false)->assertSee('Episódio da primeira temporada 13')
        ->assertDontSee('O Primeiro Ponteiro')->assertDontSee('Abertura da segunda temporada')->assertDontSee('<main', false);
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
    $this->get('/explorar')->assertOk()->assertHeader('X-RateLimit-Remaining', '239');
    $this->get('/title/estacao-das-orquideas')->assertHeader('X-RateLimit-Remaining', '238');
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
    $extra = DB::table('categories')->insertGetId(['slug' => 'acervo-audit', 'name' => 'Acervo de Teste']);
    DB::table('category_title')->insert(['category_id' => $extra, 'title_id' => $title->id]);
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
    expect($response->viewData('highlights')->pluck('id'))->not->toContain($title->id);
    expect(collect($response->viewData('timeline')['rows'])->flatMap(fn ($row) => $row['items']->pluck('id')))->not->toContain($title->id);
    expect($response->viewData('shorts')->pluck('id')->all())->toBe([$title->id]);
    $covers = $response->viewData('collections')->pluck('art_id')->filter();
    expect($covers->unique()->count())->toBe($covers->count());
    expect($covers->filter(fn ($cover) => $cover === $title->active_art_id))->toHaveCount(1);
    expect($response->viewData('collections')->pluck('slug'))->toContain('acervo-audit', 'ficcao');
});
