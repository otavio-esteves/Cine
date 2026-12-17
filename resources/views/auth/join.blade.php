@extends('layout')
@section('title', 'Aceitar convite')
@section('content')
    <h1>Aceitar convite editorial</h1>
    @include('admin.errors')
    <form method="post" action="{{ route('identity.join', $token) }}" class="editor-form">
        @csrf
        <label>Nome <input name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name"></label>
        <label>Senha <input type="password" name="password" required minlength="14" autocomplete="new-password"></label>
        <label>Confirme a senha <input type="password" name="password_confirmation" required minlength="14" autocomplete="new-password"></label>
        <button>Criar conta</button>
    </form>
@endsection
