@extends('layouts.editorial')

@section('title', 'Painel editorial')

@section('editorial-heading')
    <header class="editorial-feature">
        <div class="editorial-feature-copy">
            <h1>Painel editorial</h1>
            <p>Gerencie as obras, os arquivos e a publicação do catálogo.</p>
        </div>
    </header>
@endsection

@section('content')
    <section class="editorial-panel editorial-list" aria-labelledby="obras">
        <div class="editorial-section-heading">
            <div class="editorial-section-title">
                <span class="editorial-icon"><x-icon name="film" /></span>
                <h2 id="obras">Obras</h2>
                <span class="editorial-count" aria-hidden="true">{{ $titles->total() }}</span>
                <span class="sr-only" role="status" aria-live="polite" data-work-summary>{{ $summary }}</span>
            </div>
            <form class="editorial-search" role="search" action="{{ route('admin.index') }}" method="get">
                <input type="search" name="q" value="{{ $term }}" placeholder="Pesquisar" maxlength="255"
                    aria-label="Pesquisar obras" aria-controls="work-results" autocomplete="off">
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
