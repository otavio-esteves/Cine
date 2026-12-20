@extends('layouts.catalog')

@section('title', $section)

@section('content')
    <div class="catalog browse-page">
        <section class="browse" aria-labelledby="page-heading">
            <div>
                <h1 id="page-heading" tabindex="-1">{{ $section }}</h1>
                @if ($titles->total()) <p class="browse-count">{{ $titles->total() }} {{ $titles->total() === 1 ? 'título' : 'títulos' }}</p> @endif
            </div>
            @unless (request()->routeIs('catalog.search'))
                <nav class="browse-types" aria-label="Tipos de conteúdo">
                    @foreach (['browse' => 'Todos', 'films' => 'Filmes', 'series' => 'Séries', 'shorts' => 'Curtas'] as $key => $label)
                        <a href="{{ route('catalog.'.$key) }}" @if (request()->routeIs('catalog.'.$key)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endunless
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
                    @php($selectedGenre = $categories->firstWhere('slug', $category))
                    <details class="filter-menu">
                        <summary>
                            <span class="filter-trigger-icon">
                                @if ($selectedGenre)
                                    <x-genre-icon :slug="$selectedGenre->slug" :label="$selectedGenre->name" />
                                @else
                                    <x-icon name="grid" />
                                @endif
                            </span>
                            <span>Gênero<strong>{{ $selectedGenre?->name ?? 'Todos os gêneros' }}</strong></span>
                            <x-icon name="down" />
                        </summary>
                        <div class="filter-options"><div class="filter-options-list">
                            <a href="{{ url()->query(request()->url(), array_replace($current, ['category' => null])) }}" @if ($category === '') aria-current="true" @endif>
                                <span class="filter-option-label"><x-icon name="grid" class="genre-icon" /> Todos os gêneros</span><x-icon name="check" />
                            </a>
                            @foreach ($categories as $item)
                                <a href="{{ url()->query(request()->url(), array_replace($current, ['category' => $item->slug])) }}" @if ($category === $item->slug) aria-current="true" @endif>
                                    <span class="filter-option-label"><x-genre-icon :slug="$item->slug" :label="$item->name" /> {{ $item->name }}</span><x-icon name="check" />
                                </a>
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
        @if ($alternatives && $alternatives['titles']->isNotEmpty())
            <p class="search-miss">Nenhum título encontrado.</p>
            @include('catalog.shelf', ['id' => 'search-alternatives', 'label' => $alternatives['heading'], 'items' => $alternatives['titles']])
        @elseif ($titles->isEmpty())
            <div class="empty"><x-icon name="search" /><p>Nenhum título encontrado.</p></div>
        @else
            @include('catalog.browse-items')
            @if ($titles->hasPages())
                <p class="catalog-page-status" role="status" data-page-status hidden></p>
                <nav aria-label="Paginação" class="browse-more actions" data-page-fallback>
                    @if ($titles->previousPageUrl()) <a class="btn" href="{{ $titles->previousPageUrl() }}"><x-icon name="left" /> Anterior</a> @endif
                    <span>Página {{ $titles->currentPage() }} de {{ $titles->lastPage() }}</span>
                    @if ($titles->nextPageUrl()) <a class="btn" href="{{ $titles->nextPageUrl() }}" data-next-page>Próxima <x-icon name="right" /></a> @endif
                </nav>
            @endif
        @endif
    </div>
@endsection
