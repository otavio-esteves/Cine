<?php

namespace App\Identity;

use App\Models\User;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

final class RedirectToSecondFactor extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);
        $request->session()->forget(['login.id', 'login.remember', 'identity.totp', 'identity.email_login', 'identity.email_code', 'identity.mfa']);

        if ($user instanceof User && $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->regenerate(true);
            $request->session()->put('identity.totp', [
                'id' => $user->id, 'version' => $user->session_version, 'expires' => now()->addMinutes(5)->timestamp,
            ]);

            return $this->twoFactorChallengeResponse($request, $user);
        }
        if ($user instanceof User && $user->requiresEmailCodeAtLogin()) {
            $request->session()->regenerate(true);
            app(EmailCode::class)->send($request, $user, EmailCode::LOGIN);
            $request->session()->put('identity.email_login', ['id' => $user->id, 'remember' => $request->boolean('remember')]);

            return $request->wantsJson()
                ? response()->json(['two_factor' => true, 'challenge' => route('identity.email-challenge')])
                : to_route('identity.email-challenge');
        }

        return $next($request);
    }
}
