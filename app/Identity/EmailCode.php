<?php

namespace App\Identity;

use App\Mail\EmailChangeNotice;
use App\Mail\SignInCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class EmailCode
{
    public const LOGIN = 'login';

    public const ENROLLMENT = 'enrollment';

    public const CHANGE = 'change';

    public static function available(): bool
    {
        return config('cine.email_code_login_required') && config('cine.email_code_enabled') && self::smtpAvailable();
    }

    public static function smtpAvailable(): bool
    {
        return config('mail.default') === 'smtp';
    }

    public function send(Request $request, User $user, string $purpose): void
    {
        if (! self::available()) {
            throw ValidationException::withMessages(['code' => 'O envio de códigos por e-mail está indisponível.']);
        }

        $this->issue($request, $user, $purpose, $user->email);
    }

    public function sendChange(Request $request, User $user, string $destination): void
    {
        if (! self::smtpAvailable()) {
            throw ValidationException::withMessages(['email' => 'A troca de e-mail está indisponível. O envio de mensagens precisa estar configurado.']);
        }

        $this->issue($request, $user, self::CHANGE, $destination);
    }

    private function issue(Request $request, User $user, string $purpose, string $destination): void
    {
        $key = $this->cacheKey($user, $purpose);
        if (! Cache::add($key.':cooldown', true, 60)) {
            throw ValidationException::withMessages(['code' => 'Aguarde um minuto antes de solicitar outro código.']);
        }

        $code = sprintf('%06d', random_int(0, 999999));
        $previousCode = $purpose === self::CHANGE && ! $user->hasEnabledTwoFactorAuthentication()
            ? sprintf('%06d', random_int(0, 999999)) : null;
        $nonce = bin2hex(random_bytes(24));
        $expires = now()->addMinutes(5);

        $pending = [
            'nonce' => $nonce,
            'hash' => $this->digest($nonce, $code),
            'previous_hash' => $previousCode === null ? null : $this->digest($nonce.':previous', $previousCode),
            'destination' => $destination,
            'version' => $user->session_version,
            'expires' => $expires->timestamp,
            'tries' => 0,
        ];
        Cache::lock($key.':lock', 5)->block(2, fn () => Cache::put($key, $pending, $expires));

        try {
            if ($purpose === self::CHANGE) {
                Mail::to($user->email)->send(new EmailChangeNotice($previousCode));
            }
            Mail::to($destination)->send(new SignInCode($code, $purpose === self::CHANGE));
        } catch (TransportExceptionInterface) {
            throw ValidationException::withMessages(['code' => 'Não foi possível enviar o código. Tente novamente em um minuto.']);
        }

        $request->session()->put('identity.email_code.'.$purpose, $nonce);
    }

    public function consume(Request $request, User $user, string $purpose): string
    {
        $rule = ['required', 'string', 'regex:/\A[0-9]{6}\z/'];
        $rules = ['code' => $rule];
        if ($purpose === self::CHANGE && ! $user->hasEnabledTwoFactorAuthentication()) {
            $rules['previous_code'] = $rule;
        }
        $data = $request->validate($rules, [
            'code.required' => 'Digite o código recebido por e-mail.',
            'code.regex' => 'Digite os seis dígitos do código.',
            'previous_code.required' => 'Digite o código recebido no endereço atual.',
            'previous_code.regex' => 'Digite os seis dígitos do código enviado ao endereço atual.',
        ]);
        $nonce = $request->session()->get('identity.email_code.'.$purpose);
        $key = $this->cacheKey($user, $purpose);

        $destination = is_string($nonce) ? Cache::lock($key.':lock', 5)->get(function () use ($key, $nonce, $data, $user): ?string {
            $pending = Cache::get($key);
            if ($pending === null || $pending['nonce'] !== $nonce || $pending['version'] !== $user->session_version
                || $pending['expires'] <= now()->timestamp) {
                return null;
            }
            $previousHash = $pending['previous_hash'] ?? null;
            $matches = hash_equals($pending['hash'], $this->digest($nonce, $data['code']))
                && ($previousHash === null || hash_equals($previousHash, $this->digest($nonce.':previous', $data['previous_code'] ?? '')));
            if ($matches || ++$pending['tries'] >= 5) {
                Cache::forget($key);
            } else {
                Cache::put($key, $pending, now()->setTimestamp($pending['expires']));
            }

            return $matches ? ($pending['destination'] ?? $user->email) : null;
        }) : null;

        if (! is_string($destination)) {
            throw ValidationException::withMessages(['code' => 'Código incorreto ou expirado. Confira seu e-mail ou solicite outro código.']);
        }

        $request->session()->forget('identity.email_code.'.$purpose);

        return $destination;
    }

    private function cacheKey(User $user, string $purpose): string
    {
        return 'identity:email-code:'.$purpose.':'.$user->id;
    }

    private function digest(string $nonce, string $code): string
    {
        return hash_hmac('sha256', $nonce.':'.$code, (string) config('app.key'));
    }
}
