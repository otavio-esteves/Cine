@if (! $hasMatches)
    <p class="search-empty">Nenhum título encontrado.</p>
@endif
@if ($titles->isNotEmpty())
    <h3 class="search-info">{{ $heading }}</h3>
    @foreach ($titles as $title)
        <a class="search-result" href="{{ route('catalog.title', $title->slug) }}" data-title-link="{{ $title->id }}">
            @if ($title->active_art_id)
                <img src="{{ route('catalog.art', $title->active_art_id) }}" alt="" loading="lazy">
            @else
                <span aria-hidden="true"></span>
            @endif
            <span><strong>{{ $title->name }}</strong><small>@if ($title->year){{ $title->year }} · @endif {{ $title->type === 'series' ? 'Série' : 'Filme' }}</small></span>
            <x-icon name="right" />
        </a>
    @endforeach
@endif
@if ($term !== '' && $hasMatches)
    <p class="search-all"><a class="btn" href="{{ route('catalog.search', ['q' => $term]) }}">Ver todos os resultados <x-icon name="right" /></a></p>
@endif
