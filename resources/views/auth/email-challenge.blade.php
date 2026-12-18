@extends('layouts.sign-in')
@section('title', 'Código por e-mail')
@section('auth-heading', 'Confira seu e-mail')
@section('auth-description', 'Enviamos um código de 6 dígitos. Ele vale por 5 minutos.')
@section('auth-form')
    <form method="post" action="{{ route('identity.email-login') }}" class="editor-form">
        @csrf
        <label>Código recebido por e-mail <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus></label>
        <button class="btn primary">Confirmar código</button>
    </form>
@endsection
@section('auth-note')
    <a href="{{ route('login') }}">Voltar ao login para pedir outro código</a>
@endsection
