@extends('layout')
@section('title', 'Contas editoriais')
@section('content')
    <h1>Contas editoriais</h1>
    <p><a href="{{ route('admin.index') }}">Painel</a></p>
    @include('admin.errors')
    @if (session('invite'))
        <p role="status">Convite individual válido por 24 horas. Entregue somente ao destinatário.</p>
        <p><code>{{ session('invite') }}</code></p>
    @endif
    <form action="{{ route('identity.accounts') }}" method="post" class="editor-form">
        @csrf <h2>Convidar</h2>
        <label>E-mail <input type="email" name="email" required></label>
        <fieldset><legend>Papéis</legend>
            @foreach (\App\Models\User::ROLES as $role)
                <label><input type="checkbox" name="roles[]" value="{{ $role }}"> {{ $role }}</label>
            @endforeach
        </fieldset>
        <button>Gerar convite</button>
    </form>
    @foreach ($users as $account)
        <form class="editor-form" method="post" action="{{ url('/admin/accounts/'.$account->id) }}">
            @csrf <h2>{{ $account->name }} · {{ $account->email }}</h2>
            <label>Estado <select name="active"><option value="1" @selected($account->active)>Ativa</option><option value="0" @selected(!$account->active)>Suspensa</option></select></label>
            <fieldset><legend>Papéis</legend>
                @foreach (\App\Models\User::ROLES as $role)
                    <label><input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $account->roles, true))> {{ $role }}</label>
                @endforeach
            </fieldset>
            @if ($account->id !== auth()->id()) <button>Atualizar acesso</button> @endif
        </form>
    @endforeach
    @if ($users->hasPages())
        <nav aria-label="Paginação" class="controls">
            @if ($users->previousPageUrl()) <a href="{{ $users->previousPageUrl() }}">Anterior</a> @endif
            @if ($users->nextPageUrl()) <a href="{{ $users->nextPageUrl() }}">Próxima</a> @endif
        </nav>
    @endif
@endsection
