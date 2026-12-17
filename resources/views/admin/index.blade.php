@extends('layout')
@section('title', 'Painel')
@section('content')
    <h1>Painel editorial</h1>
    <div class="controls">
        <a href="{{ route('identity.security') }}">Segurança da conta</a>
        @can('editorial', 'identity') <a href="{{ route('identity.accounts') }}">Contas editoriais</a> @endcan
        <form method="post" action="{{ route('logout') }}">@csrf <button>Sair</button></form>
    </div>
    @include('admin.errors')
    <h2>Obras</h2>
    <ul>@foreach ($titles as $item)<li><a href="{{ route('admin.title', $item->id) }}">{{ $item->name }}</a></li>@endforeach</ul>
    @if ($titles->hasPages())
        <nav class="controls" aria-label="Paginação">
            @if ($titles->previousPageUrl()) <a href="{{ $titles->previousPageUrl() }}">Anterior</a> @endif
            @if ($titles->nextPageUrl()) <a href="{{ $titles->nextPageUrl() }}">Próxima</a> @endif
        </nav>
    @endif
    @can('editorial', 'editor')
        <h2>Criar rascunho</h2>
        <form method="post" action="{{ url('/admin/titles') }}" class="editor-form">
            @csrf @include('admin.fields') <button>Criar rascunho</button>
        </form>
    @endcan
@endsection
