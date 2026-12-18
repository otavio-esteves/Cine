@extends('layout')

@section('body-class', 'editorial-shell')

@section('shell')
    <a class="skip" href="#principal">Pular para o conteúdo</a>
    <header class="editorial-topbar">
        <div class="editorial-topbar-brand">
            @include('catalog.brand')
            <span>Editorial</span>
        </div>
        <nav class="editorial-topbar-actions" aria-label="Acesso rápido">
            <a class="header-action" href="{{ route('catalog.home') }}"><x-icon name="external" /> <span>Ver catálogo</span></a>
            <a class="header-action header-avatar" href="{{ route('account.profile') }}" aria-label="Minha conta" title="Minha conta">
                <x-account-avatar :user="auth()->user()" />
            </a>
        </nav>
    </header>

    <div class="editorial-layout">
        <nav class="editorial-sidebar" aria-label="Navegação editorial">
            <a href="{{ route('admin.index') }}" @if (request()->routeIs('admin.*')) aria-current="{{ request()->routeIs('admin.index') ? 'page' : 'true' }}" @endif>
                <x-icon name="grid" /> Obras
            </a>
            @can('editorial', 'identity')
                <a href="{{ route('identity.accounts') }}" @if (request()->routeIs('identity.accounts')) aria-current="page" @endif>
                    <x-icon name="users" /> Contas
                </a>
            @endcan
            <a href="{{ route('identity.security') }}"><x-icon name="settings" /> Segurança</a>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><x-icon name="logout" /> Sair</button>
            </form>
        </nav>

        <main id="principal" class="editorial-main" tabindex="-1">
            @yield('editorial-heading')
            @if (session('status'))
                <x-account-feedback :message="session('status')" />
            @endif
            @section('editorial-errors')
                @include('admin.errors')
            @show
            @yield('content')
        </main>
    </div>
@endsection
