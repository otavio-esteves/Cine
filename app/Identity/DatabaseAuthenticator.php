<?php

namespace App\Identity;

use Illuminate\Support\Facades\DB;
use Laravel\Fortify\TwoFactorAuthenticationProvider;

final class DatabaseAuthenticator extends TwoFactorAuthenticationProvider
{
    public function verify(mixed $secret, mixed $code): bool
    {
        $code = filter_var($code, FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/\A[0-9]{6}\z/']]);
        if ($code === false) {
            return false;
        }
        if (is_int($window = config('fortify-options.two-factor-authentication.window'))) {
            $this->engine->setWindow($window);
        }

        $step = $this->engine->verifyKeyNewer($secret, $code, 0);
        if ($step === false) {
            return false;
        }

        $authenticator = hash_hmac('sha256', $secret, (string) config('app.key'));
        $consumed = DB::affectingStatement(
            'INSERT INTO authenticator_steps (authenticator, time_step, used_at) VALUES (?, ?, ?)
             ON CONFLICT (authenticator) DO UPDATE SET time_step = EXCLUDED.time_step, used_at = EXCLUDED.used_at
             WHERE authenticator_steps.time_step < EXCLUDED.time_step',
            [$authenticator, $step, now()],
        );

        return $consumed === 1;
    }
}
