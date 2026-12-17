@extends('layout')
@section('title', 'Segundo fator')
@section('content')
    <h1>Confirme o segundo fator</h1>
    @include('admin.errors')
    <form method="post" action="{{ route('two-factor.login') }}" class="editor-form">
        @csrf
        <label>Código do autenticador <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"></label>
        <label>Ou código de recuperação <input type="text" name="recovery_code" autocomplete="off"></label>
        <button>Confirmar</button>
    </form>
@endsection
