@if ($titles->isEmpty())
    <p class="search-empty">Nenhum título encontrado.</p>
@else
    <p class="search-info">{{ $term === '' ? 'Destaques do catálogo' : 'Resultados da busca' }}</p>
    @foreach ($titles as $title)
        <a class="search-result" href="{{ route('catalog.title', $title->slug) }}" data-title-link="{{ $title->id }}">
            <img src="{{ route('catalog.art', $title->active_art_id) }}" alt="" loading="lazy">
            <span><strong>{{ $title->name }}</strong><small>{{ $title->year }} · {{ $title->type === 'series' ? 'Série' : 'Filme' }}</small></span>
            <x-icon name="right" />
        </a>
    @endforeach
@endif
@if ($term !== '')
    <p class="search-all"><a class="btn" href="{{ route('catalog.search', ['q' => $term]) }}">Ver todos os resultados <x-icon name="right" /></a></p>
@endif
