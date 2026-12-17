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
                    @include('catalog.metadata', ['item' => $title, 'genre' => $categories->isNotEmpty() ? $categories->pluck('name')->implode(' · ') : null])
                    @if ($title->synopsis !== '') <p class="summary">{{ $title->synopsis }}</p> @endif
                    <div class="actions">
                        @if ($title->type === 'film' && Route::has('watch.title'))
                            <a class="btn primary" href="{{ route('watch.title', $title->slug) }}"><x-icon name="play" /> Assistir agora</a>
                        @endif
                        @include('catalog.favorite')
                    </div>
                </div>
            </div>
        </section>
        <div class="title-body">
            @if ($episodes->isNotEmpty())
                <section class="shelf" aria-labelledby="episodes-title">
                    <div class="shelf-head"><h2 id="episodes-title">Episódios</h2></div>
                    <ol class="episodes">
                        @foreach ($episodes as $episode)
                            <li>
                                @if (Route::has('watch.episode'))
                                    <a class="icon episode-play" href="{{ route('watch.episode', [$title->slug, $episode->id]) }}" aria-label="Assistir {{ $episode->name }}"><x-icon name="play" /></a>
                                @endif
                                <div>
                                    <h3>{{ $episode->season_number }}.{{ $episode->number }} · {{ $episode->name }}</h3>
                                    @if ($episode->synopsis !== '') <p>{{ $episode->synopsis }}</p> @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
            @if ($related->isNotEmpty())
                <div class="front-shelves">@include('catalog.shelf', ['id' => 'related-title', 'label' => 'Você também pode gostar', 'items' => $related])</div>
            @endif
            <section class="title-facts" aria-labelledby="title-facts-title">
                <h2 id="title-facts-title">Detalhes</h2>
                <dl>
                    <div><dt>Formato</dt><dd>{{ $title->type === 'series' ? 'Série' : 'Filme' }}</dd></div>
                    <div><dt>Ano</dt><dd>{{ $title->year }}</dd></div>
                    @if ($categories->isNotEmpty()) <div><dt>Gênero</dt><dd>{{ $categories->pluck('name')->implode(' · ') }}</dd></div> @endif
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
                                · {{ $credit['role'] }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </article>
@endsection
