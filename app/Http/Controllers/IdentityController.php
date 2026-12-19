<?php

namespace App\Http\Controllers;

use App\Editorial\Audit;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class IdentityController
{
    public function security(Request $request): View
    {
        return view('auth.security', ['user' => $request->user()]);
    }

    public function accounts(): View
    {
        Gate::authorize('editorial', 'identity');

        return view('admin.accounts', ['users' => User::query()->orderBy('email')->paginate(24)]);
    }

    public function invite(Request $request): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        $data = $request->validate(['email' => 'required|email|max:255', 'roles' => 'required|array|min:1|max:5', 'roles.*' => ['distinct', Rule::in(User::ROLES)]]);
        $token = Str::random(64);
        $actor = (int) $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($data, $token, $actor): void {
            $id = DB::table('editorial_invites')->insertGetId([
                'email' => Str::lower($data['email']), 'roles' => json_encode($data['roles'], JSON_THROW_ON_ERROR),
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(24), 'invited_by' => $actor,
            ]);
            Audit::record($actor, 'identity.invited', (string) $id);
        });

        return to_route('identity.accounts')->with('invite', route('identity.join', $token));
    }

    public function join(string $token): View
    {
        abort_unless(DB::table('editorial_invites')->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')->where('expires_at', '>', now())->exists(), 404);

        return view('auth.join', compact('token'));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:255', 'password' => ['required', 'confirmed', Password::min(14)]]);
        DB::transaction(function () use ($token, $data): void {
            $invite = DB::table('editorial_invites')->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_if($invite === null, 404);
            abort_if(User::query()->where('email', $invite->email)->exists(), 409);
            $user = User::query()->create($data + ['email' => $invite->email, 'roles' => json_decode($invite->roles, true, flags: JSON_THROW_ON_ERROR)]);
            DB::table('editorial_invites')->where('id', $invite->id)->update(['used_at' => now()]);
            Audit::record($user->id, 'identity.invite_consumed', (string) $invite->id);
            Audit::record($user->id, 'identity.joined', (string) $user->id);
        });

        return redirect()->route('login')->with('status', 'Conta criada. Entre para ativar o segundo fator.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('editorial', 'identity');
        $data = $request->validateWithBag('editorialAccount'.$id, [
            'active' => 'required|boolean', 'roles' => 'array|max:5', 'roles.*' => ['distinct', Rule::in(User::ROLES)],
        ]);
        $actor = (int) $request->user()?->getAuthIdentifier();
        abort_if((string) $actor === $id, 422, 'Use outra conta de identidade para alterar esta conta.');
        DB::transaction(function () use ($id, $data, $actor): void {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $user->fill(['roles' => $data['roles'] ?? [], 'active' => (bool) $data['active'], 'session_version' => $user->session_version + 1]);
            $user->setRememberToken(Str::random(60));
            $user->save();
            Audit::record($actor, 'identity.permissions_updated', $id, ['active' => (int) $user->active]);
        });

        $page = $request->integer('page', 1);

        return redirect()->to(route('identity.accounts', $page > 1 ? ['page' => $page] : []).'#conta-'.$id)
            ->with('editorial_account_updated', (int) $id);
    }
}
