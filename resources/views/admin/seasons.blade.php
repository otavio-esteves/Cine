<details class="editorial-disclosure" id="temporadas" @if ($errors->hasAny(['season_id', 'number'])) open @endif>
    <summary>Temporadas e episódios <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
    <div class="editorial-panel-body editorial-stack">
        @can('editorial', 'editor')
            <details class="editorial-disclosure" @if ($errors->has('number') && ! old('season_id')) open @endif>
                <summary><x-icon name="plus" /> Nova temporada <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
                <form method="post" action="{{ url($base.'/seasons') }}" class="editorial-form">
                    @csrf
                    <label>Número da temporada <input name="number" value="{{ old('season_id') ? '' : old('number') }}" type="number" min="1" max="999" required></label>
                    <button class="btn editorial-compact">Criar temporada</button>
                </form>
            </details>
        @endcan
        @forelse ($seasons as $season)
            @php($seasonPublished = $season->published_at && !$season->withdrawn_at)
            <section class="editorial-version">
                <header class="editorial-season-heading">
                    <h3>Temporada {{ $season->number }}</h3>
                    <x-editorial-status :label="$seasonPublished ? 'Publicada' : ($season->withdrawn_at ? 'Retirada' : 'Rascunho')"
                        :tone="$seasonPublished ? 'success' : ($season->withdrawn_at ? 'danger' : 'neutral')" />
                    @can('editorial', 'publisher')
                        <form method="post" action="{{ url($base.'/seasons/'.$season->id) }}">
                            @csrf
                            <button @class(['btn', 'editorial-compact', 'editorial-danger' => $seasonPublished]) name="visible" value="{{ $seasonPublished ? 0 : 1 }}">
                                {{ $seasonPublished ? 'Retirar temporada' : 'Publicar temporada' }}
                            </button>
                        </form>
                    @endcan
                </header>
                @foreach ($episodes->where('season_id', $season->id) as $episode)
                    @can('editorial', 'publisher')
                        <details class="editorial-disclosure">
                            <summary>{{ $episode->number }} · {{ $episode->name }} <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
                            <form method="post" action="{{ url($base.'/episodes/'.$episode->id) }}" class="editorial-form">
                                @csrf
                                <input name="revision" type="hidden" value="{{ $episode->revision }}">
                                <label>Versão de vídeo <select name="video"><option value="">Retirar episódio</option>
                                    @foreach ($versions->where('episode_id', $episode->id)->where('state', 'ready') as $option)
                                        <option value="{{ $option->id }}" @selected($episode->active_video_id === $option->id)>{{ $option->source_ref }}</option>
                                    @endforeach
                                </select></label>
                                <button class="btn editorial-compact">Aplicar decisão</button>
                            </form>
                        </details>
                    @else
                        <p class="editorial-episode-name">{{ $episode->number }} · {{ $episode->name }}</p>
                    @endcan
                @endforeach
                @can('editorial', 'editor')
                    @php($retryEpisode = (string) old('season_id') === (string) $season->id)
                    <details class="editorial-disclosure" @if ($retryEpisode) open @endif>
                        <summary><x-icon name="plus" /> Novo episódio <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
                        <form method="post" action="{{ url($base.'/episodes') }}" class="editorial-form">
                            @csrf
                            <input name="season_id" type="hidden" value="{{ $season->id }}">
                            <div class="editorial-form-grid editorial-form-grid-two">
                                <label>Número do episódio <input name="number" value="{{ $retryEpisode ? old('number') : '' }}" type="number" min="1" max="999" required></label>
                                <label>Duração em segundos <input name="duration_seconds" value="{{ $retryEpisode ? old('duration_seconds') : '' }}" type="number" min="1" max="86400" required></label>
                            </div>
                            <label>Título <input name="name" value="{{ $retryEpisode ? old('name') : '' }}" required maxlength="255"></label>
                            <label>Sinopse <textarea name="synopsis" maxlength="4000">{{ $retryEpisode ? old('synopsis') : '' }}</textarea></label>
                            <button class="btn editorial-compact">Criar episódio</button>
                        </form>
                    </details>
                @endcan
            </section>
        @empty
            <p class="editorial-muted">Nenhuma temporada cadastrada.</p>
        @endforelse
    </div>
</details>
