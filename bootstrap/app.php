<?php

use App\Http\Middleware\ContentSecurity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo(fn () => route('account.profile'));
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_FOR);
        $middleware->trustHosts(at: function (): array {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST);

            return is_string($host) ? ['^'.preg_quote($host, '/').'$', '^127\\.0\\.0\\.1$'] : ['^127\\.0\\.0\\.1$'];
        }, subdomains: false);
        $middleware->web(append: [ContentSecurity::class]);
        $middleware->validateCsrfTokens(except: ['webhooks/media/local', 'webhooks/media/gateway']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'recovery_code', 'authenticator_code', 'previous_code']);
    })
    ->create();
