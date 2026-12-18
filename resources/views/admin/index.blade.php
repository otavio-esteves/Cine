@extends('layouts.editorial')

@section('title', 'Painel editorial')

@section('editorial-heading')
    <header class="editorial-feature">
        <div class="editorial-feature-copy">
            <h1>Painel editorial</h1>
            <p>Gerencie as obras, os arquivos e a publicação do catálogo.</p>
        </div>
        @can('editorial', 'editor')
            <a class="btn primary" id="nova-obra" href="{{ route('admin.new-title') }}"><x-icon name="plus" /> Nova obra</a>
        @endcan
    </header>
@endsection

@section('content')
    <section class="editorial-panel editorial-list" aria-labelledby="obras">
        <div class="editorial-section-heading">
            <div class="editorial-section-title">
                <span class="editorial-icon"><x-icon name="film" /></span>
                <div>
                    <h2 id="obras">Obras</h2>
                    <p>{{ $titles->total() === 1 ? '1 obra cadastrada' : $titles->total().' obras cadastradas' }}</p>
                </div>
            </div>
        </div>

        @if ($titles->isNotEmpty())
            <table class="editorial-works-table">
                <thead>
                    <tr><th scope="col">Título</th><th scope="col">Publicação</th></tr>
                </thead>
                <tbody>
                    @foreach ($titles as $item)
                        <tr>
                            <th scope="row">
                                <a class="editorial-work" href="{{ route('admin.title', $item->id) }}">
                                    <span class="editorial-thumb" aria-hidden="true">
                                        @if ($covers->has($item->id))
                                            <img src="{{ route('catalog.art', $covers->get($item->id)) }}" alt="" loading="lazy" width="58" height="48">
                                        @else
                                            <x-icon name="{{ $item->type === 'series' ? 'grid' : 'film' }}" />
                                        @endif
                                    </span>
                                    <span class="editorial-work-name">
                                        <strong>{{ $item->name }}</strong>
                                        <span>{{ $item->type === 'series' ? 'Série' : 'Filme' }}@if ($item->year) · {{ $item->year }}@endif</span>
                                    </span>
                                </a>
                            </th>
                            <td>
                                <x-editorial-status :label="$item->withdrawn_at ? 'Retirada' : ($item->published_at ? 'Publicada' : 'Rascunho')"
                                    :tone="$item->withdrawn_at ? 'danger' : ($item->published_at ? 'success' : 'neutral')" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('admin.pagination', ['paginator' => $titles])
        @else
            <div class="editorial-empty">
                <span class="editorial-icon"><x-icon name="film" /></span>
                <h3>Nenhuma obra cadastrada</h3>
                @can('editorial', 'editor') <p>Crie um rascunho para cadastrar a primeira obra.</p> @endcan
            </div>
        @endif
    </section>

@endsection
