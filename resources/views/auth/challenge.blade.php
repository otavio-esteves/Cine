@extends('layouts.sign-in')
@section('title', 'Segundo fator')
@section('auth-heading', 'Confirme o segundo fator')
@section('auth-description', 'Use o código do aplicativo autenticador ou um dos seus códigos de recuperação.')
@section('auth-form')
    <form method="post" action="{{ route('two-factor.login') }}" class="editor-form">
        @csrf
        <label>Código do autenticador <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"></label>
        <label>Ou código de recuperação <input type="text" name="recovery_code" autocomplete="off"></label>
        <button class="btn primary">Confirmar</button>
    </form>
@endsection
