<div id="work-results" data-total="{{ $titles->total() }}" data-summary="{{ $summary }}">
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
    @elseif ($term !== '')
        <div class="editorial-empty">
            <span class="editorial-icon"><x-icon name="search" /></span>
            <h3>Nenhuma obra encontrada</h3>
            <a class="editorial-back" href="{{ route('admin.index') }}">Ver todas as obras</a>
        </div>
    @else
        <div class="editorial-empty">
            <span class="editorial-icon"><x-icon name="film" /></span>
            <h3>Nenhuma obra cadastrada</h3>
            @can('editorial', 'editor') <p>Crie um rascunho para cadastrar a primeira obra.</p> @endcan
        </div>
    @endif
</div>
