<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class ActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $session = $request->session();
        if ($user instanceof User && (
            ! $user->active || $session->get('identity.version') !== $user->session_version
            || ($user->two_factor_confirmed_at !== null && $session->get('identity.mfa') !== [$user->id, $user->session_version])
        )) {
            Auth::logout();
            $session->invalidate();
            $session->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
