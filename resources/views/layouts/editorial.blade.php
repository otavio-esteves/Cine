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
            <a class="header-action" aria-label="Ver catálogo" title="Ver catálogo" href="{{ route('catalog.home') }}"><x-icon name="external" /> <span>Ver catálogo</span></a>
            <a class="header-action header-avatar" href="{{ route('account.profile') }}" aria-label="Minha conta" title="Minha conta">
                <x-account-avatar :user="auth()->user()" />
            </a>
        </nav>
    </header>

    @if (session('status') && request()->routeIs('admin.index', 'admin.title', 'admin.storage'))
        <div class="editorial-toast" data-editorial-toast>
            <span class="editorial-toast-icon"><x-icon name="check" /></span>
            <span role="status" aria-atomic="true">{{ session('status') }}</span>
            <button type="button" aria-label="Fechar notificação"><x-icon name="close" /></button>
        </div>
    @endif

    <div class="editorial-layout">
        <nav class="editorial-sidebar" aria-label="Navegação editorial">
            @can('editorial.cover-preview')
                <a href="{{ route('admin.index') }}" @if (request()->routeIs('admin.*') && !request()->routeIs('admin.storage')) aria-current="{{ request()->routeIs('admin.index') ? 'page' : 'true' }}" @endif>
                    <x-icon name="grid" /> Obras
                </a>
            @endcan
            @can('editorial', 'identity')
                <a href="{{ route('admin.storage') }}" @if (request()->routeIs('admin.storage')) aria-current="page" @endif>
                    <x-icon name="storage" /> Armazenamento
                </a>
                <a href="{{ route('identity.accounts') }}" @if (request()->routeIs('identity.accounts')) aria-current="page" @endif>
                    <x-icon name="users" /> Contas
                </a>
            @endcan
        </nav>

        <main id="principal" class="editorial-main" tabindex="-1">
            @if (session('status') && ! request()->routeIs('admin.index', 'admin.title', 'admin.storage'))
                <x-account-feedback :message="session('status')" />
            @endif
            @section('editorial-errors')
                @include('admin.errors')
            @show
            @yield('content')
        </main>
    </div>
@endsection
