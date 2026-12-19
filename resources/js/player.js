import { playbackDefaults, readLocal, writeLocal } from './library.js';

const { document, location } = globalThis;
const root = document.querySelector('[data-player]');

function deliveryUrl(value, prefix) {
    const url = new globalThis.URL(value, location.origin);
    if (url.origin !== location.origin || !url.pathname.startsWith(prefix)) throw new Error('URL inválida');
    return url.href;
}

function init(player) {
    const video = player.querySelector('video');
    const button = player.querySelector('[data-start]');
    const startLabel = button.querySelector('[data-start-label]');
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
    const loading = player.querySelector('[data-player-loading]');
    const loadingLabel = player.querySelector('[data-player-loading-label]');
    const status = player.querySelector('[data-player-status]');
    const authorize = new globalThis.URL(player.dataset.authorize, location.origin);
    let engine;
    let request;
    let version;
    let expires = 0;
    let captionExpiry = 0;
    let lastSave = 0;
    let resume = null;
    let sourceReady = false;
    let playWanted = false;
    let renewalTimer;
    let lastRenewPosition = null;
    let selectedQuality = '-1';
    let nativeSource;
    let lastVolume = video.volume || 1;

    function setLoading(message = '') {
        loading.hidden = !message;
        if (loadingLabel.textContent !== message) loadingLabel.textContent = message;
    }

    function showBuffering() {
        if (loading.hidden) setLoading('Carregando vídeo…');
    }

    function showQualities(levels) {
        for (const [index, level] of levels.entries()) {
            const height = level.height ? String(level.height) + 'p' : 'Variante ' + (index + 1);
            const original = new globalThis.URL(level.url, location.origin).pathname.endsWith('/original.m3u8');
            quality.add(new globalThis.Option(original ? 'Original · ' + height : height, String(index)));
        }
        qualityLabel.hidden = levels.length < 2;
        if (Number(selectedQuality) >= levels.length) selectedQuality = '-1';
        quality.value = selectedQuality;
    }

    async function nativeQualities(url, signal) {
        const response = await globalThis.fetch(url, { signal, credentials: 'same-origin' });
        if (!response.ok) throw new Error('Acesso recusado');
        const manifest = await response.text();
        const entries = manifest.matchAll(/^#EXT-X-STREAM-INF:[^\r\n]*\bRESOLUTION=\d+x(\d+)[^\r\n]*\r?\n(leve\.m3u8|original\.m3u8)[ \t]*\r?$/gm);
        return [...entries].map(([, height, path]) => ({
            height: Number(height), url: deliveryUrl(new globalThis.URL(path, url), '/vod/play/'),
        }));
    }

    function applyNativeQuality() {
        const { url, levels } = nativeSource;
        video.src = levels[Number(selectedQuality)]?.url ?? url;
        if (resume !== null) video.currentTime = resume;
    }

    function cleanup() {
        sourceReady = false;
        setLoading();
        globalThis.clearTimeout(renewalTimer);
        request?.abort();
        engine?.destroy();
        engine = undefined;
        nativeSource = undefined;
        video.pause();
        video.removeAttribute('src');
        video.querySelectorAll('track').forEach(track => track.remove());
        quality.replaceChildren(new globalThis.Option('Automática', '-1'));
        qualityLabel.hidden = true;
        captions.hidden = true;
        captions.disabled = false;
        captions.setAttribute('aria-pressed', 'false');
        video.load();
    }

    function fail() {
        cleanup();
        chrome.hidden = true;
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
        if (!version || !Number.isFinite(video.duration) || video.currentTime < 0) return;
        const stored = viewingState();
        stored[player.dataset.entry] = {
            time: Math.min(video.currentTime, video.duration), duration: video.duration,
            finished, updated: Date.now(), version,
        };
        writeLocal('viewing', stored);
    }

    async function beginPlayback(attempt) {
        button.hidden = true;
        if (video.readyState < video.HAVE_FUTURE_DATA) showBuffering();
        const error = await video.play().catch(reason => reason);
        if (attempt.signal.aborted) return;
        if (error?.name === 'NotAllowedError') {
            playWanted = false;
            setLoading();
            status.textContent = '';
            startLabel.textContent = 'Reproduzir';
            button.hidden = false;
        } else if (error && error.name !== 'AbortError') {
            recover();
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

    async function load(play) {
        cleanup();
        playWanted = play;
        button.disabled = true;
        button.hidden = true;
        status.textContent = '';
        setLoading('Preparando reprodução…');
        const attempt = new globalThis.AbortController();
        request = attempt;
        try {
            const authorization = await authorizePlayback(attempt);
            if (attempt.signal.aborted) return;
            version = authorization.versionId;
            expires = Date.parse(authorization.expiresAt);
            const url = deliveryUrl(authorization.url, '/vod/play/');
            if (authorization.tracks.length) {
                installCaptions(authorization, readLocal('captions', playbackDefaults.captions) === true);
            }
            if (video.canPlayType('application/vnd.apple.mpegurl')) {
                const levels = await nativeQualities(url, attempt.signal);
                if (attempt.signal.aborted) return;
                nativeSource = { url, levels };
                showQualities(levels);
                video.preload = 'metadata';
                applyNativeQuality();
            } else {
                const { default: Hls } = await import('hls.js');
                if (attempt.signal.aborted) return;
                if (!Hls.isSupported()) throw new Error('HLS indisponível');
                engine = new Hls();
                engine.on(Hls.Events.MANIFEST_PARSED, (_, data) => {
                    showQualities(data.levels.map(level => ({ height: level.height, url: level.url[0] })));
                    engine.startLevel = Number(selectedQuality);
                    if (selectedQuality !== '-1') engine.loadLevel = Number(selectedQuality);
                });
                engine.on(Hls.Events.ERROR, (_, data) => {
                    if (data.fatal && !attempt.signal.aborted) recover();
                });
                engine.loadSource(url);
                engine.attachMedia(video);
            }
            sourceReady = true;
            captions.hidden = video.textTracks.length === 0;
            chrome.hidden = false;
            if (play) await beginPlayback(attempt);
        } catch (error) {
            if (!attempt.signal.aborted && error.name !== 'AbortError') fail();
        } finally {
            if (request === attempt) button.disabled = false;
        }
    }

    function recover() {
        if (!sourceReady) return;
        const position = Number.isFinite(video.currentTime) ? video.currentTime : 0;
        if (Date.now() < expires || (lastRenewPosition !== null && Math.abs(lastRenewPosition - position) < 0.1)) {
            fail();
            return;
        }
        lastRenewPosition = position;
        if (position > 0) resume = position;
        void load(playWanted);
    }

    function handleBuffering() {
        if (!sourceReady || !playWanted || video.ended || video.readyState >= video.HAVE_FUTURE_DATA) return;
        showBuffering();
        globalThis.clearTimeout(renewalTimer);
        renewalTimer = globalThis.setTimeout(() => {
            if (sourceReady && playWanted && !video.ended && video.readyState < video.HAVE_FUTURE_DATA) recover();
        }, Math.max(0, expires - Date.now()));
    }

    const start = () => { lastRenewPosition = null; void load(true); };
    quality.addEventListener('change', () => {
        if (!sourceReady || selectedQuality === quality.value) return;
        selectedQuality = quality.value;
        if (Date.now() >= expires) {
            resume ??= video.currentTime;
            lastRenewPosition = null;
            void load(playWanted);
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
        playWanted = video.paused;
        if (playWanted) {
            if (!sourceReady || (Date.now() >= expires && video.readyState < 3)) {
                if (sourceReady) recover(); else start();
                return;
            }
            void beginPlayback(request);
        } else video.pause();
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
    const syncPlay = () => toggle.setAttribute('aria-label', video.paused ? 'Reproduzir' : 'Pausar');
    toggle.addEventListener('click', playPause);
    video.addEventListener('click', () => { if (!chrome.hidden && !settings.open) playPause(); });
    document.addEventListener('click', event => {
        if (settings.open && !settings.contains(event.target)) settings.open = false;
    });
    video.addEventListener('play', () => { if (sourceReady) playWanted = true; syncPlay(); });
    video.addEventListener('pause', () => {
        if (sourceReady && video.paused && !video.error) {
            playWanted = false;
            setLoading();
        }
        syncPlay();
    });
    video.addEventListener('playing', () => {
        setLoading();
        globalThis.clearTimeout(renewalTimer);
    });
    video.addEventListener('waiting', handleBuffering);
    video.addEventListener('stalled', handleBuffering);
    video.addEventListener('seeking', () => {
        if (sourceReady && video.readyState < video.HAVE_CURRENT_DATA) showBuffering();
    });
    video.addEventListener('seeked', () => {
        if (video.paused || video.readyState >= video.HAVE_FUTURE_DATA) setLoading();
    });
    mute.addEventListener('click', changeMute);
    volume.addEventListener('input', () => {
        video.volume = Number(volume.value);
        video.muted = false;
        syncVolume();
    });
    video.addEventListener('volumechange', syncVolume);
    syncVolume();
    captions.addEventListener('click', changeCaptions);
    fullscreen.hidden = !player.requestFullscreen && !video.webkitEnterFullscreen;
    fullscreen.addEventListener('click', changeFullscreen);
    document.addEventListener('fullscreenchange', () => fullscreen.setAttribute('aria-label', document.fullscreenElement ? 'Sair da tela cheia' : 'Tela cheia'));
    seek.addEventListener('input', () => targetTime(Number(seek.value)));
    video.addEventListener('durationchange', syncTime);
    const rate = player.querySelector('[data-player-rate]');
    rate.addEventListener('change', () => { video.playbackRate = Number(rate.value); });
    for (const offset of player.querySelectorAll('[data-seek-offset]')) {
        offset.addEventListener('click', () => targetTime(video.currentTime + Number(offset.dataset.seekOffset)));
    }
    const shortcuts = { k: playPause, m: changeMute, c: changeCaptions, f: changeFullscreen };
    player.addEventListener('keydown', event => {
        const focused = event.target === player || event.target === video || chrome.contains(event.target);
        if (!focused) return;
        if (chrome.hidden || event.ctrlKey || event.metaKey || event.altKey || event.repeat || event.target.closest?.('input, select, textarea, [contenteditable]')) return;
        const action = shortcuts[event.key.toLowerCase()];
        if (action) { event.preventDefault(); action(); }
    });
    video.addEventListener('loadedmetadata', () => {
        const stored = viewingState();
        const progress = stored[player.dataset.entry] ?? stored[player.dataset.legacy];
        if (resume === null && readLocal('resumePlayback', playbackDefaults.resumePlayback) && progress && Number.isFinite(progress.time) && !progress.finished
            && (progress.version === version || (!progress.version && Math.abs(progress.duration - video.duration) <= 1))) {
            resume = progress.time;
        }
        if (resume !== null && resume >= 0 && resume < video.duration - 0.5 && video.currentTime !== resume) video.currentTime = resume;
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
        if (Date.now() - lastSave > 3000) {
            persist();
            lastSave = Date.now();
        }
    });
    video.addEventListener('pause', () => persist());
    video.addEventListener('ended', () => {
        setLoading();
        persist(true);
    });
    video.addEventListener('error', () => { if (!engine) recover(); });
    globalThis.addEventListener('pagehide', () => { persist(video.ended); cleanup(); });
    globalThis.addEventListener('pageshow', event => { if (event.persisted) start(); });
    start();
}

if (root) init(root);
