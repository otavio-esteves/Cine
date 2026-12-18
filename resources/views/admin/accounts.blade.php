@extends('layouts.editorial')

@section('title', 'Contas editoriais')

@section('editorial-heading')
    <header class="editorial-feature">
        <div class="editorial-feature-copy">
            <h1>Contas editoriais</h1>
            <p>Convide pessoas e defina as permissões de acesso ao painel.</p>
        </div>
        <a class="btn primary" href="#convite"><x-icon name="plus" /> Novo convite</a>
    </header>
@endsection

@section('content')
    @php($roleLabels = ['editor' => 'Editor', 'publisher' => 'Publicador', 'identity' => 'Gestão de contas'])
    @if (session('invite'))
        <div class="account-feedback" role="status" tabindex="-1" data-account-feedback>
            <x-icon name="check" />
            <div>
                <p>Convite individual válido por 24 horas. Entregue somente ao destinatário.</p>
                <code>{{ session('invite') }}</code>
            </div>
        </div>
    @endif

    <div class="editorial-stack">
        <section class="editorial-panel" aria-labelledby="contas-titulo">
            <div class="editorial-section-heading">
                <div class="editorial-section-title">
                    <span class="editorial-icon"><x-icon name="users" /></span>
                    <h2 id="contas-titulo">Contas cadastradas</h2>
                </div>
            </div>
            <div class="editorial-panel-body editorial-stack">
                @foreach ($users as $account)
                    <details class="editorial-disclosure editorial-account">
                        <summary>
                            <x-account-avatar :user="$account" />
                            <span class="editorial-work-name"><strong>{{ $account->name }}</strong><span>{{ $account->email }}</span></span>
                            <x-editorial-status :label="$account->active ? 'Ativa' : 'Suspensa'" :tone="$account->active ? 'success' : 'danger'" />
                            <x-icon name="down" class="editorial-disclosure-arrow" />
                        </summary>
                        @if ($account->id !== auth()->id())
                            <form class="editorial-form" method="post" action="{{ url('/admin/accounts/'.$account->id) }}">
                                @csrf
                                <label>Estado <select name="active"><option value="1" @selected($account->active)>Ativa</option><option value="0" @selected(!$account->active)>Suspensa</option></select></label>
                                <fieldset class="editorial-roles"><legend>Papéis</legend>
                                    @foreach (\App\Models\User::ROLES as $role)
                                        <label><input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $account->roles, true))> {{ $roleLabels[$role] }}</label>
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
                <button class="btn primary">Gerar convite</button>
            </form>
        </section>
    </div>
@endsection
