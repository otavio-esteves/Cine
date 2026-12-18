@extends('layouts.sign-in')
@section('title', 'Entrar')
@section('auth-heading', 'Entrar no painel')
@section('auth-description', 'Acesse sua conta e as ferramentas editoriais disponíveis para o seu perfil.')
@section('auth-form')
    <form method="post" action="{{ route('login') }}" class="editor-form">
        @csrf
        <label>E-mail <input name="email" value="{{ old('email') }}" type="email" autocomplete="username" required></label>
        <label>Senha <input name="password" type="password" autocomplete="current-password" required></label>
        <button class="btn primary">Entrar</button>
    </form>
@endsection
@section('auth-note')
    <x-icon name="info" />
    <p>Se a verificação em duas etapas estiver ativa, o código será solicitado depois da senha.</p>
@endsection
