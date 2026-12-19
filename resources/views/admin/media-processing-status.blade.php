@php
    $technical = match ($version->state) {
        'pending' => 'Aguardando envio',
        'uploading' => 'Verificando envio',
        'ready' => 'Pronto',
        'failed' => 'Falha no processamento',
        'expired' => 'Envio não concluído',
        'withdrawn' => 'Retirado',
        default => 'Indisponível',
    };
@endphp
<div class="editorial-processing" @if ($version->state === 'uploading') data-media-progress="{{ route('admin.video.progress', ['title' => $record->id, 'version' => $version->id]) }}" @endif>
    <div class="editorial-processing-heading">
        <strong>{{ $version->source_ref }}</strong>
        <x-editorial-status :label="$technical" :tone="in_array($version->state, ['failed', 'expired'], true) ? 'danger' : 'info'" data-media-label role="status" />
        <span class="editorial-processing-percent" data-media-percent hidden></span>
    </div>
    @if ($pendingVideos->contains($version->id))
        <p class="editorial-publish-pending">Publicação agendada para quando o vídeo estiver pronto.</p>
    @endif
    @can('editorial', 'editor')
        @if (in_array($version->state, ['pending', 'uploading'], true))
            <form data-cancel-upload method="post" action="{{ route('admin.video.cancel', ['title' => $record->id, 'version' => $version->id]) }}">
                @csrf
                <button class="btn editorial-compact editorial-danger">Cancelar envio</button>
            </form>
        @endif
    @endcan
    @if ($version->state === 'uploading')
        <progress data-media-meter max="100" aria-label="Processamento do vídeo" hidden></progress>
        <a class="btn editorial-compact" data-media-refresh href="{{ url()->full() }}" hidden>Atualizar situação</a>
    @endif
</div>
