@extends('layout')
@section('title', 'Entrar')
@section('content')
    <h1>Entrar no painel</h1>
    @include('admin.errors')
    <form method="post" action="{{ route('login') }}" class="editor-form">
        @csrf
        <label>E-mail <input name="email" value="{{ old('email') }}" type="email" autocomplete="username" required></label>
        <label>Senha <input name="password" type="password" autocomplete="current-password" required></label>
        <button>Entrar</button>
    </form>
@endsection
