<?php

namespace App\Http\Controllers;

use App\Editorial\Audit;
use App\Identity\EmailCode;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Symfony\Component\HttpFoundation\Response;

final class EmailCodeController
{
    public function sendEnrollment(Request $request, EmailCode $codes): RedirectResponse
    {
        $codes->send($request, $this->enrollingUser($request), EmailCode::ENROLLMENT);

        return to_route('identity.security')->with('account_status', 'Código enviado por e-mail.');
    }

    public function confirmEnrollment(Request $request, EmailCode $codes): RedirectResponse
    {
        $current = $this->enrollingUser($request);
        $user = DB::transaction(function () use ($request, $codes, $current): User {
            $user = User::query()->lockForUpdate()->findOrFail($current->id);
            abort_unless($user->active && ! $user->hasConfirmedSecondFactor()
                && $user->session_version === $current->session_version, 409);
            $codes->consume($request, $user, EmailCode::ENROLLMENT);
            $user->email_code_confirmed_at = now();
            $user->session_version++;
            $user->setRememberToken(Str::random(60));
            $user->save();
            Audit::record($user->id, 'identity.email_code_enabled', (string) $user->id);

            return $user;
        });

        Auth::setUser($user);
        $request->session()->regenerate(true);
        $request->session()->put('identity.version', $user->session_version);
        ValidTwoFactorAuthenticationCodeProvided::dispatch($user);

        return to_route('identity.security')->with('account_status', 'Código por e-mail ativado.');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pendingUser($request) === null
            ? to_route('login')
            : view('auth.email-challenge');
    }

    public function login(Request $request, EmailCode $codes): Response
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return to_route('login');
        }

        $codes->consume($request, $user, EmailCode::LOGIN);
        $pending = $request->session()->pull('identity.email_login');
        ValidTwoFactorAuthenticationCodeProvided::dispatch($user);
        Auth::login($user, $pending['remember']);
        $request->session()->regenerate(true);

        if (! $request->wantsJson() && $user->roles !== []) {
            return redirect()->intended(route('admin.index'));
        }

        return app(TwoFactorLoginResponse::class)->toResponse($request);
    }

    private function enrollingUser(Request $request): User
    {
        abort_unless(EmailCode::available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && ! $user->hasConfirmedSecondFactor(), 409);

        return $user;
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('identity.email_login.id');
        if (! EmailCode::available() || ! is_int($id)) {
            return null;
        }

        $user = User::query()->where('active', true)->find($id);

        return $user?->usesEmailCode() ? $user : null;
    }
}
