@extends('layouts.editorial')

@section('title', 'Painel editorial')

@section('content')
    <section class="editorial-panel editorial-list" aria-labelledby="obras">
        <div class="editorial-section-heading">
            <div class="editorial-section-title">
                <span class="editorial-icon"><x-icon name="film" /></span>
                <h1 id="obras">Painel editorial</h1>
                <span class="editorial-count" aria-hidden="true">{{ $titles->total() }}</span>
                <span class="sr-only" role="status" aria-live="polite" data-work-summary>{{ $summary }}</span>
            </div>
            @php($publicationOptions = ['' => 'Todas as obras', 'publicadas' => 'Publicadas', 'nao-publicadas' => 'Não publicadas'])
            <details class="filter-menu editorial-publication-filter" data-publication-picker>
                <summary aria-controls="editorial-publication-options">
                    <span class="filter-trigger-icon"><x-icon name="film" /></span>
                    <span>Publicação<strong data-publication-label>{{ $publicationOptions[$publicationFilter] }}</strong></span>
                    <x-icon name="down" />
                </summary>
                <div class="filter-options" id="editorial-publication-options"><div class="filter-options-list">
                    @foreach ($publicationOptions as $value => $label)
                        <a href="{{ route('admin.index', array_filter(['q' => $term, 'publicacao' => $value], fn ($filter) => $filter !== '')) }}"
                            data-publication-option="{{ $value }}" @if ($publicationFilter === $value) aria-current="true" @endif>
                            <span>{{ $label }}</span><x-icon name="check" />
                        </a>
                    @endforeach
                </div></div>
            </details>
            <form id="editorial-work-search" class="editorial-search" role="search" action="{{ route('admin.index') }}" method="get">
                <input type="search" name="q" value="{{ $term }}" placeholder="Pesquisar" maxlength="255"
                    aria-label="Pesquisar obras" aria-controls="work-results" autocomplete="off">
                <input type="hidden" name="publicacao" value="{{ $publicationFilter }}">
                <button type="submit" aria-label="Buscar" title="Buscar"><x-icon name="search" /></button>
            </form>
            @can('editorial', 'editor')
                <a class="btn primary" id="nova-obra" href="{{ route('admin.new-title') }}" aria-label="Nova obra" title="Nova obra">
                    <x-icon name="plus" /><span>Nova obra</span>
                </a>
            @endcan
        </div>
        <p class="editorial-search-error" role="alert" hidden>Não foi possível atualizar a lista. Use a lupa para tentar novamente.</p>
        @include('admin.work-results')
    </section>
@endsection
