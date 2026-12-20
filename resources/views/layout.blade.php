@php
    $introPage = match (true) {
        request()->routeIs('catalog.home') => 'home',
        request()->routeIs('catalog.tv') => 'tv',
        default => 'other',
    };
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#000000">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Catálogo') · cinne</title>
    <link rel="icon" type="image/svg+xml" href="{{ Vite::asset('resources/images/cinne-icon.svg') }}">
    @if ($introPage !== 'other')
        <link rel="preload" as="image" href="{{ Vite::asset('resources/images/cinne-intro.webp') }}" media="(prefers-reduced-motion: no-preference)">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="@yield('body-class', 'editorial')">
    <template data-catalog-intro="{{ $introPage }}">
        @include('catalog.intro')
    </template>
    @section('shell')
        <a class="skip" href="#principal">Pular para o conteúdo</a>
        <header class="editorial-header">
            @include('catalog.brand')
            <nav aria-label="Navegação principal">
                <a href="{{ route('catalog.home') }}">Catálogo</a>
                <a href="{{ route('catalog.library') }}">Minha lista</a>
                @auth
                    <a class="header-action header-avatar" href="{{ route('account.profile') }}" aria-label="Minha conta" title="Minha conta"><x-account-avatar :user="auth()->user()" /></a>
                @endauth
            </nav>
        </header>
        <main class="editorial-content" id="principal" tabindex="-1">
            @section('editorial-status')
                @if (session('status'))
                    <p role="status">{{ session('status') }}</p>
                @endif
            @show
            @yield('content')
        </main>
    @show
</body>
</html>
