@php
    $canUploadEpisode = $vod->enabled() && Gate::allows('editorial', 'editor');
    $canPublishEpisode = Gate::allows('editorial', 'publisher');
    $episodeVideoStatuses = $videoStatuses->whereNotNull('episode_id')->groupBy('episode_id');
    $focusedEpisode = $videoStatuses->firstWhere('id', request()->query('envio'))?->episode_id;
    $maxEpisodeBytes = $vod->uploadLimit();
@endphp
<details class="editorial-disclosure" id="temporadas" @if ($focusedEpisode !== null || old('season_id') || $errors->has('number') || request()->has('pagina-episodios')) open @endif>
    <summary>Temporadas e episódios <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
    <div class="editorial-panel-body editorial-stack">
        @if ($episodePages)
            @include('admin.pagination', ['paginator' => $episodePages])
        @endif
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
                @foreach ($episodesBySeason->get($season->id, []) as $episode)
                    @if ($canUploadEpisode || $canPublishEpisode || $episodeVideoStatuses->has($episode->id))
                        <details class="editorial-disclosure" id="episodio-{{ $episode->id }}" @if ($focusedEpisode === $episode->id) open @endif>
                            <summary>{{ $episode->number }} · {{ $episode->name }} <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
                            @if ($episodeVideoStatuses->has($episode->id))
                                <div class="editorial-panel-body editorial-stack">
                                    @foreach ($episodeVideoStatuses->get($episode->id) as $version)
                                        @include('admin.media-processing-status', ['version' => $version])
                                    @endforeach
                                </div>
                            @endif
                            @if ($canUploadEpisode)
                                <form method="post" action="{{ route('admin.upload.store', $record->id) }}" class="editorial-form editorial-file-form"
                                    data-editorial-upload data-max-bytes="{{ $maxEpisodeBytes }}" data-video-name-field="source_ref">
                                    @csrf
                                    <input type="hidden" name="kind" value="video">
                                    <input type="hidden" name="episode_id" value="{{ $episode->id }}">
                                    <x-editorial-video-field :max-bytes="$maxEpisodeBytes" label="Arquivo do episódio" required />
                                    <button class="btn editorial-compact" type="submit" data-save-title><span>Enviar vídeo</span></button>
                                    @include('admin.upload-feedback')
                                </form>
                            @endif
                            @if ($canPublishEpisode)
                                @php($episodePublished = $episode->published_at && !$episode->withdrawn_at)
                                @php($episodeVideo = $episodeVideos->get($episode->id))
                                @php($canPublishVideo = $seasonPublished && $episodeVideo !== null && (!$episodePublished || $episode->active_video_id !== $episodeVideo->id))
                                <form method="post" action="{{ url($base.'/episodes/'.$episode->id) }}" class="editorial-form">
                                    @csrf
                                    <input name="revision" type="hidden" value="{{ $episode->revision }}">
                                    @if ($canPublishVideo && !$episodeVideoStatuses->get($episode->id)?->contains('id', $episodeVideo->id))
                                        <p class="editorial-publish-pending">Vídeo pronto: {{ $episodeVideo->source_ref }}</p>
                                    @elseif (!$episodePublished && $episodeVideo !== null && !$seasonPublished)
                                        <p class="editorial-publish-pending">Publique a temporada antes do episódio.</p>
                                    @elseif (!$episodePublished && $episodeVideo === null && !$episodeVideoStatuses->has($episode->id))
                                        <p class="editorial-publish-pending">Envie um vídeo e aguarde o processamento.</p>
                                    @endif
                                    <div class="editorial-publish-actions">
                                        @if ($episodePublished)
                                            <button class="btn editorial-compact editorial-danger" type="submit" name="video" value="">Retirar episódio</button>
                                        @endif
                                        @if (!$episodePublished || $canPublishVideo)
                                            <button class="btn primary editorial-compact" type="submit" name="video" value="{{ $episodeVideo?->id }}" @disabled(!$canPublishVideo)>
                                                {{ $episodePublished ? 'Publicar novo vídeo' : 'Publicar episódio' }}
                                            </button>
                                        @endif
                                    </div>
                                </form>
                            @endif
                        </details>
                    @else
                        <p class="editorial-episode-name" id="episodio-{{ $episode->id }}">{{ $episode->number }} · {{ $episode->name }}</p>
                    @endif
                @endforeach
                @can('editorial', 'editor')
                    @php($retryEpisode = (string) old('season_id') === (string) $season->id)
                    <details class="editorial-disclosure" @if ($retryEpisode) open @endif>
                        <summary><x-icon name="plus" /> Novo episódio <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
                        <form method="post" action="{{ url($base.'/episodes') }}" class="editorial-form editorial-file-form"
                            @if ($canUploadEpisode) data-editorial-upload data-max-bytes="{{ $maxEpisodeBytes }}" data-optional-video @endif>
                            @csrf
                            <input name="season_id" type="hidden" value="{{ $season->id }}">
                            <div class="editorial-form-grid editorial-form-grid-two">
                                <label>Número do episódio <input name="number" value="{{ $retryEpisode ? old('number') : '' }}" type="number" min="1" max="999" required></label>
                                <label>Duração em segundos <input name="duration_seconds" value="{{ $retryEpisode ? old('duration_seconds') : '' }}" type="number" min="1" max="86400" required></label>
                            </div>
                            <label>Título <input name="name" value="{{ $retryEpisode ? old('name') : '' }}" required maxlength="255"></label>
                            <label>Sinopse <textarea name="synopsis" maxlength="4000">{{ $retryEpisode ? old('synopsis') : '' }}</textarea></label>
                            @if ($canUploadEpisode)
                                <x-editorial-video-field :max-bytes="$maxEpisodeBytes" label="Arquivo do episódio (opcional)" />
                            @endif
                            <button class="btn editorial-compact" type="submit" data-save-title><span>Criar episódio</span></button>
                            @if ($canUploadEpisode)
                                @include('admin.upload-feedback')
                            @endif
                        </form>
                    </details>
                @endcan
            </section>
        @empty
            <p class="editorial-muted">Nenhuma temporada cadastrada.</p>
        @endforelse
    </div>
</details>
