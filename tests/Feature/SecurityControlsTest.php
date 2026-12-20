<?php

use App\Catalog\Catalog;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Monolog\Handler\TestHandler;
use PragmaRX\Google2FA\Google2FA;

uses(DatabaseTransactions::class);

it('valida o formato do e-mail após aplicar o limite do login', function () {
    $this->postJson('/login', ['email' => ['conta@example.invalid'], 'password' => 'senha-sintetica'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('consome o código do autenticador no banco e mantém o uso único ao perder o cache', function () {
    $authenticator = app(TwoFactorAuthenticationProvider::class);
    $secret = $authenticator->generateSecretKey();
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    expect($authenticator->verify($secret, $code))->toBeTrue();
    $this->assertDatabaseCount('authenticator_steps', 1);
    Cache::store('array')->flush();
    expect(app(TwoFactorAuthenticationProvider::class)->verify($secret, $code))->toBeFalse();
});

it('envia o termo de busca ao PostgreSQL como parâmetro separado', function () {
    $this->seed(AuditCatalogSeeder::class);
    $name = "D'Ávila & Companhia";
    $term = Catalog::normalize($name);
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['name' => $name, 'search_name' => $term]);

    DB::enableQueryLog();
    try {
        $this->get('/search?'.http_build_query(['q' => $name]))->assertOk()->assertSee($name);
        $searchQueries = collect(DB::getQueryLog())->filter(fn (array $entry) => in_array($term, $entry['bindings'], true));
        expect($searchQueries)->not->toBeEmpty();
        foreach ($searchQueries as $entry) {
            expect($entry['query'])->toContain('strpos(titles.search_name, ?)')->not->toContain($term);
        }
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

it('responde com 429 ao atingir o limite da busca para o cliente', function () {
    RateLimiter::for('catalog-search', fn (Request $request) => Limit::perMinute(1)->by((string) $request->ip()));

    $this->get('/search?q=orquidea')->assertOk();
    $this->get('/search/suggestions?q=orquidea')->assertTooManyRequests()->assertHeader('Retry-After');
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
        ->get('/search/suggestions?q=orquidea')->assertOk();
});

it('responde com 503 ao atingir o prazo do banco e registra somente dados operacionais', function () {
    $this->app->instance('env', 'production');
    $handler = new TestHandler;
    Log::getLogger()->pushHandler($handler);
    Route::get('/__cine/test-database-deadline', function (): void {
        DB::transaction(function (): void {
            DB::statement("SET LOCAL statement_timeout = '25ms'");
            DB::select('select pg_sleep(?), cast(? as text)', [0.2, 'dado-sintetico-restrito']);
        });
    });
    $requestId = str_repeat('a', 32);

    $this->getJson('/__cine/test-database-deadline', ['X-Request-ID' => $requestId])
        ->assertServiceUnavailable()->assertHeader('Retry-After', '2')->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'O serviço está temporariamente indisponível. Tente novamente.')
        ->assertDontSee('dado-sintetico-restrito');

    $records = $handler->getRecords();
    expect($records)->toHaveCount(1)
        ->and($records[0]->message)->toBe('Falha em uma operação no banco de dados.')
        ->and($records[0]->context)->toBe(['sqlstate' => '57014', 'request_id' => $requestId]);
});

it('carrega somente favoritos solicitados e elegíveis em lotes delimitados', function () {
    $this->seed(AuditCatalogSeeder::class);
    $this->get('/library')->assertOk()->assertDontSee('Estação das Orquídeas');
    $this->postJson('/library/items', ['ids' => ['fixture-estacao']])->assertOk()->assertSee('Estação das Orquídeas')
        ->assertDontSee('Relógio de Papel')->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson('/library/items', ['ids' => array_map(fn (int $id) => 'item-'.$id, range(1, 51))])->assertUnprocessable();
    DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->update(['withdrawn_at' => now()]);
    $this->postJson('/library/items', ['ids' => [AuditCatalogSeeder::FILM]])->assertOk()->assertDontSee('Estação das Orquídeas');
});
