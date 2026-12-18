@extends('layouts.catalog')

@section('title', 'Filmes, séries e curtas')

@section('content')
    <h1 id="page-heading" class="sr-only" tabindex="-1">Catálogo</h1>
    @if ($highlights->isNotEmpty())
        <section class="hero" aria-label="Destaques" aria-roledescription="carrossel" x-data="highlights" @focusin="pauseOnFocus($event)" @visibilitychange.document="syncVisibility">
            @foreach ($highlights as $index => $title)
                <article class="hero-slide" data-slide="{{ $index }}" data-highlight-id="{{ $title->id }}" @if ($index > 0) hidden @endif>
                    <div class="hero-art" aria-hidden="true">
                        <img src="{{ route('catalog.art', $title->active_art_id) }}" alt="" @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                    </div>
                    <div class="hero-copy">
                        <p class="eyebrow"><x-icon name="film" /> {{ $title->type === 'series' ? 'Série em destaque' : 'Filme em destaque' }}</p>
                        <h2 class="hero-heading">{{ $title->name }}</h2>
                        @include('catalog.metadata', ['item' => $title])
                        @if ($title->synopsis !== '') <p class="summary">{{ $title->synopsis }}</p> @endif
                        <div class="actions">
                            @if ($title->type === 'film' && Route::has('watch.title'))
                                <a class="btn primary" href="{{ route('watch.title', $title->slug) }}"><x-icon name="play" /> Assistir agora</a>
                            @endif
                            <a class="btn {{ $title->type !== 'film' || !Route::has('watch.title') ? 'primary' : '' }}" href="{{ route('catalog.title', $title->slug) }}" data-title-link="{{ $title->id }}"><x-icon name="info" /> Detalhes</a>
                            @include('catalog.favorite', ['compact' => true])
                        </div>
                    </div>
                </article>
            @endforeach
            @if ($highlights->count() > 1)
                <div class="hero-selection" role="group" aria-label="Controles dos destaques" hidden data-highlight-controls>
                    <button class="icon" type="button" @click="previous" aria-label="Destaque anterior"><x-icon name="left" /></button>
                    <div class="hero-options">
                        @foreach ($highlights as $title)
                            <button class="hero-choice" type="button" @click="select($event)" @animationend="advance($event)" data-highlight-choice="{{ $title->id }}" aria-label="Mostrar {{ $title->name }}">
                                <span class="hero-progress" aria-hidden="true"></span>
                            </button>
                        @endforeach
                    </div>
                    <button class="icon" type="button" @click="next" aria-label="Próximo destaque"><x-icon name="right" /></button>
                    <button class="icon hero-rotation" type="button" @click="toggle" x-bind:aria-label="rotationLabel"><x-icon name="play" class="rotation-play" /><x-icon name="pause" class="rotation-pause" /></button>
                    <span class="sr-only" role="status" x-text="status"></span>
                </div>
            @endif
        </section>
    @endif

    <div class="catalog home">
        @if ($titles->isEmpty())
            <p class="empty">Nenhum título disponível no momento.</p>
        @else
            <div class="front-shelves">
                @include('catalog.shelf', ['id' => 'results-title', 'label' => 'Destaques do catálogo', 'items' => $titles, 'destination' => route('catalog.browse')])
                @if ($shorts->isNotEmpty())
                    @include('catalog.shelf', ['id' => 'shorts-heading', 'label' => Route::has('watch.title') ? 'Curtas para assistir' : 'Curtas-metragens', 'items' => $shorts, 'destination' => route('catalog.shorts')])
                @endif
            </div>
            @if ($collections->isNotEmpty())
                <section class="collection-strip" aria-labelledby="collections-heading">
                    <div class="shelf-head"><h2 id="collections-heading">Explorar por gênero</h2></div>
                    <div class="collection-grid">
                        @foreach ($collections as $collection)
                            @if ($collection->art_id)
                                <a class="collection" href="{{ route('catalog.browse', ['category' => $collection->slug]) }}">
                                    <img src="{{ route('catalog.art', $collection->art_id) }}" alt="" loading="lazy">
                                    <span class="collection-icon"><x-genre-icon :slug="$collection->slug" :label="$collection->name" /></span><strong>{{ $collection->name }}</strong><x-icon name="right" />
                                </a>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif
            <div class="catalog-end"><a class="btn" href="{{ route('catalog.browse') }}">Explorar catálogo <x-icon name="right" /></a></div>
        @endif
    </div>
@endsection
