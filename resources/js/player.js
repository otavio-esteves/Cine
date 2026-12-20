import { playbackDefaults, readLocal, writeLocal } from './library.js';

const { document, location } = globalThis;
const root = document.querySelector('[data-player]');
const STALL_TIMEOUT = 5000;
const CONNECTION_TIMEOUT = 8000;
const MAX_RETRIES = 3;
const CONTROLS_IDLE_TIMEOUT = 3500;
const ORIGINAL_AUDIO = { 'ec-3': 'Dolby Digital Plus', 'ac-3': 'Dolby Digital', 'mp4a.40.2': 'AAC' };

function deliveryUrl(value, prefix) {
    const url = new globalThis.URL(value, location.origin);
    if (url.origin !== location.origin || !url.pathname.startsWith(prefix)) throw new Error('URL inválida');
    return url.href;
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
    let stallTimer;
    let retryTimer;
    let controlsTimer;
    let retries = 0;
    let retryPosition = null;
    let selectedQuality = '-1';
    let nativeSource;
    let frameSaved = false;
    let nextFrameCapture = 0;
    const unavailableAudio = new Set();
    let selectedAudio;
    let lastVolume = video.volume || 1;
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
            authorize = new globalThis.URL(deliveryUrl(program.authorize, '/playback/'));
            if (video.hasAttribute('poster')) video.poster = deliveryUrl(program.poster, '/art/');
            heading.querySelector('h1').textContent = program.name;
            player.querySelector('[data-tv-next]').textContent = program.upNext;
            document.title = 'Cinne TV · ' + program.name;
            retries = 0;
            retryPosition = null;
            unavailableAudio.clear();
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

    function saveFrame(force = false) {
        if (!frameContext || !frame.hidden || !sourceReady || video.seeking || video.readyState < video.HAVE_CURRENT_DATA
            || !video.videoWidth || !video.videoHeight) return;
        const now = globalThis.performance.now();
        if (!force && now < nextFrameCapture) return;
        nextFrameCapture = now + 250;
        const scale = Math.min(1, 1280 / Math.max(video.videoWidth, video.videoHeight));
        const width = Math.max(1, Math.round(video.videoWidth * scale));
        const height = Math.max(1, Math.round(video.videoHeight * scale));
        if (frame.width !== width || frame.height !== height) {
            frame.width = width;
            frame.height = height;
            frameSaved = false;
        }
        try {
            frameContext.drawImage(video, 0, 0, width, height);
            frameSaved = true;
        } catch {
            // Some media decoders cannot expose their current frame to the canvas.
        }
    }

    function holdFrame() {
        saveFrame(true);
        frame.hidden = !frameSaved;
    }

    function showVideoFrame() {
        if (video.readyState < video.HAVE_CURRENT_DATA || video.seeking) return;
        video.removeAttribute('poster');
        frame.hidden = true;
        saveFrame(true);
    }

    function setLoading(message = '') {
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
            const original = level.original || new globalThis.URL(level.url, location.origin).pathname.endsWith('/original.m3u8');
            quality.add(new globalThis.Option(original ? 'Original · ' + height : height, String(index)));
        }
        qualityLabel.hidden = levels.length < 2;
        if (Number(selectedQuality) >= levels.length) selectedQuality = '-1';
        quality.value = selectedQuality;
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
        const mediaSource = globalThis.ManagedMediaSource ?? globalThis.MediaSource;
        return native ? Boolean(video.canPlayType(mediaType)) : mediaSource?.isTypeSupported(mediaType) === true;
    }

    function applyNativeQuality() {
        const { url, levels } = nativeSource;
        holdFrame();
        video.src = levels[Number(selectedQuality)]?.url ?? url;
        if (resume !== null) video.currentTime = resume;
    }

    function cleanup() {
        holdFrame();
        sourceReady = false;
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

    function persist(finished = false) {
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
        const error = await video.play().catch(reason => reason);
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

    async function authorizePlayback(attempt) {
        const response = await globalThis.fetch(authorize, {
            method: 'POST', credentials: 'same-origin', signal: attempt.signal,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        });
        if (!response.ok) throw new Error('Acesso recusado');
        return response.json();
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
            const native = Boolean(video.canPlayType('application/vnd.apple.mpegurl'));
            const { levels, audio } = await playbackManifest(signedUrl, attempt.signal);
            if (attempt.signal.aborted) return;
            if (live) resume = live.position + liveElapsed();
            selectedAudio = audio.find(({ kind, codec }) => !unavailableAudio.has(kind)
                && Object.hasOwn(ORIGINAL_AUDIO, codec) && supportsAudio(codec, native));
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
                const nativeLevels = selectedAudio ? levels.map(level => ({
                    ...level, url: new globalThis.URL(`audio-${selectedAudio.kind}-${level.original ? 'full' : 'light'}.m3u8`, signedUrl).href,
                })) : levels;
                nativeSource = { url, levels: nativeLevels };
                showQualities(levels);
                video.preload = 'metadata';
                applyNativeQuality();
            } else {
                const { default: Hls } = await import('hls.js');
                if (attempt.signal.aborted) return;
                if (!Hls.isSupported()) throw new Error('HLS indisponível');
                engine = new Hls({ startPosition: resume ?? -1 });
                engine.on(Hls.Events.MANIFEST_PARSED, (_, data) => {
                    showQualities(data.levels.map(level => ({ height: level.height, url: level.url[0] })));
                    engine.startLevel = Number(selectedQuality);
                    if (selectedQuality !== '-1') engine.loadLevel = Number(selectedQuality);
                });
                engine.on(Hls.Events.ERROR, (_, data) => {
                    if (data.fatal && !attempt.signal.aborted) {
                        recover(data.type === Hls.ErrorTypes.MEDIA_ERROR || data.details === Hls.ErrorDetails.MANIFEST_INCOMPATIBLE_CODECS_ERROR);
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
            if (Math.abs(video.currentTime - position) > 0.05) watchPlayback();
            else recover();
        }, STALL_TIMEOUT);
    }

    function handleBuffering() {
        if (sourceReady && playWanted && !video.ended && video.readyState < video.HAVE_FUTURE_DATA && loading.hidden) {
            showBuffering();
            watchPlayback();
        }
    }

    const start = () => {
        retries = 0;
        retryPosition = null;
        unavailableAudio.clear();
        playWanted = true;
        showControls();
        void load();
    };
    quality.addEventListener('change', () => {
        if (!sourceReady || selectedQuality === quality.value) return;
        selectedQuality = quality.value;
        if (Date.now() >= expires) {
            resume ??= video.currentTime;
            void load();
        } else if (engine) {
            const level = Number(selectedQuality);
            if (level === -1 || level === engine.currentLevel) engine.loadLevel = level;
            else engine.nextLevel = level;
        } else {
            resume ??= video.currentTime;
            showBuffering();
            applyNativeQuality();
            if (playWanted) void beginPlayback(request);
        }
    });
    const playPause = () => {
        playWanted = !playWanted;
        syncPlay();
        if (!playWanted) {
            globalThis.clearTimeout(stallTimer);
            setLoading();
            video.pause();
        } else if (sourceReady) {
            if (Date.now() >= expires && video.readyState < video.HAVE_FUTURE_DATA) recover();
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
            globalThis.clearTimeout(stallTimer);
            setLoading();
            showControls();
        }
        syncPlay();
    });
    video.addEventListener('playing', () => {
        if (!sourceReady || !playWanted || video.error) return;
        globalThis.clearTimeout(retryTimer);
        retryTimer = undefined;
        showVideoFrame();
        setLoading();
        watchPlayback();
        scheduleControlsHide();
    });
    video.addEventListener('waiting', handleBuffering);
    video.addEventListener('stalled', handleBuffering);
    video.addEventListener('seeking', () => {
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
    for (const offset of player.querySelectorAll('[data-seek-offset]')) {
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
        if (!video.paused) saveFrame();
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
    start();
}

if (root) init(root);
