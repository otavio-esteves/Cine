@extends('layouts.catalog')

@section('title', $section)

@section('content')
    <div class="catalog browse-page">
        <section class="browse" aria-labelledby="page-heading">
            <div>
                <h1 id="page-heading" tabindex="-1">{{ $section }}</h1>
                @if ($titles->total()) <p class="browse-count">{{ $titles->total() }} {{ $titles->total() === 1 ? 'título' : 'títulos' }}</p> @endif
            </div>
            <div class="filter-controls" aria-label="Filtros do catálogo">
                @if (request()->routeIs('catalog.search'))
                    <form class="browse-search" action="{{ route('catalog.search') }}" method="get" role="search">
                        <x-icon name="search" /><input type="search" name="q" value="{{ $term }}" maxlength="100" aria-label="Título" placeholder="Buscar títulos">
                        @if ($category !== '') <input type="hidden" name="category" value="{{ $category }}"> @endif
                        @if ($sort !== 'selection') <input type="hidden" name="sort" value="{{ $sort }}"> @endif
                        <button class="icon" aria-label="Buscar títulos"><x-icon name="right" /></button>
                    </form>
                @endif
                @php($current = array_filter(['q' => $term, 'category' => $category, 'sort' => $sort === 'selection' ? null : $sort]))
                @if ($categories->isNotEmpty())
                    <details class="filter-menu">
                        <summary><span class="filter-trigger-icon"><x-icon name="grid" /></span><span>Gênero<strong>{{ $categories->firstWhere('slug', $category)?->name ?? 'Todos os gêneros' }}</strong></span><x-icon name="down" /></summary>
                        <div class="filter-options"><div class="filter-options-list">
                            <a href="{{ url()->query(request()->url(), array_replace($current, ['category' => null])) }}" @if ($category === '') aria-current="true" @endif>Todos os gêneros <x-icon name="check" /></a>
                            @foreach ($categories as $item)
                                <a href="{{ url()->query(request()->url(), array_replace($current, ['category' => $item->slug])) }}" @if ($category === $item->slug) aria-current="true" @endif>{{ $item->name }} <x-icon name="check" /></a>
                            @endforeach
                        </div></div>
                    </details>
                @endif
                @php($sortOptions = ['selection' => 'Seleção cinne', 'recent' => 'Mais recentes', 'name' => 'De A a Z'])
                <details class="filter-menu">
                    <summary><span class="filter-trigger-icon"><x-icon name="order" /></span><span>Ordenar<strong>{{ $sortOptions[$sort] }}</strong></span><x-icon name="down" /></summary>
                    <div class="filter-options"><div class="filter-options-list">
                        @foreach ($sortOptions as $value => $label)
                            <a href="{{ url()->query(request()->url(), array_replace($current, ['sort' => $value])) }}" @if ($sort === $value) aria-current="true" @endif>{{ $label }} <x-icon name="check" /></a>
                        @endforeach
                    </div></div>
                </details>
            </div>
        </section>
        @if ($titles->isEmpty())
            <div class="empty"><x-icon name="search" /><p>Nenhum título encontrado.</p></div>
        @else
            <ul @class(['result-grid', 'result-landscape' => $section === 'Curtas'])>
                @foreach ($titles as $title)
                    @include('catalog.card', ['poster' => $section !== 'Curtas'])
                @endforeach
            </ul>
            @if ($titles->hasPages())
                <nav aria-label="Paginação" class="browse-more actions">
                    @if ($titles->previousPageUrl()) <a class="btn" href="{{ $titles->previousPageUrl() }}"><x-icon name="left" /> Anterior</a> @endif
                    <span>Página {{ $titles->currentPage() }} de {{ $titles->lastPage() }}</span>
                    @if ($titles->nextPageUrl()) <a class="btn" href="{{ $titles->nextPageUrl() }}">Próxima <x-icon name="right" /></a> @endif
                </nav>
            @endif
        @endif
    </div>
@endsection
