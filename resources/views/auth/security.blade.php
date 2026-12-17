@extends('layout')
@section('title', 'Segurança da conta')
@section('content')
    <h1>Segurança da conta</h1>
    @include('admin.errors')
    @if (!auth()->user()->two_factor_secret)
        <form method="post" action="{{ url('/user/two-factor-authentication') }}">@csrf
            <button>Ativar segundo fator</button>
        </form>
    @elseif (!auth()->user()->two_factor_confirmed_at)
        <p>Cadastre esta chave no seu aplicativo autenticador. Depois de confirmar, entre novamente com o segundo fator.</p>
        <p><code>{{ decrypt(auth()->user()->two_factor_secret) }}</code></p>
        <form method="post" action="{{ url('/user/confirmed-two-factor-authentication') }}" class="editor-form">
            @csrf <label>Código do autenticador <input name="code" inputmode="numeric" autocomplete="one-time-code" required></label>
            <button>Confirmar segundo fator</button>
        </form>
    @else
        <h2>Códigos de recuperação</h2>
        <p>Guarde os códigos em local seguro. Cada código pode ser usado uma vez.</p>
        <ul>@foreach (auth()->user()->recoveryCodes() as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
        <form method="post" action="{{ url('/user/two-factor-recovery-codes') }}">@csrf <button>Gerar novos códigos</button></form>
        <p><a href="{{ route('admin.index') }}">Ir para o painel</a></p>
    @endif
    <form method="post" action="{{ route('logout') }}">@csrf <button>Sair</button></form>
@endsection
