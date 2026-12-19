@extends('layouts.account')

@section('title', 'Sessões da conta')
@section('account-heading', 'Sessões da conta')

@section('account-content')
    <section class="account-card account-security" aria-labelledby="account-sessions-title">
        <h2 id="account-sessions-title">Encerrar outras sessões</h2>
        <p>Os outros navegadores e dispositivos precisarão entrar novamente. Sua sessão neste navegador continua ativa.</p>
        <form class="editor-form" method="post" action="{{ route('account.sessions.revoke') }}">
            @csrf
            <label>Senha atual
                <input type="password" name="current_password" autocomplete="current-password" required
                    @error('current_password') aria-invalid="true" aria-describedby="account-session-password-error" autofocus @enderror>
            </label>
            @error('current_password')
                <p class="account-field-error" id="account-session-password-error" role="alert">{{ $message }}</p>
            @enderror
            <button class="btn primary">Encerrar outras sessões</button>
        </form>
    </section>
@endsection
