@extends('layout')

@section('title', isset($channel) ? 'Cinne TV · '.$viewing->name : $viewing->name)
@section('body-class', 'watch-shell')

@push('head')
    @vite('resources/js/player.js')
@endpush

@section('shell')
    <main class="player-stage" tabindex="0" data-player data-authorize="{{ route('playback.authorize', $viewing->active_video_id) }}"
        data-entry="{{ $viewing->id }}" data-legacy="{{ $viewing->legacy_id ?? '' }}"
        @isset($channel) data-tv="{{ route('catalog.tv') }}" data-tv-position="{{ $channel['position'] }}" data-tv-remaining="{{ $channel['remaining'] }}" @endisset>
        <video playsinline preload="none" poster="{{ route('catalog.art', $title->active_art_id) }}" aria-labelledby="page-heading"></video>
        <canvas class="player-frame" data-player-frame aria-hidden="true" hidden></canvas>
        <header class="player-heading">
            @php($return = isset($channel) ? route('catalog.home') : (isset($viewing->season_number) ? route('catalog.title', ['slug' => $title->slug, 'temporada' => $viewing->season_number, 'pagina' => request()->integer('pagina', 1) > 1 ? request()->integer('pagina') : null]).'#episodes-title' : route('catalog.title', $title->slug)))
            <a class="btn player-back" href="{{ $return }}"><x-icon name="arrow" /> Voltar<span class="sr-only">{{ isset($channel) ? ' ao início' : ' para a ficha' }}</span></a>
            <h1 id="page-heading" tabindex="-1">{{ $viewing->name }}</h1>
        </header>
        <div class="player-start">
            <div class="player-loading" data-player-loading>
                <span class="player-spinner" aria-hidden="true"></span>
                <p role="status" data-player-loading-label>Preparando reprodução…</p>
            </div>
            <button class="btn primary" type="button" data-start hidden><x-icon name="play" /><span data-start-label>Reproduzir</span></button>
            <p role="status" data-player-status></p>
        </div>
        <div class="player-controls" role="group" aria-label="Controles de reprodução" hidden data-player-controls>
            <button class="icon player-play" type="button" data-player-toggle aria-label="Reproduzir" aria-keyshortcuts="K"><x-icon name="play" class="viewer-play" /><x-icon name="pause" class="viewer-pause" /></button>
            <div class="player-audio">
                <button class="icon player-mute" type="button" data-player-mute aria-label="Silenciar" aria-pressed="false" aria-keyshortcuts="M"><x-icon name="volume" class="viewer-volume" /><x-icon name="muted" class="viewer-muted" /></button>
                <input class="player-range" type="range" min="0" max="1" step="0.05" value="1" data-player-volume aria-label="Volume">
            </div>
            <div class="player-timeline">
                @isset($channel)
                    <span class="tv-live">Ao vivo</span>
                    <span class="tv-next">A seguir: <span data-tv-next>{{ $channel['upNext'] }}</span></span>
                @else
                    <input class="player-range" type="range" min="0" max="0" step="0.1" value="0" data-player-seek aria-label="Posição da reprodução" disabled>
                    <span class="player-time" aria-hidden="true" data-player-time>0:00</span>
                @endisset
            </div>
            <button class="icon player-captions" type="button" data-player-captions aria-label="Legendas" aria-pressed="false" aria-keyshortcuts="C" hidden><x-icon name="captions" /></button>
            @unless (isset($channel))
                <div class="player-skip" role="group" aria-label="Avanço e retrocesso">
                    <button class="icon" type="button" data-seek-offset="-10" aria-label="Voltar 10 segundos" title="Voltar 10 segundos" disabled>−10</button>
                    <button class="icon" type="button" data-seek-offset="10" aria-label="Avançar 10 segundos" title="Avançar 10 segundos" disabled>+10</button>
                </div>
            @endunless
            <details class="player-settings">
                <summary class="icon" aria-label="Opções de reprodução"><x-icon name="settings" /></summary>
                <div class="player-settings-panel">
                    <small data-player-audio hidden></small>
                    @unless (isset($channel))
                        <label>Velocidade <select data-player-rate><option value="0.75">0,75×</option><option value="1" selected>Normal</option><option value="1.25">1,25×</option><option value="1.5">1,5×</option><option value="2">2×</option></select></label>
                    @endunless
                    <label hidden data-quality-label>Qualidade <select data-quality><option value="-1">Automática</option></select></label>
                </div>
            </details>
            <button class="icon" type="button" data-player-fullscreen aria-label="Tela cheia" aria-keyshortcuts="F"><x-icon name="fullscreen" /></button>
        </div>
        @isset($nextEpisode)
            <section class="player-next" aria-labelledby="next-episode-title" data-player-next hidden>
                <p class="player-next-meta">A seguir · T{{ $nextEpisode->season_number }} E{{ $nextEpisode->number }}</p>
                <h2 id="next-episode-title">{{ $nextEpisode->name }}</h2>
                <p class="player-next-countdown" role="timer" data-next-countdown></p>
                <div class="player-next-actions">
                    <button class="btn" type="button" data-next-cancel>Cancelar</button>
                    <a class="btn primary" href="{{ route('watch.episode', ['slug' => $title->slug, 'episode' => $nextEpisode->id]) }}" data-next-play><x-icon name="play" /> Próximo episódio</a>
                </div>
            </section>
        @endisset
    </main>
@endsection
