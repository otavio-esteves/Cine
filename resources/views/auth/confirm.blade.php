@extends('layout')
@section('title', 'Confirmar senha')
@section('content')
    <h1>Confirme sua senha</h1>
    @include('admin.errors')
    <form method="post" action="{{ route('password.confirm') }}" class="editor-form">
        @csrf
        <label>Senha <input name="password" type="password" autocomplete="current-password" required></label>
        <button>Confirmar</button>
    </form>
@endsection
