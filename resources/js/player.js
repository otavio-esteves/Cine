import { playbackDefaults, readLocal, writeLocal } from './library.js';
import hlsWorkerPath from 'hls.js/dist/hls.worker.js?url';
import '../css/player-next.css';

const { document, location } = globalThis;
const root = document.querySelector('[data-player]');
const BUFFERING_DELAY = 300;
const STALL_TIMEOUT = 5000;
const CONNECTION_TIMEOUT = 8000;
const MAX_RETRIES = 3;
const CONTROLS_IDLE_TIMEOUT = 3500;
const QUALITY_FRAME_WINDOW = 2500;
const QUALITY_RECOVERY_WINDOWS = 8;
const MAX_QUALITY_RECOVERY_WINDOWS = 32;
const QUALITY_RECOVERY_BUFFER = 4;
const BUFFERED_WAIT_WINDOW = 8000;
const TICKET_REFRESH_MARGIN = 10000;
const NEXT_EPISODE_DELAY = 8000;
const NEXT_EPISODE_AUDIO_KEY = 'cine.nextEpisodeAudio';
const SIGNED_MEDIA_PATH = /^(\/vod\/play\/[^/]+\/)\d+\/[a-f0-9]{64}\//;
const ORIGINAL_AUDIO = { 'ec-3': 'Dolby Digital Plus', 'ac-3': 'Dolby Digital', 'mp4a.40.2': 'AAC' };

function deliveryUrl(value, prefix) {
    const url = new globalThis.URL(value, location.origin);
    if (url.origin !== location.origin || !url.pathname.startsWith(prefix)) throw new Error('URL inválida');
    return url.href;
}

function saveNextEpisodeAudio(next, video) {
    try {
        globalThis.sessionStorage.setItem(NEXT_EPISODE_AUDIO_KEY, JSON.stringify({
            path: next.pathname, muted: video.muted, volume: video.volume, savedAt: Date.now(),
        }));
    } catch {
        // Navigation still works when session storage is unavailable.
    }
}

function restoreNextEpisodeAudio(video) {
    try {
        const stored = globalThis.sessionStorage.getItem(NEXT_EPISODE_AUDIO_KEY);
        globalThis.sessionStorage.removeItem(NEXT_EPISODE_AUDIO_KEY);
        const audio = JSON.parse(stored);
        if (audio?.path !== location.pathname || Date.now() - audio.savedAt > 30000) return false;
        video.muted = audio.muted;
        video.volume = audio.volume;
        return true;
    } catch {
        return false;
    }
}

function initNextEpisode(player, video, toggle) {
    const panel = player.querySelector('[data-player-next]');
    if (!panel) return;
    const next = panel.querySelector('[data-next-play]');
    const cancel = panel.querySelector('[data-next-cancel]');
    const countdown = panel.querySelector('[data-next-countdown]');
    let timer;

    function dismiss() {
        globalThis.clearTimeout(timer);
        panel.hidden = true;
    }

    function cancelAdvance() {
        dismiss();
        toggle.focus({ preventScroll: true });
    }

    video.addEventListener('ended', () => {
        if (!video.ended || !panel.hidden) return;
        const deadline = globalThis.performance.now() + NEXT_EPISODE_DELAY;
        panel.hidden = false;

        function tick() {
            const remaining = deadline - globalThis.performance.now();
            if (remaining <= 0) {
                dismiss();
                if (video.ended) {
                    saveNextEpisodeAudio(next, video);
                    location.assign(next.href);
                }
                return;
            }
            countdown.textContent = `Reprodução automática em ${Math.ceil(remaining / 1000)} s`;
            timer = globalThis.setTimeout(tick, remaining % 1000 || 1000);
        }

        tick();
        if (!document.hidden) cancel.focus({ preventScroll: true });
    });
    cancel.addEventListener('click', cancelAdvance);
    next.addEventListener('click', event => {
        if (!event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) saveNextEpisodeAudio(next, video);
        dismiss();
    });
    player.addEventListener('keydown', event => {
        if (!panel.hidden && event.key === 'Escape') {
            event.preventDefault();
            cancelAdvance();
        }
    });
    for (const event of ['play', 'seeking', 'emptied']) video.addEventListener(event, dismiss);
    globalThis.addEventListener('pagehide', dismiss);
}

