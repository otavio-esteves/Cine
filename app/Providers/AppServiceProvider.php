<?php

namespace App\Providers;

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

        if ($this->app->environment('local')) {
            Vite::useHotFile(base_path('vite-local/hot'));
        }
    }
}
