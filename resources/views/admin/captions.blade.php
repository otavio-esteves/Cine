@php($captionBase = $base.'/media/'.$version->id.'/captions')
<details>
    <summary>Legenda em português{{ $track?->revoked_at ? ' · retirada' : ($track?->rights_ref ? ' · aprovada' : ($track ? ' · em revisão' : '')) }}</summary>
    @can('editorial', 'editor')
        @if (!$track?->revoked_at && !$track?->rights_ref)
            <form method="post" action="{{ url($captionBase) }}" enctype="multipart/form-data" class="editor-form">
                @csrf
                <label>Arquivo WebVTT <input type="file" name="captions" accept=".vtt,text/vtt" required></label>
                <label>Referência da legenda <input name="source_ref" maxlength="2048" required></label>
                <button>Enviar legenda</button>
            </form>
        @endif
    @endcan
    @can('editorial', 'reviewer')
        @if ($track && !$track->revoked_at)
            <a href="{{ route('admin.captions.preview', ['title' => $record->id, 'version' => $version->id]) }}">Conferir arquivo da legenda</a>
            @if (!$track->reviewed_at)
                <form method="post" action="{{ url($captionBase.'/review') }}" class="editor-form">
                    @csrf <input type="hidden" name="sha256" value="{{ $track->sha256 }}">
                    <button>Aprovar revisão técnica da legenda</button>
                </form>
            @endif
        @endif
    @endcan
    @can('editorial', 'rights')
        @if ($track && !$track->revoked_at)
            @if ($track->reviewed_at && !$track->rights_ref)
                <form method="post" action="{{ url($captionBase.'/approve') }}" class="editor-form">
                    @csrf <input type="hidden" name="sha256" value="{{ $track->sha256 }}">
                    <label>Referência dos direitos da legenda <input name="rights_ref" maxlength="2048" required></label>
                    <label>Fim da vigência UTC <input name="rights_until" type="datetime-local"></label>
                    <button>Aprovar direitos da legenda</button>
                </form>
            @endif
            <form method="post" action="{{ url($captionBase.'/revoke') }}" class="editor-form">
                @csrf <label>Motivo da retirada da legenda <input name="reason" maxlength="500" required></label>
                <button>Retirar legenda</button>
            </form>
        @endif
    @endcan
</details>
