@extends('layouts.editorial')

@section('title', 'Contas editoriais')

@section('content')
    @php
        $roleLabels = ['editor' => 'Editor', 'publisher' => 'Publicador', 'identity' => 'Gestão de contas'];
    @endphp
    @if (session('account_status'))
        <x-account-feedback :message="session('account_status')" />
    @endif

    <div class="editorial-stack">
        <section class="editorial-panel" aria-labelledby="contas-titulo">
            <div class="editorial-section-heading">
                <div class="editorial-section-title">
                    <span class="editorial-icon"><x-icon name="users" /></span>
                    <h1 id="contas-titulo">Contas editoriais</h1>
                </div>
                <a class="btn primary" href="#convite"><x-icon name="plus" /> Novo convite</a>
            </div>
            <div class="editorial-panel-body editorial-stack">
                @foreach ($users as $account)
                    @php
                        $accountErrors = $errors->getBag('editorialAccount'.$account->id);
                        $updated = session('editorial_account_updated') === $account->id;
                        $active = $accountErrors->any() ? (bool) old('active', $account->active) : $account->active;
                        $roles = $accountErrors->any() ? (array) old('roles', []) : $account->roles;
                    @endphp
                    <details class="editorial-disclosure editorial-account" id="conta-{{ $account->id }}" @if ($updated || $accountErrors->any()) open @endif>
                        <summary>
                            <x-account-avatar :user="$account" />
                            <span class="editorial-work-name"><strong>{{ $account->name }}</strong><span>{{ $account->email }}</span></span>
                            <x-editorial-status :label="$account->active ? 'Ativa' : 'Suspensa'" :tone="$account->active ? 'success' : 'danger'" />
                            <x-icon name="down" class="editorial-disclosure-arrow" />
                        </summary>
                        @if ($account->id !== auth()->id())
                            <form class="editorial-form" method="post" action="{{ route('identity.accounts.update', ['id' => $account->id, 'page' => $users->currentPage() > 1 ? $users->currentPage() : null]) }}">
                                @csrf
                                @if ($updated)
                                    <x-account-feedback message="Acesso atualizado." />
                                @endif
                                @include('admin.errors', ['errors' => $accountErrors])
                                <label>Estado <select name="active"><option value="1" @selected($active)>Ativa</option><option value="0" @selected(!$active)>Suspensa</option></select></label>
                                <fieldset class="editorial-roles"><legend>Papéis</legend>
                                    @foreach (\App\Models\User::ROLES as $role)
                                        <label><input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $roles, true))> {{ $roleLabels[$role] }}</label>
                                    @endforeach
                                </fieldset>
                                <button class="btn primary">Atualizar acesso</button>
                            </form>
                        @else
                            <div class="editorial-form">
                                <p><strong>Papéis</strong></p>
                                <p>{{ implode(', ', array_map(fn ($role) => $roleLabels[$role], $account->roles)) }}</p>
                                <p class="editorial-muted">Use outra conta com permissão de gestão para alterar seu acesso.</p>
                            </div>
                        @endif
                    </details>
                @endforeach
            </div>
            @include('admin.pagination', ['paginator' => $users])
        </section>

        <section class="editorial-panel" id="convite" aria-labelledby="convite-titulo">
            <div class="editorial-section-heading">
                <div class="editorial-section-title">
                    <span class="editorial-icon"><x-icon name="plus" /></span>
                    <h2 id="convite-titulo">Convidar pessoa</h2>
                </div>
            </div>
            <form action="{{ route('identity.accounts') }}" method="post" class="editorial-form">
                @csrf
                <label>E-mail <input type="email" name="email" value="{{ old('email') }}" required></label>
                <fieldset class="editorial-roles"><legend>Papéis</legend>
                    @foreach (\App\Models\User::ROLES as $role)
                        <label><input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, (array) old('roles', []), true))> {{ $roleLabels[$role] }}</label>
                    @endforeach
                </fieldset>
                <button class="btn primary">Enviar convite</button>
            </form>
        </section>
        @if ($pendingInvites->isNotEmpty())
            <section class="editorial-panel" aria-labelledby="convites-pendentes">
                <div class="editorial-section-heading">
                    <h2 id="convites-pendentes">Convites pendentes</h2>
                </div>
                <div class="editorial-panel-body editorial-stack">
                    @foreach ($pendingInvites as $invite)
                        <form class="editorial-form" method="post" action="{{ route('identity.invites.revoke', $invite->id) }}">
                            @csrf
                            @method('DELETE')
                            <span>{{ $invite->email }}</span>
                            <button class="btn" aria-label="Revogar convite para {{ $invite->email }}">Revogar convite</button>
                        </form>
                    @endforeach
                    {{ $pendingInvites->links() }}
                </div>
            </section>
        @endif
    </div>
@endsection
