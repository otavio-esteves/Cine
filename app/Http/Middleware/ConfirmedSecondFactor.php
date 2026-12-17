<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ConfirmedSecondFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->two_factor_confirmed_at === null || $user->two_factor_secret === null) {
            return redirect()->route('identity.security');
        }
        abort_if($user->roles === [], 403);

        return $next($request);
    }
}
