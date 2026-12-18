@php
    $technical = match ($version->state) {
        'pending' => 'Aguardando envio',
        'uploading' => 'Em processamento',
        'ready' => 'Pronto',
        'failed' => 'Falha no processamento',
        'withdrawn' => 'Retirado',
        default => 'Indisponível',
    };
@endphp
<p class="editorial-publish-pending"><strong>{{ $version->source_ref }}</strong> <x-editorial-status :label="$technical" :tone="$version->state === 'ready' ? 'success' : ($version->state === 'failed' ? 'danger' : 'info')" /></p>
