<?php

use App\Editorial\Publication;
use App\Editorial\TmdbClient;
use App\Editorial\TmdbEpisodeStills;
use App\Editorial\TmdbImport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

it('prepara as capas e os episódios do TMDB sem duplicar ou publicar obras', function () {
    DB::table('titles')->insert([
        'id' => Str::uuid()->toString(), 'slug' => 'aventura-no-litoral',
        'name' => 'Aventura no Litoral', 'search_name' => 'aventura no litoral',
        'year' => 2024, 'type' => 'film', 'synopsis' => 'Sinopse editada no painel.',
    ]);
    $film = ['id' => 7, 'title' => 'Uma manhã tranquila', 'release_date' => '2025-01-01', 'poster_path' => '/capa.png'];
    $series = ['id' => 7, 'name' => 'Um ano na montanha', 'first_air_date' => '2025-01-01', 'poster_path' => '/capa.png'];
    Http::preventStrayRequests();
    Http::fake([
        'https://api.themoviedb.org/3/movie/popular*' => Http::response(['results' => [[
            'id' => 99, 'title' => 'Aventura: No Litoral', 'release_date' => '2024-01-01',
        ], $film]]),
        'https://api.themoviedb.org/3/movie/7*' => Http::response(['overview' => 'Sinopse em português.', 'runtime' => 95]),
        'https://api.themoviedb.org/3/discover/movie*' => Http::response(['results' => [
            $film, ['id' => 8, 'title' => 'Um novo filme', 'release_date' => '2025-01-01', 'poster_path' => '/capa.png'],
        ]]),
        'https://api.themoviedb.org/3/movie/8*' => Http::response(['overview' => 'Uma nova sinopse.', 'runtime' => 105]),
        'https://api.themoviedb.org/3/tv/popular*' => Http::response(['results' => [$series]]),
        'https://api.themoviedb.org/3/tv/7/season/1*' => Http::response(['episodes' => [
            ['episode_number' => 1, 'name' => 'A chegada', 'air_date' => '2025-01-01', 'still_path' => '/chegada.jpg'],
            ['episode_number' => 2, 'name' => 'A partida', 'air_date' => '2099-01-01'],
        ]]),
        'https://api.themoviedb.org/3/tv/7?append_to_response=*' => Http::response([
            'season/2' => ['episodes' => [['episode_number' => 1, 'name' => 'O retorno', 'air_date' => '2099-01-04']]],
        ]),
        'https://api.themoviedb.org/3/tv/7?*' => Http::response([
            'overview' => 'Sinopse da série em português.',
            'seasons' => [['season_number' => 0, 'episode_count' => 1], ['season_number' => 1, 'episode_count' => 2],
                ['season_number' => 2, 'episode_count' => 1]],
        ]),
        'https://image.tmdb.org/t/p/w780/capa.png' => Http::response(
            file_get_contents(base_path('cine-fixtures/catalog-cover.png')), 200, ['Content-Type' => 'image/png'],
        ),
    ]);

    $client = new TmdbClient('synthetic-application-token');
    $import = app(TmdbImport::class);
    $progress = static function (): void {};
    expect($import->execute($client, 1, 1, false, $progress))->toMatchArray(['created' => 2, 'episodes' => 1]);
    expect(DB::table('titles')->where('legacy_id', 'like', 'tmdb-%')->exists())->toBeFalse();
    expect($import->execute($client, 1, 1, true, $progress))->toMatchArray(['created' => 2, 'episodes' => 1]);
    expect($import->execute($client, 1, 1, true, $progress))->toMatchArray(['created' => 0, 'existing' => 2]);
    expect($import->execute($client, 1, 0, true, $progress, curated: true))
        ->toMatchArray(['film' => 1, 'created' => 1, 'existing' => 1]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/discover/movie')
        && str_contains($request->url(), 'sort_by=popularity.desc') && str_contains($request->url(), 'vote_average.gte=7.5')
        && str_contains($request->url(), 'vote_count.gte=1500'));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer synthetic-application-token')
        && str_contains($request->url(), 'language=pt-BR'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'image.tmdb.org') && $request->hasHeader('Authorization'));
    $movie = DB::table('titles')->where('legacy_id', 'tmdb-movie-7')->first();
    $show = DB::table('titles')->where('legacy_id', 'tmdb-tv-7')->first();
    expect($movie->duration_seconds)->toBe(5700)
        ->and($movie->published_at)->toBeNull()
        ->and($movie->active_art_id)->not->toBeNull()
        ->and($show->published_at)->toBeNull()
        ->and(app(Publication::class)->options($movie)['cover'])->not->toBeNull()
        ->and(app(Publication::class)->options($show)['cover'])->not->toBeNull()
        ->and(DB::table('titles')->where('slug', 'aventura-no-litoral')->value('synopsis'))->toBe('Sinopse editada no painel.');
    $season = DB::table('seasons')->where('title_id', $show->id)->sole();
    $episode = DB::table('episodes')->where('season_id', $season->id)->sole();
    expect($season->published_at)->not->toBeNull()
        ->and($episode->name)->toBe('A chegada')
        ->and($episode->tmdb_still_path)->toBe('/chegada.jpg')
        ->and($episode->published_at)->toBeNull()
        ->and($episode->active_video_id)->toBeNull();

    DB::table('episodes')->where('id', $episode->id)->update(['tmdb_still_path' => null]);
    expect(app(TmdbEpisodeStills::class)->backfill($client, [$show->slug], $progress))->toBe(1)
        ->and(app(TmdbEpisodeStills::class)->backfill($client, [$show->slug], $progress))->toBe(0);
    expect(DB::table('episodes')->where('id', $episode->id)->value('tmdb_still_path'))->toBe('/chegada.jpg');
    expect(TmdbEpisodeStills::path('//example.invalid/chegada.jpg'))->toBeNull();

    $this->get('/title/'.$movie->slug)->assertNotFound();
    $this->get('/title/'.$show->slug)->assertNotFound();
    $this->get('/licencas')->assertOk()->assertSee('This product uses the TMDB API');
});
