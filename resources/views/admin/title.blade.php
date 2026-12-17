@extends('layout')
@section('title', $record->name)
@section('content')
    <a href="{{ route('admin.index') }}">Painel editorial</a>
    <h1>{{ $record->name }}</h1>
    <p>Revisão {{ $record->revision }} · {{ $record->withdrawn_at ? 'Retirada' : ($record->published_at ? 'Publicada' : 'Rascunho') }}</p>
    @include('admin.errors')
    @php($base = '/admin/titles/'.$record->id)
    @can('editorial', 'editor')
        @if (!$record->published_at || $record->withdrawn_at)
            <form method="post" action="{{ url($base) }}" class="editor-form">
                @csrf <input name="revision" type="hidden" value="{{ $record->revision }}">
                @include('admin.fields') <button>Salvar metadados</button>
            </form>
        @endif
        <h2>Registrar versão de mídia</h2>
        <form method="post" action="{{ url($base.'/media') }}" enctype="multipart/form-data" class="editor-form">
            @csrf
            <label>Uso <select name="kind"><option value="art">Arte</option><option value="video">Vídeo</option></select></label>
            <label>Referência do original <input name="source_ref" required maxlength="2048"></label>
            <label>Arquivo para versões de arte (PNG, JPEG ou WebP, até 768 KiB) <input type="file" name="image" accept="image/png,image/jpeg,image/webp"></label>
            @if ($episodes->isNotEmpty())
                <label>Episódio <select name="episode_id"><option value="">Obra</option>
                    @foreach ($episodes as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach
                </select></label>
            @endif
            <button>Registrar versão</button>
        </form>
    @endcan
    <h2>Versões de mídia</h2>
    @foreach ($versions as $version)
        <section>
            <h3>{{ $version->kind }} · {{ $version->id }}</h3>
            <p>Estado técnico {{ $version->state }} · direitos {{ $version->rights_state }}</p>
            @if ($version->kind === 'video' && $version->rights_state !== 'revoked')
                @include('admin.captions', ['track' => $captionTracks->get($version->id)])
            @endif
            @can('editorial', 'editor')
                @if ($version->kind === 'video' && in_array($version->state, ['pending', 'uploading'], true) && app(\App\Vod\VodGateway::class)->enabled() && app(\App\Vod\VodGateway::class)->provider() === $version->provider)
                    <form data-vod-upload action="{{ url($base.'/media/'.$version->id.'/upload') }}" method="post" class="editor-form">
                        @csrf <label>Original MP4 <input type="file" accept="video/mp4" required></label>
                        <button>Enviar ao provedor</button><p role="status"></p>
                    </form>
                @endif
            @endcan
            @can('editorial', 'reviewer')
                @if ($version->rights_state !== 'revoked' && ($version->state === 'processed' || ($version->kind === 'art' && $version->state === 'pending' && $version->sha256)))
                    <form method="post" action="{{ url($base.'/media/'.$version->id.'/review') }}" class="editor-form">
                        @csrf <label>SHA-256 conferido <input name="sha256" value="{{ $version->sha256 }}" required pattern="[a-f0-9]{64}"></label>
                        <button>Aprovar revisão técnica</button>
                    </form>
                @endif
            @endcan
            @can('editorial', 'rights')
                @if ($version->rights_state === 'pending')
                    <form method="post" action="{{ url($base.'/media/'.$version->id.'/approve') }}" class="editor-form">
                        @csrf <label>Referência da autorização <input name="rights_ref" required></label>
                        <label>Início UTC <input name="rights_from" type="datetime-local"></label>
                        <label>Fim UTC <input name="rights_until" type="datetime-local"></label>
                        <label>Prazo de retirada em segundos <input name="withdrawal_limit_seconds" type="number" min="1" max="3600" required></label>
                        <button>Aprovar direitos</button>
                    </form>
                @endif
                @if ($version->rights_state !== 'revoked')
                    <form method="post" action="{{ url($base.'/media/'.$version->id.'/revoke') }}" class="editor-form">
                        @csrf <label>Motivo <input name="reason" required maxlength="500"></label>
                        <button>Revogar versão</button>
                    </form>
                @endif
            @endcan
        </section>
    @endforeach
    @if ($record->type === 'series')
        <h2>Temporadas e episódios</h2>
        @can('editorial', 'editor')
            <form method="post" action="{{ url($base.'/seasons') }}" class="editor-form">
                @csrf <label>Número da temporada <input name="number" type="number" min="1" max="999" required></label>
                <button>Criar temporada</button>
            </form>
        @endcan
        @foreach ($seasons as $season)
            <h3>Temporada {{ $season->number }}</h3>
            @can('editorial', 'publisher')
                <form method="post" action="{{ url($base.'/seasons/'.$season->id) }}">
                    @csrf
                    <button name="visible" value="{{ $season->published_at && !$season->withdrawn_at ? 0 : 1 }}">{{ $season->published_at && !$season->withdrawn_at ? 'Retirar temporada' : 'Publicar temporada' }}</button>
                </form>
            @endcan
            @can('editorial', 'editor')
                <form method="post" action="{{ url($base.'/episodes') }}" class="editor-form">
                    @csrf <input name="season_id" type="hidden" value="{{ $season->id }}">
                    <label>Número do episódio <input name="number" type="number" min="1" max="999" required></label>
                    <label>Título <input name="name" required maxlength="255"></label>
                    <label>Sinopse <textarea name="synopsis" maxlength="4000"></textarea></label>
                    <label>Duração em segundos <input name="duration_seconds" type="number" min="1" max="86400" required></label>
                    <button>Criar episódio</button>
                </form>
            @endcan
            @foreach ($episodes->where('season_id', $season->id) as $episode)
                <h4>{{ $episode->number }} · {{ $episode->name }}</h4>
                @can('editorial', 'publisher')
                    <form method="post" action="{{ url($base.'/episodes/'.$episode->id) }}" class="editor-form">
                        @csrf <input name="revision" type="hidden" value="{{ $episode->revision }}">
                        <label>Versão de vídeo <select name="video"><option value="">Retirar episódio</option>
                            @foreach ($versions->where('episode_id', $episode->id)->where('state', 'ready')->where('rights_state', 'approved') as $option)
                                <option value="{{ $option->id }}">{{ $option->id }}</option>
                            @endforeach
                        </select></label>
                        <button>Aplicar decisão</button>
                    </form>
                @endcan
            @endforeach
        @endforeach
    @endif
    @can('editorial', 'publisher')
        <h2>Publicação</h2>
        <form method="post" action="{{ url($base.'/publish') }}" class="editor-form">
            @csrf <input name="revision" type="hidden" value="{{ $record->revision }}">
            <label>Arte <select name="art" required><option value="">Selecione</option>
                @foreach ($versions->where('kind', 'art')->where('state', 'ready')->where('rights_state', 'approved') as $option)
                    <option value="{{ $option->id }}">{{ $option->id }}</option>
                @endforeach
            </select></label>
            @if ($record->type === 'film')
                <label>Vídeo <select name="video" required><option value="">Selecione</option>
                    @foreach ($versions->where('kind', 'video')->where('state', 'ready')->where('rights_state', 'approved') as $option)
                        <option value="{{ $option->id }}">{{ $option->id }}</option>
                    @endforeach
                </select></label>
            @endif
            <button>Publicar obra</button>
        </form>
        @if ($record->published_at && !$record->withdrawn_at)
            <form method="post" action="{{ url($base.'/withdraw') }}">
                @csrf <input name="revision" type="hidden" value="{{ $record->revision }}"><button>Retirar obra</button>
            </form>
        @endif
    @endcan
@endsection
