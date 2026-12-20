<?php

namespace App\Http\Controllers;

use App\Editorial\Audit;
use App\Identity\EmailCode;
use App\Mail\EditorialInvite;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class IdentityController
{
    public function security(Request $request): View
    {
        return view('auth.security', ['user' => $request->user()]);
    }

    public function accounts(): View
    {
        Gate::authorize('editorial', 'identity');

        return view('admin.accounts', [
            'users' => User::query()->orderBy('email')->paginate(24),
            'pendingInvites' => $this->pendingInvites()->orderByDesc('id')->simplePaginate(24, ['id', 'email', 'expires_at'], 'convites'),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        if (! EmailCode::smtpAvailable()) {
            throw ValidationException::withMessages(['email' => 'Configure o envio por SMTP para encaminhar convites.']);
        }
        $data = $request->validate(['email' => 'required|email|max:255', 'roles' => 'required|array|min:1|max:5', 'roles.*' => ['distinct', Rule::in(User::ROLES)]]);
        $token = Str::random(64);
        $email = Str::lower($data['email']);
        $actor = (int) $request->user()?->getAuthIdentifier();
        $id = DB::transaction(function () use ($request, $data, $email, $token, $actor): int {
            $manager = User::query()->lockForUpdate()->findOrFail($actor);
            abort_unless($manager->hasVerifiedSecondFactorSession($request->session()), 403);
            Gate::forUser($manager)->authorize('editorial', 'identity');
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'Já existe uma conta com este e-mail.']);
            }
            $id = DB::table('editorial_invites')->insertGetId([
                'email' => $email, 'roles' => json_encode($data['roles'], JSON_THROW_ON_ERROR),
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(24), 'invited_by' => $actor,
            ]);
            Audit::record($actor, 'identity.invited', (string) $id);

            return (int) $id;
        });
        try {
            $url = rtrim((string) config('app.url'), '/').route('identity.join', $token, absolute: false);
            Mail::to($email)->send(new EditorialInvite($url));
        } catch (TransportExceptionInterface) {
            $this->revokeInvite($id, $actor);
            throw ValidationException::withMessages(['email' => 'O envio do convite falhou. Tente novamente.']);
        }

        return to_route('identity.accounts')->with('account_status', 'Convite enviado ao e-mail informado.');
    }

    public function revoke(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        $inviteId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($inviteId === false, 404);
        abort_unless($this->revokeInvite($inviteId, (int) $request->user()?->getAuthIdentifier()), 404);

        return to_route('identity.accounts')->with('account_status', 'Convite revogado.');
    }

    private function revokeInvite(int $id, int $actor): bool
    {
        return DB::transaction(function () use ($id, $actor): bool {
            if ($this->pendingInvites()->where('id', $id)->update(['revoked_at' => now(), 'expires_at' => now()]) !== 1) {
                return false;
            }
            Audit::record($actor, 'identity.invite_revoked', (string) $id);

            return true;
        });
    }

    private function pendingInvites(): Builder
    {
        return DB::table('editorial_invites')->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function join(string $token): View
    {
        abort_unless($this->pendingInvites()->where('token_hash', hash('sha256', $token))->exists(), 404);

        return view('auth.join', compact('token'));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:255', 'password' => ['required', 'string', 'confirmed', Password::min(14), 'max:72']]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'A senha deve ter no máximo 72 bytes.']);
        }
        try {
            DB::transaction(function () use ($token, $data): void {
                $invite = $this->pendingInvites()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
                abort_if($invite === null, 404);
                $user = User::query()->create($data + ['email' => $invite->email, 'roles' => json_decode($invite->roles, true, flags: JSON_THROW_ON_ERROR)]);
                DB::table('editorial_invites')->where('id', $invite->id)->update(['used_at' => now()]);
                Audit::record($user->id, 'identity.invite_consumed', (string) $invite->id);
                Audit::record($user->id, 'identity.joined', (string) $user->id);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Já existe uma conta com o e-mail deste convite.');
        }

        return redirect()->route('login')->with('status', 'Conta criada. Entre para ativar o segundo fator.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        $data = $request->validateWithBag('editorialAccount'.$id, [
            'active' => 'required|boolean', 'roles' => 'array|max:5', 'roles.*' => ['distinct', Rule::in(User::ROLES)],
        ]);
        $actor = (int) $request->user()?->getAuthIdentifier();
        $target = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($target === false, 404);
        abort_if($actor === $target, 422, 'Use outra conta de identidade para alterar esta conta.');
        DB::transaction(function () use ($request, $target, $data, $actor): void {
            $accounts = User::query()->whereKey([$actor, $target])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $manager = $accounts->get($actor);
            $user = $accounts->get($target);
            abort_if($manager === null || $user === null, 404);
            abort_unless($manager->hasVerifiedSecondFactorSession($request->session()), 403);
            Gate::forUser($manager)->authorize('editorial', 'identity');
            $user->fill(['roles' => $data['roles'] ?? [], 'active' => (bool) $data['active'], 'session_version' => $user->session_version + 1]);
            $user->setRememberToken(Str::random(60));
            $user->save();
            if (! $user->active || ! in_array('identity', $user->roles, true)) {
                $this->pendingInvites()->where('invited_by', $user->id)->update(['revoked_at' => now(), 'expires_at' => now()]);
            }
            Audit::record($actor, 'identity.permissions_updated', (string) $target, ['active' => (int) $user->active]);
        });

        $page = $request->integer('page', 1);

        return redirect()->to(route('identity.accounts', $page > 1 ? ['page' => $page] : []).'#conta-'.$id)
            ->with('editorial_account_updated', (int) $id);
    }
}
