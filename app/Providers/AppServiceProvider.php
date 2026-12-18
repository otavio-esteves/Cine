<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        config([
            'database.connections.pgsql.sslmode' => config('cine.pgsql_sslmode'),
            'database.connections.pgsql.sslrootcert' => config('cine.pgsql_sslrootcert'),
        ]);

        RateLimiter::for('catalog-search', fn (Request $request) => $request->routeIs('catalog.search', 'catalog.suggestions') || $request->query->has('q')
            ? Limit::perMinute(90)->by((string) $request->ip())
            : Limit::none());
        foreach (['catalog-highlights' => 90, 'identity-invites' => 10,
            'vod-authorization' => 60, 'vod-webhook' => 120] as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)->by((string) $request->ip()));
        }
        foreach (['vod-upload' => 10, 'identity-settings' => 5, 'identity-email-confirmation' => 5] as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)->by((string) $request->user()?->getAuthIdentifier()));
        }

        if ($this->app->environment('local')) {
            Vite::useHotFile(base_path('vite-local/hot'));
        }
    }
}
