@if (($item->imdb_id ?? null) && \App\Catalog\Catalog::imdbLinksVisible())
    @php($hasScore = $item->imdb_rating !== null && \App\Catalog\Catalog::imdbRatingsVisible())
    <a class="imdb-rating" href="https://www.imdb.com/title/{{ $item->imdb_id }}/">
        @if ($hasScore) IMDb {{ number_format((float) $item->imdb_rating, 1, ',', '') }}/10
        @else Ver no IMDb @endif
    </a>
@endif