function init(player) {
    const video = player.querySelector('video');
    const frame = player.querySelector('[data-player-frame]');
    const frameContext = frame.getContext('2d', { alpha: false });
    const button = player.querySelector('[data-start]');
    const startLabel = button.querySelector('[data-start-label]');
    const heading = player.querySelector('.player-heading');
    const chrome = player.querySelector('[data-player-controls]');
    const toggle = player.querySelector('[data-player-toggle]');
    const seek = player.querySelector('[data-player-seek]');
    const seekOffsets = player.querySelectorAll('[data-seek-offset]');
    const time = player.querySelector('[data-player-time]');
    const mute = player.querySelector('[data-player-mute]');
    const volume = player.querySelector('[data-player-volume]');
    const captions = player.querySelector('[data-player-captions]');
    const fullscreen = player.querySelector('[data-player-fullscreen]');
    const settings = player.querySelector('.player-settings');
    const quality = player.querySelector('[data-quality]');
    const qualityLabel = player.querySelector('[data-quality-label]');
    const audioLabel = player.querySelector('[data-player-audio]');
    const loading = player.querySelector('[data-player-loading]');
    const loadingLabel = player.querySelector('[data-player-loading-label]');
    const status = player.querySelector('[data-player-status]');
    let authorize = new globalThis.URL(player.dataset.authorize, location.origin);
    const live = player.dataset.tv ? {
        url: player.dataset.tv,
        position: Number(player.dataset.tvPosition),
        remaining: Number(player.dataset.tvRemaining),
        started: Date.now(),
        timer: undefined,
        request: undefined,
    } : null;
    const qualityState = {
        preference: '-1',
        ceiling: Infinity,
        levels: [],
        activeLevel: -1,
        played: false,
        frameSample: null,
        badFrameWindows: 0,
        goodFrameWindows: 0,
        recoveryWindows: QUALITY_RECOVERY_WINDOWS,
        triedHigherQuality: false,
        lastBufferedWait: null,
    };
    const activeControls = globalThis.CSS.supports('selector(select:open)') ? 'input:active, select:open' : 'input:active';
    let engine;
    let request;
    let version;
    let expires = 0;
    let captionExpiry = 0;
    let lastSave = 0;
    let resume = null;
    let sourceReady = false;
    let playWanted = false;
    let bufferingTimer;
    let stallTimer;
    let retryTimer;
    let controlsTimer;
    let retries = 0;
    let retryPosition = null;
    let selectedQuality = '-1';
    let nativeSource;
    let nativeFallback = false;
    const unavailableAudio = new Set();
    let selectedAudio;
    let lastVolume = video.volume || 1;
    let continueEpisode = !live && restoreNextEpisodeAudio(video);
    if (live) video.muted = readLocal('tvMuted', playbackDefaults.tvMuted) === true;

    const liveElapsed = () => Math.max(0, Date.now() - live.started) / 1000;

    async function switchProgram() {
        if (live.request) return;
        const attempt = new globalThis.AbortController();
        live.request = attempt;
        if (playWanted) setLoading('Sintonizando…');
        try {
            const response = await globalThis.fetch(live.url, {
                headers: { Accept: 'application/json' },
                signal: globalThis.AbortSignal.any([attempt.signal, globalThis.AbortSignal.timeout(CONNECTION_TIMEOUT)]),
            });
            if (response.status === 404) { location.replace(live.url); return; }
            if (!response.ok) throw new Error('Programação indisponível');
            const program = await response.json();
            if (attempt.signal.aborted) return;

            live.position = program.position;
            live.remaining = program.remaining;
            live.started = Date.now();
            resetAutomaticQuality();
            nativeFallback = false;
            authorize = new globalThis.URL(deliveryUrl(program.authorize, '/playback/'));
            if (video.hasAttribute('poster')) video.poster = deliveryUrl(program.poster, '/art/');
            heading.querySelector('h1').textContent = program.name;
            player.querySelector('[data-tv-next]').textContent = program.upNext;
            document.title = 'Cinne TV · ' + program.name;
            retries = 0;
            retryPosition = null;
            unavailableAudio.clear();
            qualityState.preference = '-1';
            void load('Sintonizando…');
        } catch {
            if (!attempt.signal.aborted) live.timer = globalThis.setTimeout(switchProgram, 3000);
        } finally {
            if (live.request === attempt) live.request = undefined;
        }
    }

    function scheduleProgram() {
        globalThis.clearTimeout(live.timer);
        const delay = (live.remaining - liveElapsed()) * 1000;
        if (delay <= 0) { void switchProgram(); return false; }
        live.timer = globalThis.setTimeout(scheduleProgram, delay);
        return true;
    }

    function syncLivePosition() {
        if (!live || !scheduleProgram() || !Number.isFinite(video.duration) || video.duration <= 0) return;
        const position = Math.min(live.position + liveElapsed(), Math.max(0, video.duration - 0.1));
        if (Math.abs(video.currentTime - position) > 1) video.currentTime = position;
    }

    function scheduleControlsHide() {
        globalThis.clearTimeout(controlsTimer);
        if (chrome.hidden || !playWanted || video.paused || player.hasAttribute('data-controls-idle')) return;
        controlsTimer = globalThis.setTimeout(() => {
            if (video.paused || !playWanted) return;
            const focused = document.activeElement;
            if (chrome.querySelector(activeControls)
                || ((heading.contains(focused) || chrome.contains(focused)) && focused.matches(':focus-visible'))) {
                scheduleControlsHide();
                return;
            }
            if (heading.contains(focused) || chrome.contains(focused)) {
                player.focus({ preventScroll: true });
            }
            settings.open = false;
            player.setAttribute('data-controls-idle', '');
            heading.inert = true;
            chrome.inert = true;
        }, CONTROLS_IDLE_TIMEOUT);
    }

    function showControls() {
        if (player.hasAttribute('data-controls-idle')) {
            player.removeAttribute('data-controls-idle');
            heading.inert = false;
            chrome.inert = false;
        }
        scheduleControlsHide();
    }

    function holdFrame() {
        if (!frameContext || !frame.hidden || !sourceReady || video.seeking || video.readyState < video.HAVE_CURRENT_DATA
            || !video.videoWidth || !video.videoHeight) return;
        const scale = Math.min(1, 1280 / Math.max(video.videoWidth, video.videoHeight));
        const width = Math.max(1, Math.round(video.videoWidth * scale));
        const height = Math.max(1, Math.round(video.videoHeight * scale));
        if (frame.width !== width || frame.height !== height) {
            frame.width = width;
            frame.height = height;
        }
        try {
            frameContext.drawImage(video, 0, 0, width, height);
            frame.hidden = false;
        } catch {
            // Some media decoders cannot expose their current frame to the canvas.
        }
    }

    function showVideoFrame() {
        if (video.readyState < video.HAVE_CURRENT_DATA || video.seeking) return;
        video.removeAttribute('poster');
        frame.hidden = true;
    }

    function setLoading(message = '') {
        globalThis.clearTimeout(bufferingTimer);
        bufferingTimer = undefined;
        if (message) holdFrame();
        loading.hidden = !message;
        if (loadingLabel.textContent !== message) loadingLabel.textContent = message;
    }

    function showBuffering() {
        if (loading.hidden) setLoading('Carregando vídeo…');
    }

    function showQualities(levels) {
        for (const [index, level] of levels.entries()) {
            const height = level.height ? String(level.height) + 'p' : 'Variante ' + (index + 1);
            const path = new globalThis.URL(level.url, location.origin).pathname;
            // The signed directory and order of variants can change on reconnect.
            const name = path.split('/').pop();
            const original = level.original || name === 'original.m3u8';
            quality.add(new globalThis.Option(original ? 'Original · ' + height : height, name));
        }
        qualityState.levels = levels;
        selectedQuality = qualityState.preference;
        syncQuality();
        if (quality.selectedIndex === -1) {
            recover();
            return false;
        }
        qualityLabel.hidden = levels.length < 2 && selectedQuality === '-1';
        return true;
    }

    function syncQuality() {
        const automatic = selectedQuality === '-1';
        const height = engine ? qualityState.levels[qualityState.activeLevel]?.height : video.videoHeight;
        quality.options[0].textContent = automatic && height ? `Automática · ${height}p` : 'Automática';
        quality.value = automatic ? '-1' : selectedQuality;
    }

    function bestLevel(ceiling) {
        return qualityState.levels.reduce((best, level, index) => {
            const height = level.height || 0;
            if (height > ceiling) return best;
            return best === -1 || height >= (qualityState.levels[best].height || 0) ? index : best;
        }, -1);
    }

    function qualityCap() {
        return qualityState.ceiling === Infinity ? -1 : bestLevel(qualityState.ceiling);
    }

    function resetFrameMonitor() {
        qualityState.frameSample = null;
        qualityState.badFrameWindows = 0;
        qualityState.goodFrameWindows = 0;
    }

    function resetQualityMonitor() {
        resetFrameMonitor();
        qualityState.lastBufferedWait = null;
    }

    function resetAutomaticQuality() {
        qualityState.ceiling = Infinity;
        qualityState.recoveryWindows = QUALITY_RECOVERY_WINDOWS;
        qualityState.triedHigherQuality = false;
        resetQualityMonitor();
    }

    function setQualityCeiling(ceiling) {
        qualityState.ceiling = ceiling;
        resetQualityMonitor();
        if (engine) engine.autoLevelCapping = qualityCap();
        else changeQuality();
    }

    function lowerAutomaticQuality() {
        const height = engine ? qualityState.levels[qualityState.activeLevel]?.height : video.videoHeight;
        const lower = height > 0 ? bestLevel(Math.min(height, qualityState.ceiling) - 1) : -1;
        if (lower < 0) return;
        if (qualityState.triedHigherQuality) {
            qualityState.recoveryWindows = Math.min(qualityState.recoveryWindows * 2, MAX_QUALITY_RECOVERY_WINDOWS);
            qualityState.triedHigherQuality = false;
        }
        setQualityCeiling(qualityState.levels[lower].height);
        if (engine) engine.nextLevel = -1;
    }

    function bufferedAhead() {
        const position = video.currentTime;
        const buffered = video.buffered;
        for (let index = 0; index < buffered.length; index++) {
            if (buffered.start(index) <= position && position < buffered.end(index)) return buffered.end(index) - position;
        }
        return 0;
    }

    function monitorBufferedWait() {
        if (selectedQuality !== '-1' || qualityState.levels.length < 2 || !qualityState.played
            || !playWanted || video.paused || video.seeking || document.hidden || bufferedAhead() < 1) return;
        // A decoder can stall with media already buffered before reporting enough dropped frames.
        const now = globalThis.performance.now();
        const previous = qualityState.lastBufferedWait;
        qualityState.lastBufferedWait = now;
        if (previous !== null && now - previous <= BUFFERED_WAIT_WINDOW) lowerAutomaticQuality();
    }

    function tryHigherAutomaticQuality() {
        if (bufferedAhead() < QUALITY_RECOVERY_BUFFER) return;
        if (!engine) {
            qualityState.triedHigherQuality = true;
            setQualityCeiling(Infinity);
            return;
        }

        const next = qualityState.levels.reduce((best, level, index, levels) => {
            if (!(level.height > qualityState.ceiling)) return best;
            return best === -1 || level.height < levels[best].height ? index : best;
        }, -1);
        if (next === -1) return;
        // Leave fragment timing and bitrate peaks to HLS.js when it chooses the next segment.
        if (!(engine.bandwidthEstimate >= engine.levels[next]?.averageBitrate)) return;

        const height = qualityState.levels[next].height;
        qualityState.triedHigherQuality = true;
        setQualityCeiling(qualityState.levels.some(level => level.height > height) ? height : Infinity);
    }

    function monitorFrameDrops() {
        if (selectedQuality !== '-1' || qualityState.levels.length < 2 || !qualityState.played || video.paused || video.seeking
            || document.hidden || video.readyState < video.HAVE_FUTURE_DATA || !video.getVideoPlaybackQuality) return;
        const time = globalThis.performance.now();
        const previous = qualityState.frameSample;
        if (previous && time - previous.time < QUALITY_FRAME_WINDOW) return;
        const { totalVideoFrames, droppedVideoFrames } = video.getVideoPlaybackQuality();
        qualityState.frameSample = { time, totalVideoFrames, droppedVideoFrames };
        if (!previous) return;
        const frames = totalVideoFrames - previous.totalVideoFrames;
        const dropped = droppedVideoFrames - previous.droppedVideoFrames;
        const ratio = frames >= 30 && dropped >= 0 ? dropped / frames : NaN;
        qualityState.badFrameWindows = ratio >= 0.1 ? qualityState.badFrameWindows + 1 : 0;
        if (qualityState.badFrameWindows >= 2) {
            lowerAutomaticQuality();
        } else if (qualityState.ceiling !== Infinity) {
            const goodWindows = qualityState.goodFrameWindows + (ratio < 0.05 ? 1 : -1);
            qualityState.goodFrameWindows = Math.max(0, Math.min(goodWindows, qualityState.recoveryWindows));
            if (qualityState.goodFrameWindows >= qualityState.recoveryWindows) tryHigherAutomaticQuality();
        }
    }

    async function playbackManifest(url, signal) {
        const response = await globalThis.fetch(url, { signal, credentials: 'same-origin' });
        if (!response.ok) throw new Error('Acesso recusado');
        const manifest = await response.text();
        const entries = manifest.matchAll(/^#EXT-X-STREAM-INF:[^\r\n]*\bRESOLUTION=\d+x(\d+)[^\r\n]*\r?\n(leve\.m3u8|original\.m3u8)[ \t]*\r?$/gm);
        const levels = [...entries].map(([, height, path]) => ({
            height: Number(height), original: path === 'original.m3u8',
            url: deliveryUrl(new globalThis.URL(path, url), '/vod/play/'),
        }));
        const audio = [...manifest.matchAll(/^#EXT-X-SESSION-DATA:DATA-ID="com\.cine\.(original|surround)-audio",VALUE="([\w.-]+),(\d+)"\r?$/gm)]
            .map(([, kind, codec, channels]) => ({ kind, codec, channels: Number(channels) }));
        return { levels, audio };
    }

    function supportsAudio(codec, native) {
        const mediaType = `audio/mp4; codecs="${codec}"`;
        const mediaSource = globalThis.MediaSource ?? globalThis.ManagedMediaSource;
        return native ? Boolean(video.canPlayType(mediaType)) : mediaSource?.isTypeSupported(mediaType) === true;
    }

    function chooseAudio(tracks, native) {
        return tracks.find(({ kind, codec }) => !unavailableAudio.has(kind)
            && Object.hasOwn(ORIGINAL_AUDIO, codec) && supportsAudio(codec, native));
    }

    function applyNativeQuality() {
        const { url, levels } = nativeSource;
        holdFrame();
        const level = selectedQuality === '-1' ? qualityCap() : quality.selectedIndex - 1;
        video.src = levels[level]?.url ?? url;
        if (resume !== null) video.currentTime = resume;
    }

    function cleanup() {
        holdFrame();
        sourceReady = false;
        qualityState.played = false;
        qualityState.activeLevel = -1;
        resetQualityMonitor();
        setLoading();
        globalThis.clearTimeout(stallTimer);
        globalThis.clearTimeout(retryTimer);
        globalThis.clearTimeout(controlsTimer);
        retryTimer = undefined;
        request?.abort();
        engine?.destroy();
        engine = undefined;
        nativeSource = undefined;
        video.pause();
        video.removeAttribute('src');
        video.querySelectorAll('track').forEach(track => track.remove());
        quality.replaceChildren(new globalThis.Option('Automática', '-1'));
        qualityLabel.hidden = true;
        audioLabel.hidden = true;
        captions.hidden = true;
        captions.disabled = false;
        captions.setAttribute('aria-pressed', 'false');
        video.load();
    }

    function fail() {
        cleanup();
        playWanted = false;
        chrome.hidden = true;
        showControls();
        status.textContent = 'A reprodução está indisponível. Tente novamente ou volte ao catálogo.';
        button.hidden = false;
        startLabel.textContent = 'Tentar novamente';
        button.disabled = false;
    }

    function viewingState() {
        const stored = readLocal('viewing', {});
        return stored && typeof stored === 'object' && !Array.isArray(stored) ? stored : {};
    }

    function persist(finished = video.ended) {
        if (live || !version || !Number.isFinite(video.duration) || video.currentTime < 0) return;
        const stored = viewingState();
        stored[player.dataset.entry] = {
            time: Math.min(video.currentTime, video.duration), duration: video.duration,
            finished, updated: Date.now(), version,
        };
        writeLocal('viewing', stored);
    }

    async function beginPlayback(attempt) {
        syncLivePosition();
        button.hidden = true;
        if (video.readyState < video.HAVE_FUTURE_DATA) showBuffering();
        watchPlayback();
        let error = await video.play().catch(reason => reason);
        if (attempt.signal.aborted || !playWanted) return;
        if (continueEpisode && error?.name === 'NotAllowedError' && !video.muted) {
            video.muted = true;
            error = await video.play().catch(reason => reason);
            if (error) video.muted = false;
        }
        continueEpisode = false;
        if (attempt.signal.aborted || !playWanted) return;
        if (error?.name === 'NotAllowedError') {
            playWanted = false;
            globalThis.clearTimeout(stallTimer);
            syncPlay();
            setLoading();
            status.textContent = '';
            startLabel.textContent = live && !video.muted ? 'Assistir com som' : 'Reproduzir';
            button.hidden = false;
        } else if (error && error.name !== 'AbortError') {
            recover(error.name === 'NotSupportedError');
        } else if (!error) {
            status.textContent = '';
        }
    }

    async function authorizePlayback(attempt, signal = attempt.signal) {
        const response = await globalThis.fetch(authorize, {
            method: 'POST', credentials: 'same-origin', signal,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        });
        if (!response.ok) throw new Error('Acesso recusado');
        return response.json();
    }

    function loadWithRenewableTicket(attempt, authorization, signedUrl) {
        const original = new globalThis.URL(signedUrl).pathname.match(SIGNED_MEDIA_PATH);
        if (!original) return undefined;
        const versionPrefix = original[1];
        let ticketPrefix = original[0];
        let expiration = Date.parse(authorization.expiresAt);
        let renewal;

        return async (xhr, url) => {
            const media = new globalThis.URL(url, location.origin);
            const signed = media.pathname.match(SIGNED_MEDIA_PATH);
            if (media.origin !== location.origin || signed?.[1] !== versionPrefix) return;

            if (Date.now() >= expiration - TICKET_REFRESH_MARGIN) {
                // Video, audio and playlists share one renewal while keeping their current buffers.
                renewal ??= authorizePlayback(attempt, globalThis.AbortSignal.any([
                    attempt.signal, globalThis.AbortSignal.timeout(CONNECTION_TIMEOUT),
                ])).then(fresh => {
                    const freshUrl = new globalThis.URL(deliveryUrl(fresh.url, '/vod/play/'));
                    const prefix = freshUrl.pathname.match(SIGNED_MEDIA_PATH);
                    const freshExpiration = Date.parse(fresh.expiresAt);
                    if (fresh.versionId !== authorization.versionId || prefix?.[1] !== versionPrefix
                        || !(freshExpiration > Date.now())) throw new Error('Autorização de vídeo inválida');
                    ticketPrefix = prefix[0];
                    expiration = freshExpiration;
                }).finally(() => { renewal = undefined; });
                try {
                    await renewal;
                } catch (error) {
                    if (Date.now() >= expiration || attempt.signal.aborted) throw error;
                }
            }
            media.pathname = ticketPrefix + media.pathname.slice(signed[0].length);
            if (!attempt.signal.aborted) xhr.open('GET', media.href, true);
        };
    }

    function captionError() {
        const element = video.querySelector('track');
        if (element) element.track.mode = 'disabled';
        captionExpiry = 0;
        captions.setAttribute('aria-pressed', 'false');
        status.textContent = 'Legenda indisponível. Tente ativá-la novamente.';
    }

    function installCaptions(authorization, enabled) {
        const item = authorization.tracks[0];
        const track = document.createElement('track');
        track.kind = 'captions';
        track.label = item.label;
        track.srclang = item.language;
        track.src = deliveryUrl(item.url, '/captions/');
        track.default = enabled;
        captionExpiry = Date.parse(authorization.expiresAt);
        track.addEventListener('error', () => {
            if (track.parentNode === video) captionError();
        });
        video.querySelector('track')?.remove();
        video.append(track);
        track.track.mode = enabled ? 'showing' : 'disabled';
    }

    async function load(message = 'Preparando reprodução…') {
        if (live && !scheduleProgram()) return;
        cleanup();
        button.disabled = true;
        button.hidden = true;
        status.textContent = '';
        if (playWanted) setLoading(message);
        const attempt = new globalThis.AbortController();
        request = attempt;
        const connectionTimer = globalThis.setTimeout(() => {
            if (attempt.signal.aborted) return;
            attempt.abort();
            recover();
        }, CONNECTION_TIMEOUT);
        try {
            const authorization = await authorizePlayback(attempt);
            if (attempt.signal.aborted) return;
            version = authorization.versionId;
            expires = Date.parse(authorization.expiresAt);
            const signedUrl = deliveryUrl(authorization.url, '/vod/play/');
            const nativeSupport = video.canPlayType('application/vnd.apple.mpegurl');
            const hls = !nativeSupport || globalThis.MediaSource ? import('hls.js').catch(() => null) : null;
            const { levels, audio } = await playbackManifest(signedUrl, attempt.signal);
            if (attempt.signal.aborted) return;
            const nativeAudio = nativeSupport ? chooseAudio(audio, true) : undefined;
            const prefersNative = nativeSupport && (nativeFallback
                || !globalThis.MediaSource || (nativeAudio && !supportsAudio(nativeAudio.codec, false)));
            let Hls;
            if (!prefersNative) {
                const module = await hls;
                if (attempt.signal.aborted) return;
                if (module?.default.isSupported()) Hls = module.default;
            }
            const native = !Hls && Boolean(nativeSupport);
            if (!native && !Hls) throw new Error('HLS indisponível');
            if (live) resume = live.position + liveElapsed();
            selectedAudio = native ? nativeAudio : chooseAudio(audio, false);
            const url = selectedAudio ? new globalThis.URL(`audio-${selectedAudio.kind}-index.m3u8`, signedUrl).href : signedUrl;
            audioLabel.hidden = audio.length === 0;
            audioLabel.textContent = 'Áudio compatível · AAC';
            if (selectedAudio) {
                const { kind, codec, channels } = selectedAudio;
                const layout = channels === 6 ? ' 5.1' : (channels === 8 ? ' 7.1' : '');
                const label = kind === 'original' ? 'Áudio original' : 'Áudio multicanal';
                audioLabel.textContent = `${label} · ${ORIGINAL_AUDIO[codec]}${layout}`;
            }
            if (authorization.tracks.length) {
                installCaptions(authorization, readLocal('captions', playbackDefaults.captions) === true);
            }
            if (native) {
                if (!showQualities(levels)) return;
                const nativeLevels = selectedAudio ? levels.map(level => ({
                    ...level, url: new globalThis.URL(`audio-${selectedAudio.kind}-${level.original ? 'full' : 'light'}.m3u8`, signedUrl).href,
                })) : levels;
                nativeSource = { url, levels: nativeLevels };
                video.preload = 'auto';
                applyNativeQuality();
            } else {
                const startPosition = resume ?? -1;
                engine = new Hls({
                    startPosition, workerPath: hlsWorkerPath, autoStartLoad: false,
                    xhrSetup: loadWithRenewableTicket(attempt, authorization, signedUrl),
                    backBufferLength: live ? 30 : 45, maxBufferLength: 45, maxMaxBufferLength: 60,
                    preferManagedMediaSource: false, preserveManualLevelOnError: true,
                });
                engine.on(Hls.Events.MANIFEST_PARSED, (_, data) => {
                    if (!showQualities(data.levels.map(level => ({ height: level.height, url: level.url[0] })))) return;
                    engine.startLevel = quality.selectedIndex - 1;
                    if (selectedQuality !== '-1') engine.loadLevel = quality.selectedIndex - 1;
                    engine.autoLevelCapping = qualityCap();
                    engine.startLoad(startPosition);
                });
                engine.on(Hls.Events.LEVEL_SWITCHED, (_, { level }) => {
                    if (qualityState.activeLevel !== level) resetQualityMonitor();
                    qualityState.activeLevel = level;
                    syncQuality();
                });
                engine.on(Hls.Events.ERROR, (_, data) => {
                    if (attempt.signal.aborted || retryTimer !== undefined) return;
                    // HLS.js can switch the load level on error even with a manual level set.
                    if (!engine.autoLevelEnabled && engine.loadLevel !== engine.manualLevel) {
                        engine.stopLoad();
                        recover();
                    } else if (data.fatal) {
                        const mediaError = data.type === Hls.ErrorTypes.MEDIA_ERROR
                            || data.details === Hls.ErrorDetails.MANIFEST_INCOMPATIBLE_CODECS_ERROR;
                        if (nativeSupport && mediaError && !nativeFallback) {
                            nativeFallback = true;
                            recover();
                            return;
                        }
                        recover(mediaError);
                    }
                });
                engine.loadSource(url);
                engine.attachMedia(video);
            }
            globalThis.clearTimeout(connectionTimer);
            sourceReady = true;
            captions.hidden = video.textTracks.length === 0;
            chrome.hidden = false;
            syncPlay();
            if (playWanted) await beginPlayback(attempt);
        } catch (error) {
            if (!attempt.signal.aborted && error.name !== 'AbortError') recover();
        } finally {
            globalThis.clearTimeout(connectionTimer);
            if (request === attempt) button.disabled = false;
        }
    }

    function recover(audioError = false) {
        if (retryTimer !== undefined) return;
        if (selectedAudio && !unavailableAudio.has(selectedAudio.kind) && (audioError || retries >= MAX_RETRIES)) {
            unavailableAudio.add(selectedAudio.kind);
            retries = 0;
        }
        if (retries >= MAX_RETRIES) {
            fail();
            return;
        }
        globalThis.clearTimeout(stallTimer);
        if (playWanted) setLoading('Reconectando…');
        retryTimer = globalThis.setTimeout(() => {
            if (sourceReady && Number.isFinite(video.currentTime)) resume ??= video.currentTime;
            retryPosition ??= resume ?? 0;
            retries++;
            void load('Reconectando…');
        }, retries * 1000);
    }

    function watchPlayback() {
        globalThis.clearTimeout(stallTimer);
        if (!sourceReady || !playWanted || video.ended || document.hidden) return;
        const position = video.currentTime;
        stallTimer = globalThis.setTimeout(() => {
            if (!sourceReady || !playWanted || video.ended || document.hidden) return;
            const advancing = Math.abs(video.currentTime - position) > 0.05;
            if (advancing && (qualityState.played || (!video.seeking && video.readyState >= video.HAVE_CURRENT_DATA))) {
                watchPlayback();
            } else {
                recover();
            }
        }, qualityState.played ? STALL_TIMEOUT : CONNECTION_TIMEOUT);
    }

    function handleBuffering() {
        if (!sourceReady || !playWanted || video.ended || video.readyState >= video.HAVE_FUTURE_DATA
            || !loading.hidden || bufferingTimer !== undefined) return;
        if (nativeSource && Date.now() >= expires) {
            recover();
            return;
        }
        watchPlayback();
        bufferingTimer = globalThis.setTimeout(() => {
            bufferingTimer = undefined;
            if (sourceReady && playWanted && !video.ended && video.readyState < video.HAVE_FUTURE_DATA) showBuffering();
        }, BUFFERING_DELAY);
    }

    const start = () => {
        retries = 0;
        retryPosition = null;
        unavailableAudio.clear();
        playWanted = true;
        showControls();
        void load();
    };
    function changeQuality() {
        if (nativeSource && Date.now() >= expires) {
            resume ??= video.currentTime;
            void load();
        } else if (engine) {
            const level = quality.selectedIndex - 1;
            engine.autoLevelCapping = qualityCap();
            if (level === -1 || level === engine.currentLevel) engine.loadLevel = level;
            else engine.currentLevel = level;
        } else {
            resume ??= video.currentTime;
            showBuffering();
            applyNativeQuality();
            if (playWanted) void beginPlayback(request);
        }
    }

    quality.addEventListener('change', () => {
        if (!sourceReady) return;
        qualityState.preference = quality.value;
        resetAutomaticQuality();
        selectedQuality = quality.value;
        syncQuality();
        changeQuality();
    });
    const playPause = () => {
        playWanted = !playWanted;
        syncPlay();
        if (!playWanted) {
            globalThis.clearTimeout(stallTimer);
            setLoading();
            video.pause();
        } else if (sourceReady) {
            if (nativeSource && Date.now() >= expires && video.readyState < video.HAVE_FUTURE_DATA) recover();
            else void beginPlayback(request);
        } else if (!chrome.hidden) {
            setLoading('Reconectando…');
        }
    };
    button.addEventListener('click', () => { if (sourceReady) playPause(); else start(); });
    const syncVolume = () => {
        if (video.volume > 0) lastVolume = video.volume;
        const level = video.muted ? 0 : video.volume;
        mute.setAttribute('aria-pressed', String(level === 0));
        mute.setAttribute('aria-label', level === 0 ? 'Ativar som' : 'Silenciar');
        volume.value = String(level);
        volume.style.setProperty('--fill', `${Math.round(level * 100)}%`);
    };
    const changeMute = () => {
        if (video.volume === 0) {
            video.volume = lastVolume;
            video.muted = false;
        } else video.muted = !video.muted;
        if (live) writeLocal('tvMuted', video.muted);
    };
    const changeCaptions = async () => {
        const track = video.querySelector('track');
        if (!track || captions.disabled) return;
        status.textContent = '';
        if (track.track.mode === 'showing') {
            track.track.mode = 'hidden';
            return;
        }
        if (Date.now() < captionExpiry - 5000) {
            track.track.mode = 'showing';
            return;
        }
        const attempt = request;
        captions.disabled = true;
        try {
            const fresh = await authorizePlayback(attempt);
            if (attempt.signal.aborted) return;
            if (fresh.versionId !== version || !fresh.tracks.length) {
                captionError();
                captions.hidden = true;
                track.remove();
                return;
            }
            installCaptions(fresh, true);
        } catch {
            if (!attempt.signal.aborted) captionError();
        } finally {
            if (!attempt.signal.aborted) captions.disabled = false;
        }
    };
    const changeFullscreen = () => {
        if (document.fullscreenElement) void document.exitFullscreen().catch(() => {});
        else if (player.requestFullscreen) void player.requestFullscreen().catch(() => {});
        else video.webkitEnterFullscreen?.();
    };
    const clock = value => `${Math.floor(value / 60)}:${String(Math.floor(value % 60)).padStart(2, '0')}`;
    const syncTime = () => {
        if (!seek || !time) return;
        const duration = Number.isFinite(video.duration) ? video.duration : 0;
        const position = Math.min(video.currentTime, duration);
        seek.max = String(duration);
        seek.disabled = duration <= 0;
        for (const offset of seekOffsets) offset.disabled = seek.disabled;
        seek.value = String(position);
        seek.style.setProperty('--fill', duration > 0 ? `${(position / duration * 100).toFixed(3)}%` : '0%');
        time.textContent = `${clock(position)}${duration ? ' / ' + clock(duration) : ''}`;
    };
    const targetTime = value => {
        if (!Number.isFinite(video.duration)) return;
        video.currentTime = Math.max(0, Math.min(video.duration, value));
        syncTime();
    };
    const syncPlay = () => toggle.setAttribute('aria-label', playWanted ? 'Pausar' : 'Reproduzir');
    toggle.addEventListener('click', playPause);
    video.addEventListener('click', () => {
        if (!chrome.hidden && !settings.open && !player.hasAttribute('data-controls-idle')) playPause();
    });
    player.addEventListener('pointermove', event => {
        if (event.pointerType !== 'touch') showControls();
    }, { passive: true });
    for (const event of ['click', 'input', 'change']) player.addEventListener(event, showControls);
    player.addEventListener('wheel', showControls, { passive: true });
    player.addEventListener('focusin', event => { if (event.target !== player) showControls(); });
    document.addEventListener('click', event => {
        if (settings.open && !settings.contains(event.target)) settings.open = false;
    });
    video.addEventListener('play', () => {
        if (sourceReady && !video.paused) {
            playWanted = true;
            watchPlayback();
        }
        syncPlay();
    });
    video.addEventListener('pause', () => {
        if (sourceReady && video.paused && !video.error && !(live && video.ended)) {
            playWanted = false;
            resetQualityMonitor();
            globalThis.clearTimeout(stallTimer);
            setLoading();
            showControls();
        }
        syncPlay();
    });
    video.addEventListener('playing', () => {
        if (!sourceReady || !playWanted || video.error) return;
        qualityState.played = true;
        globalThis.clearTimeout(retryTimer);
        retryTimer = undefined;
        showVideoFrame();
        setLoading();
        watchPlayback();
        scheduleControlsHide();
    });
    video.addEventListener('waiting', () => {
        resetFrameMonitor();
        handleBuffering();
        monitorBufferedWait();
    });
    video.addEventListener('stalled', handleBuffering);
    video.addEventListener('resize', () => { if (nativeSource) syncQuality(); });
    video.addEventListener('seeking', () => {
        resetQualityMonitor();
        if (sourceReady && video.readyState < video.HAVE_CURRENT_DATA) showBuffering();
    });
    video.addEventListener('seeked', () => {
        if (video.paused && !playWanted || video.readyState >= video.HAVE_FUTURE_DATA) {
            showVideoFrame();
            setLoading();
        }
        watchPlayback();
    });
    video.addEventListener('loadeddata', () => {
        if (sourceReady && !playWanted) showVideoFrame();
    });
    mute.addEventListener('click', changeMute);
    volume.addEventListener('input', () => {
        video.volume = Number(volume.value);
        video.muted = false;
        if (live) writeLocal('tvMuted', video.volume === 0);
        syncVolume();
    });
    video.addEventListener('volumechange', syncVolume);
    syncVolume();
    captions.addEventListener('click', changeCaptions);
    fullscreen.hidden = !player.requestFullscreen && !video.webkitEnterFullscreen;
    fullscreen.addEventListener('click', changeFullscreen);
    document.addEventListener('fullscreenchange', () => fullscreen.setAttribute('aria-label', document.fullscreenElement ? 'Sair da tela cheia' : 'Tela cheia'));
    seek?.addEventListener('input', () => targetTime(Number(seek.value)));
    video.addEventListener('durationchange', syncTime);
    const rate = player.querySelector('[data-player-rate]');
    rate?.addEventListener('change', () => { video.playbackRate = Number(rate.value); });
    for (const offset of seekOffsets) {
        offset.addEventListener('click', () => targetTime(video.currentTime + Number(offset.dataset.seekOffset)));
    }
    const shortcuts = { k: playPause, m: changeMute, c: changeCaptions, f: changeFullscreen };
    document.addEventListener('keydown', showControls);
    player.addEventListener('keydown', event => {
        const focused = event.target === player || event.target === video || chrome.contains(event.target);
        if (!focused) return;
        if (chrome.hidden || event.ctrlKey || event.metaKey || event.altKey || event.repeat || event.target.closest?.('input, select, textarea, [contenteditable]')) return;
        const action = shortcuts[event.key.toLowerCase()];
        if (action) { event.preventDefault(); action(); }
    });
    video.addEventListener('loadedmetadata', () => {
        if (live) {
            syncLivePosition();
            resume = null;
            return;
        }
        const stored = viewingState();
        const progress = stored[player.dataset.entry] ?? stored[player.dataset.legacy];
        if (resume === null && readLocal('resumePlayback', playbackDefaults.resumePlayback) && progress && Number.isFinite(progress.time)
            && progress.time < video.duration - 0.5 && !progress.finished
            && (progress.version === version || (!progress.version && Math.abs(progress.duration - video.duration) <= 1))) {
            resume = progress.time;
        }
        if (resume !== null && resume >= 0 && resume < video.duration && video.currentTime !== resume) video.currentTime = resume;
        resume = null;
        video.playbackRate = Number(rate.value);
        syncTime();
        if (!playWanted && !video.seeking) setLoading();
    });
    video.textTracks.addEventListener('change', () => {
        if (video.textTracks.length) {
            const showing = Array.from(video.textTracks).some(track => track.mode === 'showing');
            writeLocal('captions', showing);
            captions.setAttribute('aria-pressed', String(showing));
        }
    });
    video.addEventListener('timeupdate', () => {
        syncTime();
        monitorFrameDrops();
        if (sourceReady && !video.paused && !video.seeking && video.readyState >= video.HAVE_FUTURE_DATA
            && retryPosition !== null && Math.abs(video.currentTime - retryPosition) >= 1) {
            retries = 0;
            retryPosition = null;
        }
        if (Date.now() - lastSave > 3000) {
            persist();
            lastSave = Date.now();
        }
    });
    video.addEventListener('pause', () => persist());
    video.addEventListener('ended', () => {
        if (live) { scheduleProgram(); return; }
        playWanted = false;
        syncPlay();
        globalThis.clearTimeout(stallTimer);
        setLoading();
        showControls();
        persist(true);
    });
    video.addEventListener('error', () => {
        if (sourceReady && !engine) recover([3, 4].includes(video.error?.code));
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) resetQualityMonitor();
        if (live && !document.hidden && playWanted) syncLivePosition();
        watchPlayback();
    });
    globalThis.addEventListener('pagehide', () => {
        if (live) {
            globalThis.clearTimeout(live.timer);
            live.request?.abort();
            live.request = undefined;
        }
        persist(video.ended);
        cleanup();
    });
    globalThis.addEventListener('pageshow', event => { if (event.persisted) start(); });
    initNextEpisode(player, video, toggle);
    start();
}

if (root) init(root);
