@extends('layouts.catalog')

@section('title', $title->name)

@section('content')
    <article class="title-page">
        <section class="title-stage" aria-labelledby="page-heading">
            <div class="title-art" aria-hidden="true"><img src="{{ route('catalog.art', $title->active_art_id) }}" alt="" fetchpriority="high"></div>
            <div class="title-inner">
                <a class="btn title-back" href="{{ route('catalog.browse') }}" data-title-back><x-icon name="arrow" /> Voltar</a>
                <div class="title-copy">
                    <p class="eyebrow"><x-icon name="film" /> {{ $title->type === 'series' ? 'Série' : 'Filme' }}</p>
                    <h1 id="page-heading" tabindex="-1">{{ $title->name }}</h1>
                    @include('catalog.metadata', ['item' => $title, 'genres' => $categories])
                    @if ($title->synopsis !== '') <p class="summary">{{ $title->synopsis }}</p> @endif
                    <div class="actions">
                        @if ($title->type === 'film' && Route::has('watch.title'))
                            <a class="btn primary" href="{{ route('watch.title', $title->slug) }}"><x-icon name="play" /> Assistir agora</a>
                        @endif
                        @include('catalog.favorite')
                        @if (auth()->user()?->hasVerifiedSecondFactorSession(request()->session()) && Gate::allows('editorial', 'editor'))
                            <a class="btn" href="{{ route('admin.title', $title->id) }}#ficha"><x-icon name="edit" /> Editar obra</a>
                        @endif
                    </div>
                </div>
            </div>
        </section>
        <div class="title-body">
            @if ($episodes?->isNotEmpty())
                <section class="shelf" aria-labelledby="episodes-title">
                    <div class="shelf-head episodes-head">
                        <h2 id="episodes-title" tabindex="-1">Episódios</h2>
                        @if ($seasons->count() > 1)
                            <details class="filter-menu episode-season">
                                <summary>
                                    <span class="filter-trigger-icon"><x-icon name="film" /></span>
                                    <span><strong>Temporada {{ $season->number }}</strong></span>
                                    <x-icon name="down" />
                                </summary>
                                <div class="filter-options"><div class="filter-options-list">
                                    @foreach ($seasons as $item)
                                        <a href="{{ route('catalog.title', ['slug' => $title->slug, 'temporada' => $item->number]) }}#episodes-title"
                                            @if ($item->number === $season->number) aria-current="true" @endif>Temporada {{ $item->number }} <x-icon name="check" /></a>
                                    @endforeach
                                </div></div>
                            </details>
                        @else
                            <span class="episode-season-label">Temporada {{ $season->number }}</span>
                        @endif
                    </div>
                    <ol class="episodes" start="{{ $episodes->firstItem() }}">
                        @foreach ($episodes as $episode)
                            <li>
                                @if (Route::has('watch.episode'))
                                    <a class="icon episode-play" href="{{ route('watch.episode', ['slug' => $title->slug, 'episode' => $episode->id, 'pagina' => $episodes->currentPage() > 1 ? $episodes->currentPage() : null]) }}" aria-label="Assistir {{ $episode->name }}"><x-icon name="play" /></a>
                                @endif
                                <div>
                                    <h3>{{ $season->number }}.{{ $episode->number }} · {{ $episode->name }}</h3>
                                    @if ($episode->synopsis !== '') <p>{{ $episode->synopsis }}</p> @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    @if ($episodes->hasPages())
                        <nav class="episodes-pages actions" aria-label="Paginação dos episódios">
                            @if ($episodes->previousPageUrl()) <a class="btn" href="{{ $episodes->previousPageUrl() }}"><x-icon name="left" /> Anteriores</a> @endif
                            <span>{{ $episodes->firstItem() }}–{{ $episodes->lastItem() }} de {{ $episodes->total() }} episódios</span>
                            @if ($episodes->nextPageUrl()) <a class="btn" href="{{ $episodes->nextPageUrl() }}">Próximos <x-icon name="right" /></a> @endif
                        </nav>
                    @endif
                </section>
            @endif
            @if ($related->isNotEmpty())
                <div class="front-shelves">@include('catalog.shelf', ['id' => 'related-title', 'label' => 'Você também pode gostar', 'items' => $related])</div>
            @endif
            <section class="title-facts" aria-labelledby="title-facts-title">
                <h2 id="title-facts-title">Detalhes</h2>
                <dl>
                    <div><dt>Formato</dt><dd>{{ $title->type === 'series' ? 'Série' : 'Filme' }}</dd></div>
                    @if ($title->year)<div><dt>Ano</dt><dd>{{ $title->year }}</dd></div>@endif
                    @if ($categories->isNotEmpty()) <div><dt>Gênero</dt><dd><x-genre-labels :genres="$categories" /></dd></div> @endif
                    @if ($title->duration_seconds) <div><dt>Duração</dt><dd>{{ $title->duration_seconds < 60 ? $title->duration_seconds.' s' : intdiv($title->duration_seconds, 60).' min' }}</dd></div> @endif
                    @if ($title->classification) <div><dt>Classificação</dt><dd>{{ $title->classification }}</dd></div> @endif
                </dl>
                @if ($credits = json_decode($title->credits, true))
                    <ul class="title-credit" aria-label="Créditos">
                        @foreach ($credits as $credit)
                            <li>
                                @if ($link = \App\Catalog\Catalog::link($credit['url'] ?? null))
                                    <a href="{{ $link }}">{{ $credit['name'] }}</a>
                                @else
                                    {{ $credit['name'] }}
                                @endif
                                @if (($credit['role'] ?? '') !== '')
                                    · {{ $credit['role'] }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </article>
@endsection
