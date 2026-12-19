<details class="editorial-disclosure" id="legendas" @if ($errors->hasAny(['captions', 'source_ref'])) open @endif>
    <summary>Legendas em português <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
    <div class="editorial-panel-body editorial-stack">
        @foreach ($captionVersions as $video)
            @php
                $track = $tracks->get($video->id);
                $episode = $video->episode_id ? $episodes->firstWhere('id', $video->episode_id) : null;
                $active = ($episode ?? $record)->active_video_id === $video->id;
                $endpoint = url($base.'/media/'.$video->id.'/captions');
            @endphp
            <section class="editorial-version" data-caption-version="{{ $video->id }}">
                <h3>@if ($episode){{ $episode->season_number }}.{{ $episode->number }} · @endif{{ $video->source_ref }} @if ($active) · Versão selecionada @endif</h3>
                @if ($track?->withdrawn_at)
                    <p>Legenda retirada. Envie outra versão do vídeo para adicionar uma nova faixa.</p>
                @else
                    @if ($track)
                        <p>{{ $track->needs_review ? 'Reenvie a legenda após a revisão' : 'Legenda disponível' }} · {{ $track->source_ref }}</p>
                    @endif
                    @can('editorial', 'editor')
                        <form method="post" action="{{ $endpoint }}" enctype="multipart/form-data" class="editorial-form">
                            @csrf
                            <label>Legenda WebVTT de até 256 KiB <input type="file" name="captions" accept=".vtt,text/vtt" required></label>
                            <label>Origem da legenda <input name="source_ref" required maxlength="2048"></label>
                            <button class="btn editorial-compact">{{ $track ? 'Substituir legenda' : 'Enviar legenda' }}</button>
                        </form>
                    @endcan
                    @if ($track)
                        @can('editorial', 'publisher')
                            <form method="post" action="{{ $endpoint }}/withdraw">
                                @csrf
                                <button class="btn editorial-danger editorial-compact">Retirar legenda desta versão</button>
                            </form>
                        @endcan
                    @endif
                @endif
            </section>
        @endforeach
    </div>
</details>
