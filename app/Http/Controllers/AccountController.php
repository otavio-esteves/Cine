<?php

namespace App\Http\Controllers;

use App\Editorial\Audit;
use App\Identity\EmailCode;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

final class AccountController
{
    public function profile(Request $request): View
    {
        return view('account.profile', ['user' => $request->user()]);
    }

    public function details(Request $request): View
    {
        return view('account.details', ['user' => $request->user()]);
    }

    public function playback(Request $request): View
    {
        return view('account.playback', ['user' => $request->user()]);
    }

    public function sessions(Request $request): View
    {
        return view('account.sessions', ['user' => $request->user()]);
    }

    public function updateName(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:255']);
        $this->saveProfile($request, $data, 'identity.name_updated');

        return to_route('account.details')->with('account_status', 'Nome salvo.');
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'avatar' => ['required', 'string', Rule::in(['initials', ...array_keys(User::AVATARS)])],
        ], ['avatar.in' => 'Escolha um dos avatares disponíveis.']);
        $avatar = $data['avatar'] === 'initials' ? null : $data['avatar'];
        $this->saveProfile($request, ['avatar' => $avatar], 'identity.avatar_updated');

        return to_route('account.details')->with('account_status', 'Avatar atualizado.');
    }

    public function updateEmail(Request $request, EmailCode $codes, TwoFactorAuthenticationProvider $authenticator): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'current_password' => 'required|string|max:4096']);
        $destination = Str::lower($data['email']);
        $user = DB::transaction(function () use ($request, $data, $destination, $authenticator): User {
            $user = $this->lockCurrentUser($request);
            $this->checkPassword($data['current_password'], $user);
            if ($user->email === $destination || User::query()->where('email', $destination)->exists()) {
                throw ValidationException::withMessages(['email' => 'Informe um endereço diferente que esteja disponível.']);
            }
            if ($user->hasEnabledTwoFactorAuthentication()) {
                $code = $request->validate(['authenticator_code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']], [
                    'authenticator_code.required' => 'Digite o código do aplicativo autenticador.',
                    'authenticator_code.regex' => 'Digite os seis dígitos do código do autenticador.',
                ])['authenticator_code'];
                $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
                if (! $authenticator->verify($secret, $code)) {
                    throw ValidationException::withMessages(['authenticator_code' => 'Use um código novo e válido do aplicativo autenticador.']);
                }
            }

            return $user;
        });
        $codes->sendChange($request, $user, $destination);
        $request->session()->put('identity.pending_email', $destination);

        return to_route('account.details')->with('account_status', 'Confira os códigos por e-mail para concluir a troca.');
    }

    public function confirmEmail(Request $request, EmailCode $codes): RedirectResponse
    {
        try {
            $user = DB::transaction(function () use ($request, $codes): User {
                $user = $this->lockCurrentUser($request);
                $destination = $codes->consume($request, $user, EmailCode::CHANGE);
                if ($user->usesEmailCode()) {
                    $user->email_code_confirmed_at = now();
                }
                $user->email = $destination;
                $this->rotateAccess($user, 'identity.email_updated');

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Este e-mail já está em uso.']);
        }
        $this->refreshSession($request, $user);

        return to_route('account.details')->with('account_status', 'E-mail alterado. As outras sessões foram encerradas.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:4096',
            'password' => ['required', 'string', 'confirmed', Password::min(14), 'max:72'],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'A senha deve ter no máximo 72 bytes.']);
        }
        $this->changeCredentials($request, $data['current_password'], ['password' => $data['password']], 'identity.password_updated');

        return to_route('identity.security')->with('account_status', 'Senha alterada. As outras sessões foram encerradas.');
    }

    public function revokeSessions(Request $request): RedirectResponse
    {
        try {
            $data = $request->validate(['current_password' => 'required|string|max:4096']);
            $this->changeCredentials($request, $data['current_password'], [], 'identity.sessions_revoked');
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('account.sessions'));
        }

        return to_route('account.sessions')->with('account_status', 'As outras sessões foram encerradas.');
    }

    /** @param array<string, string|null> $fields */
    private function saveProfile(Request $request, array $fields, string $action): void
    {
        $user = DB::transaction(function () use ($request, $fields, $action): User {
            $user = $this->lockCurrentUser($request);
            $user->update($fields);
            Audit::record($user->id, $action, (string) $user->id);

            return $user;
        });
        Auth::setUser($user);
    }

    /** @param array<string, string> $credentials */
    private function changeCredentials(Request $request, string $currentPassword, array $credentials, string $action): void
    {
        $user = DB::transaction(function () use ($request, $currentPassword, $credentials, $action): User {
            $user = $this->lockCurrentUser($request);
            $this->checkPassword($currentPassword, $user);
            $user->fill($credentials);
            $this->rotateAccess($user, $action);

            return $user;
        });

        $this->refreshSession($request, $user);
    }

    private function checkPassword(string $password, User $user): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'A senha atual está incorreta.']);
        }
    }

    private function rotateAccess(User $user, string $action): void
    {
        $user->session_version++;
        $user->setRememberToken(Str::random(60));
        $user->save();
        Audit::record($user->id, $action, (string) $user->id);
    }

    private function refreshSession(Request $request, User $user): void
    {
        Auth::setUser($user);
        $session = $request->session();
        $verified = $user->hasConfirmedSecondFactor()
            && $session->get('identity.mfa') === [$user->id, $session->get('identity.version')];
        $session->regenerate(true);
        $session->forget(['identity.pending_email', 'identity.email_code.'.EmailCode::CHANGE]);
        $session->put('identity.version', $user->session_version);
        if ($verified) {
            $session->put('identity.mfa', [$user->id, $user->session_version]);
        } else {
            $session->forget('identity.mfa');
        }
        $session->passwordConfirmed();
    }

    private function lockCurrentUser(Request $request): User
    {
        $user = User::query()->whereKey($request->user()?->getAuthIdentifier())->lockForUpdate()->firstOrFail();
        abort_unless($user->active && $request->session()->get('identity.version') === $user->session_version, 409);

        return $user;
    }
}
