<div class="meta">
    @if ($item->year)<span>{{ $item->year }}</span><i aria-hidden="true"></i>@endif
    @if (isset($genres) && $genres->isNotEmpty())
        <x-genre-labels :genres="$genres" />
    @else
        <span>{{ $item->type === 'series' ? 'Série' : 'Filme' }}</span>
    @endif
    @if ($item->duration_seconds)
        <i aria-hidden="true"></i><span>{{ $item->duration_seconds < 60 ? $item->duration_seconds.' s' : intdiv($item->duration_seconds, 60).' min' }}</span>
    @endif
    @if ($item->classification ?? null) <span class="rating">{{ $item->classification }}</span> @endif
    @if ($showImdb ?? false)
        @include('catalog.imdb-rating')
    @endif
</div>
