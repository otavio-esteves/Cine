@extends('layouts.account')
@section('title', 'Segurança da conta')
@section('account-heading', 'Segurança da conta')
@section('account-content')
    @include('admin.errors')
    @if ($user->usesEmailCode() || (\App\Identity\EmailCode::available() && !$user->hasConfirmedSecondFactor()))
        <section class="account-card account-security" aria-labelledby="account-email-code-title">
            <span class="account-card-icon"><x-icon name="settings" /></span>
            <h2 id="account-email-code-title">Código por e-mail</h2>
            @if ($user->usesEmailCode())
                <p>Ativo. Nos próximos acessos, enviaremos um código para {{ $user->email }} depois de confirmar sua senha.</p>
            @else
                <p>Receba um código de 6 dígitos em {{ $user->email }} para confirmar o endereço.</p>
                @if (session()->has('identity.email_code.enrollment'))
                    <form method="post" action="{{ route('identity.email-confirm') }}" class="editor-form">
                        @csrf
                        <label>Código recebido por e-mail <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
                        <button class="btn primary">Confirmar código</button>
                    </form>
                @endif
                <form method="post" action="{{ route('identity.email-enroll') }}" class="editor-form">
                    @csrf
                    <button class="btn {{ session()->has('identity.email_code.enrollment') ? '' : 'primary' }}">
                        {{ session()->has('identity.email_code.enrollment') ? 'Reenviar código' : 'Enviar código por e-mail' }}
                    </button>
                </form>
            @endif
        </section>
    @endif

    <section class="account-card account-security" aria-labelledby="account-factor-title">
        <span class="account-card-icon"><x-icon name="settings" /></span>
        @if (!$user->two_factor_secret)
            <h2 id="account-factor-title">Aplicativo autenticador</h2>
            <p>Use um aplicativo autenticador como método de verificação em duas etapas.</p>
            <form method="post" action="{{ url('/user/two-factor-authentication') }}">
                @csrf
                <button class="btn primary">Ativar segundo fator</button>
            </form>
        @elseif (!$user->hasEnabledTwoFactorAuthentication())
            <h2 id="account-factor-title">Confirme o segundo fator</h2>
            <p>Cadastre a chave abaixo no seu aplicativo autenticador e informe o código gerado. Depois, entre novamente com o segundo fator.</p>
            <p class="account-secret"><code>{{ decrypt($user->two_factor_secret) }}</code></p>
            <form method="post" action="{{ url('/user/confirmed-two-factor-authentication') }}" class="editor-form">
                @csrf
                <label>Código do autenticador <input name="code" inputmode="numeric" autocomplete="one-time-code" required></label>
                <button class="btn primary">Confirmar segundo fator</button>
            </form>
        @else
            <h2 id="account-factor-title">Códigos de recuperação</h2>
            <p>Guarde os códigos em local seguro. Cada código pode ser usado uma vez.</p>
            <ul class="account-codes">
                @foreach ($user->recoveryCodes() as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
            <form method="post" action="{{ url('/user/two-factor-recovery-codes') }}">
                @csrf
                <button class="btn">Gerar novos códigos</button>
            </form>
        @endif
    </section>

    <section class="account-card account-security" aria-labelledby="account-password-title">
        <h2 id="account-password-title">Alterar senha</h2>
        <p>Escolha uma senha nova com pelo menos 14 caracteres. As outras sessões serão encerradas.</p>
        <form class="editor-form" method="post" action="{{ route('account.password.update') }}">
            @csrf
            <label>Senha atual <input type="password" name="current_password" autocomplete="current-password" required></label>
            <label>Nova senha <input type="password" name="password" autocomplete="new-password" minlength="14" maxlength="72" required></label>
            <label>Confirmar nova senha <input type="password" name="password_confirmation" autocomplete="new-password" required></label>
            <button class="btn primary">Alterar senha</button>
        </form>
    </section>

    <section class="account-card account-security" aria-labelledby="account-sessions-title">
        <h2 id="account-sessions-title">Sessões em outros dispositivos</h2>
        <p>Sua sessão neste navegador continua ativa.</p>
        <form class="editor-form" method="post" action="{{ route('account.sessions.revoke') }}">
            @csrf
            <label>Senha atual <input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="btn">Encerrar outras sessões</button>
        </form>
    </section>
@endsection
