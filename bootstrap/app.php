<?php

use App\Http\Middleware\ContentSecurity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
        $exceptions->report(function (QueryException $error): ?bool {
            if (! app()->environment('production')) {
                return null;
            }
            $requestId = request()->header('X-Request-ID');
            Log::error('Falha em uma operação no banco de dados.', [
                'sqlstate' => $error->errorInfo[0] ?? $error->getCode(),
                'request_id' => is_string($requestId) && preg_match('/\A[a-f0-9]{32}\z/', $requestId) ? $requestId : null,
            ]);

            return false;
        });
        $exceptions->render(function (QueryException $error, Request $request) {
            if (! in_array((string) $error->getCode(), ['57014', '55P03'], true)) {
                return null;
            }

            $message = 'O serviço está temporariamente indisponível. Tente novamente.';
            $headers = ['Retry-After' => '2', 'Cache-Control' => 'private, no-store'];

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503, $headers)
                : response($message, 503, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        });
    })
    ->create();
