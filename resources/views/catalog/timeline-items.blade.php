<div class="home-timeline" data-page-items data-home-timeline data-page-index="{{ $timeline['page'] }}"
    data-page-next="{{ $timeline['next'] }}">
    <div class="timeline-batch front-shelves" data-id="estantes-{{ $timeline['page'] }}">
        @foreach ($timeline['rows'] as $row)
            @include('catalog.shelf', $row)
        @endforeach
        @isset($shorts)
            @if ($shorts->isNotEmpty())
                @include('catalog.shelf', ['id' => 'shorts-heading', 'label' => Route::has('watch.title') ? 'Curtas para assistir' : 'Curtas-metragens', 'items' => $shorts, 'destination' => route('catalog.shorts')])
            @endif
        @endisset
        @if (isset($collections) && $collections->isNotEmpty())
            <section class="collection-strip" aria-labelledby="collections-heading">
                <div class="shelf-head">
                    <h2 id="collections-heading">Explorar por gênero</h2>
                    <a class="shelf-link" href="{{ route('catalog.licenses') }}">Fontes e licenças</a>
                </div>
                <div class="collection-grid">
                    @foreach ($collections as $collection)
                        <a class="collection" href="{{ route('catalog.browse', ['category' => $collection->slug]) }}">
                            @if ($collection->art_id)
                                <img src="{{ route('catalog.art', $collection->art_id) }}" alt="" loading="lazy">
                            @endif
                            <span class="collection-icon"><x-genre-icon :slug="$collection->slug" :label="$collection->name" /></span><strong>{{ $collection->name }}</strong><x-icon name="right" />
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
