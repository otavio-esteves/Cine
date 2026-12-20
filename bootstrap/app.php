<?php

use App\Http\Controllers\VodController;
use App\Http\Middleware\ContentSecurity;
use App\Vod\VodGateway;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app(VodGateway::class)->enabled()) {
                Route::get('/__cine/vod/allowed/{version}', [VodController::class, 'allowed'])
                    ->whereUuid('version')->middleware(ContentSecurity::class);
            }
        },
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
        $requestId = static function (): ?string {
            $id = request()->header('X-Request-ID');

            return is_string($id) && preg_match('/\A[a-f0-9]{32}\z/', $id) ? $id : null;
        };
        $exceptions->report(function (QueryException $error) use ($requestId): ?bool {
            if (! app()->environment('production')) {
                return null;
            }
            Log::error('Falha em uma operação no banco de dados.', [
                'sqlstate' => $error->errorInfo[0] ?? $error->getCode(),
                'request_id' => $requestId(),
            ]);

            return false;
        });
        $exceptions->report(function (RedisException $error) use ($requestId): bool {
            Log::error('Falha em uma operação no Redis.', ['request_id' => $requestId()]);

            return false;
        });
        $unavailable = static function (Request $request): Response {
            $message = 'O serviço está temporariamente indisponível. Tente novamente.';
            $headers = ['Retry-After' => '2', 'Cache-Control' => 'private, no-store'];

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503, $headers)
                : response($message, 503, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        };
        $exceptions->render(function (QueryException $error, Request $request) use ($unavailable): ?Response {
            $state = (string) $error->getCode();

            return str_starts_with($state, '08') || in_array($state, ['57014', '55P03', '57P01', '57P03'], true)
                ? $unavailable($request) : null;
        });
        $exceptions->render(fn (RedisException $error, Request $request): Response => $unavailable($request));
    })
    ->create();
