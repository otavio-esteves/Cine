@if ($paginator->hasPages())
    <nav class="editorial-pagination" aria-label="Paginação">
        <span>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }}</span>
        <div>
            @if ($paginator->previousPageUrl())
                <a class="btn editorial-compact" href="{{ $paginator->previousPageUrl() }}"><x-icon name="left" /> Anterior</a>
            @endif
            @if ($paginator->nextPageUrl())
                <a class="btn editorial-compact" href="{{ $paginator->nextPageUrl() }}">Próxima <x-icon name="right" /></a>
            @endif
        </div>
    </nav>
@endif
