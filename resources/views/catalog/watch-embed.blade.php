@extends('layout')

@section('title', $viewing->name)
@section('body-class', 'watch-shell')

@section('shell')
    <main class="player-embed">
        <header>
            @php($return = isset($viewing->season_number) ? route('catalog.title', ['slug' => $title->slug, 'temporada' => $viewing->season_number, 'pagina' => request()->integer('pagina', 1) > 1 ? request()->integer('pagina') : null]).'#episodes-title' : route('catalog.title', $title->slug))
            <a class="btn player-back" href="{{ $return }}"><x-icon name="arrow" /> Voltar<span class="sr-only"> para a ficha</span></a>
            <h1 id="page-heading">{{ $viewing->name }}</h1>
        </header>
        <iframe src="{{ $embed['url'] }}" title="Player de {{ $viewing->name }}"
            sandbox="allow-scripts allow-same-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
            referrerpolicy="no-referrer" allowfullscreen></iframe>
        @isset($nextEpisode)
            <footer class="actions">
                <a class="btn primary" href="{{ route('watch.episode', ['slug' => $title->slug, 'episode' => $nextEpisode->id]) }}"><x-icon name="play" /> Próximo episódio</a>
            </footer>
        @endisset
    </main>
@endsection
