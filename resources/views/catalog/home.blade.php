@extends('layouts.catalog')

@section('title', 'Filmes, séries e curtas')

@section('content')
    <h1 id="page-heading" class="sr-only" tabindex="-1">Catálogo</h1>
    @if ($highlights->isNotEmpty())
        <section class="hero" aria-label="Destaques" aria-roledescription="carrossel" x-data="highlights" @focusin="pauseOnFocus($event)" @visibilitychange.document="syncVisibility">
            @foreach ($highlights as $index => $title)
                <article class="hero-slide" data-slide="{{ $index }}" data-highlight-id="{{ $title->id }}" @if ($index > 0) hidden @endif>
                    <div class="hero-art" aria-hidden="true">
                        @if ($title->active_art_id)
                            <img src="{{ route('catalog.art', $title->active_art_id) }}" alt="" @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                        @endif
                    </div>
                    <div class="hero-copy">
                        @php($canWatch = $playableFilms->has($title->id) && Route::has('watch.title'))
                        <p class="eyebrow"><x-icon name="film" /> {{ $title->type === 'series' ? 'Série em destaque' : 'Filme em destaque' }}</p>
                        <h2 class="hero-heading">{{ $title->name }}</h2>
                        @include('catalog.metadata', ['item' => $title])
                        @if ($title->synopsis !== '') <p class="summary">{{ $title->synopsis }}</p> @endif
                        <div class="actions">
                            @if ($canWatch)
                                <a class="btn primary" href="{{ route('watch.title', $title->slug) }}"><x-icon name="play" /> Assistir agora</a>
                            @endif
                            <a class="btn {{ $canWatch ? '' : 'primary' }}" href="{{ route('catalog.title', $title->slug) }}" data-title-link="{{ $title->id }}"><x-icon name="info" /> Detalhes</a>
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
        @if ($timeline['rows'] === [])
            <p class="empty">Nenhum título disponível no momento.</p>
        @else
            @include('catalog.timeline-items')
            <p class="catalog-page-status" role="status" data-page-status hidden></p>
            <div class="catalog-end" data-page-fallback><a class="btn" href="{{ route('catalog.browse') }}">Explorar catálogo <x-icon name="right" /></a></div>
        @endif
    </div>
@endsection
