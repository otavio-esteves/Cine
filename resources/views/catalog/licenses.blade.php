@extends('layouts.catalog')

@section('title', 'Fontes e licenças')

@section('content')
    <div class="catalog license-page">
        <header class="browse"><h1 id="page-heading" tabindex="-1">Fontes e licenças</h1></header>
        @if ($usesTmdb)
            <section aria-labelledby="tmdb-credit">
                <h2 id="tmdb-credit">The Movie Database</h2>
                <a href="https://www.themoviedb.org" aria-label="Visitar o TMDB">
                    @include('catalog.tmdb-logo')
                </a>
                <p lang="en">This product uses the TMDB API but is not endorsed or certified by TMDB.</p>
            </section>
        @endif
        @if (\App\Catalog\Catalog::imdbRatingsVisible())
            <section aria-labelledby="imdb-credit">
                <h2 id="imdb-credit">IMDb</h2>
                <p lang="en">Information courtesy of IMDb (<a href="https://www.imdb.com/">https://www.imdb.com</a>). Used with permission.</p>
            </section>
        @endif
        <details><summary>Inter</summary><pre>{{ file_get_contents(resource_path('fonts/inter-OFL.txt')) }}</pre></details>
        <details><summary>Barlow Condensed</summary><pre>{{ file_get_contents(resource_path('fonts/barlowcondensed-OFL.txt')) }}</pre></details>
        <details><summary>Bricolage Grotesque</summary><pre>{{ file_get_contents(resource_path('fonts/bricolage-grotesque-OFL.txt')) }}</pre></details>
    </div>
@endsection
