@extends('layouts.sign-in')
@section('title', 'Confirmar senha')
@section('auth-heading', 'Confirme sua senha')
@section('auth-description', 'Digite sua senha atual para continuar às configurações de segurança.')
@section('auth-form')
    <form method="post" action="{{ route('password.confirm') }}" class="editor-form">
        @csrf
        <label>Senha <input name="password" type="password" autocomplete="current-password" required></label>
        <button class="btn primary">Confirmar</button>
    </form>
@endsection
