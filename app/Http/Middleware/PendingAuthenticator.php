<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class PendingAuthenticator
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('two-factor.login', 'two-factor.login.store') || $request->user() !== null) {
            return $next($request);
        }

        if ($request->isMethod('POST')) {
            return DB::transaction(fn () => $this->validateChallenge($request, $next, true));
        }

        return $this->validateChallenge($request, $next, false);
    }

    private function validateChallenge(Request $request, Closure $next, bool $lock): Response
    {
        $session = $request->session();
        $pending = $session->get('identity.totp', []);
        $id = $session->get('login.id');
        if (is_int($id) && ($pending['id'] ?? null) === $id && is_int($pending['version'] ?? null)
            && ($pending['expires'] ?? 0) > now()->timestamp) {
            $user = User::query()->whereKey($id)->where('active', true)
                ->where('session_version', $pending['version'])->when($lock, fn ($query) => $query->lockForUpdate())->first();
            if ($user?->hasEnabledTwoFactorAuthentication()) {
                $response = $next($request);
                if ($session->missing('login.id')) {
                    $session->forget('identity.totp');
                }

                return $response;
            }
        }

        $session->forget(['login.id', 'login.remember', 'identity.totp']);

        return $request->expectsJson()
            ? response()->json(['message' => 'Inicie o login novamente.'], 422)
            : to_route('login')->withErrors(['email' => 'A confirmação expirou. Inicie o login novamente.']);
    }
}
