@php
    $published = $record->published_at && !$record->withdrawn_at;
    $cover = $publicationOptions['cover'];
    $video = $publicationOptions['video'];
    $pending = $publicationOptions['pending'];
@endphp
<div id="publicacao" class="editorial-publish">
    @if ($pendingPublication !== null)
        <p class="editorial-publish-pending">Publicação agendada para quando o vídeo estiver pronto.</p>
    @endif
    @if ($cover && $cover->id !== $record->active_art_id)
        <p class="editorial-publish-pending">Capa pronta: {{ $cover->source_ref }}</p>
    @endif
    @if ($record->type === 'film' && $video && $video->id !== $record->active_video_id)
        <p class="editorial-publish-pending">Vídeo pronto: {{ $video->source_ref }}</p>
    @endif
    <div class="editorial-publish-actions">
        @cannot('editorial', 'editor')
            <form method="post" action="{{ url($base.'/publish') }}">
                @csrf
                <input name="revision" type="hidden" value="{{ $record->revision }}">
                <button class="btn primary" type="submit" @disabled($pending !== [])>Publicar</button>
            </form>
        @endcannot
        @if ($published)
            <form method="post" action="{{ url($base.'/withdraw') }}">
                @csrf
                <input name="revision" type="hidden" value="{{ $record->revision }}">
                <button class="btn editorial-danger" type="submit">Retirar publicação</button>
            </form>
        @endif
    </div>
    @if ($pending !== [])
        <ul class="editorial-publish-pending">
            @foreach ($pending as $problem)<li>{{ $problem }}</li>@endforeach
        </ul>
    @endif
</div>
