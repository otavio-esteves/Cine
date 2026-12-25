@extends('layouts.catalog')

@section('content')
    <div class="account-page">
        <h1 class="account-heading">@yield('account-heading')</h1>
        @php
            $feedback = session('account_status') ?? match (session('status')) {
                \Laravel\Fortify\Fortify::RECOVERY_CODES_GENERATED => 'Novos códigos de recuperação gerados.',
                \Laravel\Fortify\Fortify::TWO_FACTOR_AUTHENTICATION_ENABLED => 'Chave do autenticador gerada. Confirme o código para concluir a configuração.',
                default => null,
            };
        @endphp
        @if ($feedback)
            <x-account-feedback :message="$feedback" />
        @endif

        <nav class="account-sidebar" aria-label="Seções da conta">
            <a href="{{ route('account.profile') }}" @if (request()->routeIs('account.profile')) aria-current="page" @endif>
                <x-icon name="user" /> Visão geral
            </a>
            <a href="{{ route('account.details') }}" @if (request()->routeIs('account.details')) aria-current="page" @endif>
                <x-icon name="order" /> Dados do perfil
            </a>
            <a href="{{ route('account.playback') }}" @if (request()->routeIs('account.playback')) aria-current="page" @endif>
                <x-icon name="play" /> Reprodução
            </a>
            <a href="{{ route('identity.security') }}" @if (request()->routeIs('identity.security')) aria-current="page" @endif>
                <x-icon name="settings" /> Segurança
            </a>
            <a href="{{ route('account.sessions') }}" @if (request()->routeIs('account.sessions')) aria-current="page" @endif>
                <x-icon name="lock" /> Sessões
            </a>
            @if ($user->hasVerifiedSecondFactorSession(request()->session()) && $user->roles !== [])
                <a href="{{ route('admin.index') }}"><x-icon name="film" /> Painel editorial</a>
            @endif
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><x-icon name="arrow" /> Sair da conta</button>
            </form>
        </nav>

        <div class="account-content">
            @yield('account-content')
        </div>
    </div>
@endsection
