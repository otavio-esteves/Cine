@extends('layouts.account')

@section('title', 'Dados do perfil')
@section('account-heading', 'Dados do perfil')

@section('account-content')
    @include('admin.errors')

    <section class="account-card" id="avatar" aria-labelledby="account-avatar-title">
        <h2 id="account-avatar-title">Avatar</h2>
        <p>Escolha a imagem que aparece no seu perfil e no menu do Cine.</p>
        <form class="avatar-form" method="post" action="{{ route('account.avatar.update') }}">
            @csrf
            <fieldset class="avatar-grid">
                <legend class="sr-only">Opções de avatar</legend>
                @foreach (['initials' => 'Inicial do nome', ...\App\Models\User::AVATARS] as $preset => $label)
                    <label class="avatar-option">
                        <input class="sr-only" type="radio" name="avatar" value="{{ $preset }}" @checked(old('avatar', $user->avatar ?? 'initials') === $preset) required>
                        <span class="avatar-option-content">
                            <x-account-avatar :user="$user" :preset="$preset" />
                            <span>{{ $label }}</span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
            <button class="btn primary">Salvar avatar</button>
        </form>
    </section>

    <section class="account-card account-security" aria-labelledby="account-name-title">
        <h2 id="account-name-title">Nome de exibição</h2>
        <p>Este nome aparece na sua área da conta.</p>
        <form class="editor-form" method="post" action="{{ route('account.name.update') }}">
            @csrf
            <label>Nome <input name="name" value="{{ old('name', $user->name) }}" autocomplete="name" maxlength="255" required></label>
            <button class="btn primary">Salvar nome</button>
        </form>
    </section>

    <section class="account-card account-security" aria-labelledby="account-email-title">
        <h2 id="account-email-title">E-mail de acesso</h2>
        <p>O endereço atual continua válido até você confirmar a troca. A confirmação encerra as outras sessões.</p>
        @if (session()->has('identity.email_code.change'))
            <form class="editor-form" method="post" action="{{ route('account.email.confirm') }}">
                @csrf
                @unless ($user->hasEnabledTwoFactorAuthentication())
                    <label>Código enviado ao e-mail atual <input name="previous_code" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required></label>
                @endunless
                <label>Código enviado a {{ session('identity.pending_email') }} <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
                <button class="btn primary">Confirmar novo e-mail</button>
            </form>
        @endif
        <form class="editor-form" method="post" action="{{ route('account.email.update') }}">
            @csrf
            <label>E-mail <input type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" maxlength="255" required></label>
            <label>Senha atual <input type="password" name="current_password" autocomplete="current-password" required></label>
            @if ($user->hasEnabledTwoFactorAuthentication())
                <label>Código do aplicativo autenticador <input name="authenticator_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
            @endif
            <button class="btn {{ session()->has('identity.email_code.change') ? '' : 'primary' }}">Solicitar troca de e-mail</button>
        </form>
    </section>
@endsection
