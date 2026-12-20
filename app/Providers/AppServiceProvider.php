<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use PDO;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        config([
            'database.connections.pgsql.sslmode' => config('cine.pgsql_sslmode'),
            'database.connections.pgsql.sslrootcert' => config('cine.pgsql_sslrootcert'),
            'database.connections.pgsql.mask_bindings_in_exception_messages' => true,
        ]);
        foreach (['default', 'cache'] as $connection) {
            config([
                "database.redis.$connection.timeout" => 2.0,
                "database.redis.$connection.read_timeout" => 2.0,
            ]);
        }

        // Reuse local reads within each FPM worker. Writes and transactions keep a separate connection.
        if ($this->app->environment('local') && PHP_SAPI === 'fpm-fcgi') {
            config([
                'database.connections.pgsql.read' => ['options' => [PDO::ATTR_PERSISTENT => true]],
                'database.connections.pgsql.write' => [],
                'database.connections.pgsql.sticky' => true,
            ]);
        }

        RateLimiter::for('catalog-search', fn (Request $request) => $request->routeIs('catalog.search', 'catalog.suggestions') || $request->query->has('q')
            ? Limit::perMinute(90)->by('search:'.$request->ip())
            : Limit::perMinute(240)->by('browse:'.$request->ip()));
        foreach (['catalog-highlights' => 90, 'catalog-art' => 600, 'catalog-library' => 60, 'vod-captions' => 240, 'identity-invites' => 10,
            'vod-authorization' => 60, 'vod-webhook' => 120] as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)->by((string) $request->ip()));
        }
        foreach (['vod-upload' => 10, 'identity-settings' => 5, 'identity-email-confirmation' => 5, 'identity-provisioning' => 10] as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)->by((string) $request->user()?->getAuthIdentifier()));
        }

        if ($this->app->environment('local')) {
            Vite::useHotFile(base_path('vite-local/hot'));
        }
    }
}
