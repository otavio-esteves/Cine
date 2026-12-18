@extends('layout')

@section('body-class', 'catalog-shell')

@section('shell')
    @php
        $accountUser = auth()->user();
        $accountUrl = route($accountUser ? 'account.profile' : 'login');
        $accountLabel = $accountUser ? 'Minha conta' : 'Entrar';
        $onAccountPage = request()->routeIs('account.*', 'identity.security');
        $showEditorial = $accountUser?->active
            && $accountUser->roles !== []
            && $accountUser->hasConfirmedSecondFactor()
            && session('identity.version') === $accountUser->session_version
            && session('identity.mfa') === [$accountUser->id, $accountUser->session_version];
    @endphp
    <a class="skip" href="#principal">Pular para o conteúdo</a>
    <header class="site-header" data-site-header>
        @include('catalog.brand')
        <nav class="nav" aria-label="Catálogo">
            @foreach (['home' => 'Início', 'films' => 'Filmes', 'series' => 'Séries', 'shorts' => 'Curtas', 'browse' => 'Explorar'] as $key => $label)
                <a @class(['nav-desktop' => in_array($key, ['home', 'browse'], true)]) href="{{ route('catalog.'.$key) }}"
                    @if (request()->routeIs('catalog.'.$key)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="header-tools">
            <a class="header-action header-search" href="{{ route('catalog.search') }}" data-open-search aria-label="Buscar" aria-haspopup="dialog">
                <x-icon name="search" /><span>Buscar</span>
            </a>
            <a class="header-action" href="{{ route('catalog.library') }}" aria-label="Minha lista" @if (request()->routeIs('catalog.library')) aria-current="page" @endif>
                <x-icon name="bookmark" /><span>Minha lista</span>
            </a>
            @if ($showEditorial)
                <a class="header-action header-editorial" href="{{ route('admin.index') }}" aria-label="Painel editorial" title="Painel editorial">
                    <x-icon name="film" /><span>Painel editorial</span>
                </a>
            @endif
            <a @class(['header-action', 'header-account', $accountUser ? 'header-avatar' : 'header-sign-in']) href="{{ $accountUrl }}" aria-label="{{ $accountLabel }}" title="{{ $accountLabel }}" @if ($onAccountPage) aria-current="true" @endif>
                @if ($accountUser)
                    <x-account-avatar :user="$accountUser" />
                @else
                    <span>{{ $accountLabel }}</span>
                @endif
            </a>
        </div>
    </header>

    <main id="principal" tabindex="-1">@yield('content')</main>

    <footer class="footer">
        @include('catalog.brand')
        <a class="text-button" href="{{ route('catalog.licenses') }}">Fontes e licenças</a>
    </footer>

    <nav @class(['mobile-nav', 'mobile-nav-editorial' => $showEditorial]) aria-label="Navegação principal">
        <a href="{{ route('catalog.home') }}" @if (request()->routeIs('catalog.home')) aria-current="page" @endif><x-icon name="home" /><span>Início</span></a>
        <a href="{{ route('catalog.browse') }}" @if (request()->routeIs('catalog.browse', 'catalog.films', 'catalog.series', 'catalog.shorts')) aria-current="page" @endif><x-icon name="grid" /><span>Explorar</span></a>
        <a href="{{ route('catalog.search') }}" data-open-search aria-haspopup="dialog" @if (request()->routeIs('catalog.search')) aria-current="page" @endif><x-icon name="search" /><span>Buscar</span></a>
        <a href="{{ route('catalog.library') }}" @if (request()->routeIs('catalog.library')) aria-current="page" @endif><x-icon name="bookmark" /><span>Minha lista</span></a>
        @if ($showEditorial)
            <a class="mobile-editorial" href="{{ route('admin.index') }}" aria-label="Painel editorial"><x-icon name="film" /><span>Editorial</span></a>
        @endif
        <a @class(['header-sign-in' => $accountUser === null]) href="{{ $accountUrl }}" aria-label="{{ $accountLabel }}" @if ($onAccountPage) aria-current="true" @endif>
            @if ($accountUser)
                <x-account-avatar :user="$accountUser" />
            @else
                <x-icon name="user" />
                <span>{{ $accountLabel }}</span>
            @endif
        </a>
    </nav>

    <dialog class="search-dialog" aria-labelledby="search-title" data-search-dialog data-suggestions="{{ route('catalog.suggestions') }}">
        <header class="search-head">
            <form class="search-toolbar search-content" action="{{ route('catalog.search') }}" method="get" role="search">
                <h2 id="search-title" class="sr-only">Buscar no cinne</h2>
                <label class="search-field">
                    <x-icon name="search" class="search-icon" />
                    <input name="q" type="search" autocomplete="off" placeholder="Buscar títulos" aria-label="Buscar no catálogo" value="{{ $term ?? '' }}" maxlength="100" autofocus>
                </label>
                <button class="icon" type="button" aria-label="Fechar busca" data-close-search><x-icon name="close" /></button>
            </form>
        </header>
        <div class="search-results search-content" data-search-results aria-live="polite"></div>
    </dialog>
@endsection
