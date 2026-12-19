@php
    $cover = $publicationOptions['cover'];
    $video = $publicationOptions['video'];
    $pending = $publicationOptions['pending'];
@endphp
<div id="publicacao" class="editorial-publish">
    @if ($cover && $cover->id !== $record->active_art_id)
        <p class="editorial-publish-pending">Capa pronta: {{ $cover->source_ref }}</p>
    @endif
    @if ($record->type === 'film' && $video && $video->id !== $record->active_video_id)
        <p class="editorial-publish-pending">Vídeo pronto: {{ $video->source_ref }}</p>
    @endif
    @cannot('editorial', 'editor')
        <div class="editorial-publish-actions">
            @if ($published)
                <button class="btn" type="submit" form="withdraw-title">Remover publicação</button>
            @endif
            <form method="post" action="{{ url($base.'/publish') }}">
                @csrf
                <input name="revision" type="hidden" value="{{ $record->revision }}">
                <button class="btn primary" type="submit" @disabled($pending !== [])>Publicar</button>
            </form>
        </div>
    @endcannot
    @if ($pending !== [])
        <ul class="editorial-publish-pending">
            @foreach ($pending as $problem)<li>{{ $problem }}</li>@endforeach
        </ul>
    @endif
</div>
