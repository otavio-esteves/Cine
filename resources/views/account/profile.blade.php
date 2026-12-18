@extends('layouts.account')

@section('title', 'Minha conta')
@section('account-heading', 'Minha conta')

@section('account-content')
    <section class="account-profile" aria-labelledby="account-profile-title">
        <a class="account-avatar-link" href="{{ route('account.details') }}#avatar" aria-label="Alterar avatar"><x-account-avatar :user="$user" class="account-avatar" /></a>
        <div class="account-profile-details">
            <h2 id="account-profile-title">{{ $user->name }}</h2>
            <p>{{ $user->email }}</p>
        </div>
        <a class="btn account-profile-action" href="{{ route('account.details') }}">Editar perfil</a>
    </section>

    <div class="account-grid account-overview">
        <section class="account-card" aria-labelledby="account-library-title">
            <span class="account-card-icon"><x-icon name="bookmark" /></span>
            <h2 id="account-library-title">Minha lista</h2>
            <p>Veja os favoritos e gerencie os dados salvos neste navegador.</p>
            <a class="account-card-link" href="{{ route('catalog.library') }}">Abrir minha lista <x-icon name="right" /></a>
        </section>

        <section class="account-card" aria-labelledby="account-playback-title">
            <span class="account-card-icon"><x-icon name="play" /></span>
            <h2 id="account-playback-title">Reprodução</h2>
            <p>Ajuste as legendas, a retomada de vídeos e a rotação dos destaques.</p>
            <a class="account-card-link" href="{{ route('account.playback') }}">Editar preferências <x-icon name="right" /></a>
        </section>

        <section class="account-card" aria-labelledby="account-security-title">
            <span class="account-card-icon"><x-icon name="settings" /></span>
            <h2 id="account-security-title">Segurança da conta</h2>
            @if ($user->hasConfirmedSecondFactor())
                <p>Verificação em duas etapas ativa. Gerencie seus métodos de acesso e sessões.</p>
                <a class="account-card-link" href="{{ route('identity.security') }}">Gerenciar segurança <x-icon name="right" /></a>
            @else
                <p>Proteja a conta com uma etapa adicional de verificação.</p>
                <a class="account-card-link" href="{{ route('identity.security') }}">Configurar segundo fator <x-icon name="right" /></a>
            @endif
        </section>
    </div>
@endsection
