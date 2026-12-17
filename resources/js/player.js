import { readLocal, writeLocal } from './library.js';

const { document, location } = globalThis;
const root = document.querySelector('[data-player]');

function deliveryUrl(value) {
    const url = new globalThis.URL(value, location.origin);
    if (url.origin !== location.origin || !url.pathname.startsWith('/vod/play/')) throw new Error('URL inválida');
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
    const quality = player.querySelector('[data-quality]');
    const qualityLabel = player.querySelector('[data-quality-label]');
    const status = player.querySelector('[data-player-status]');
    const authorize = new globalThis.URL(player.dataset.authorize, location.origin);
    let engine;
    let request;
    let version;
    let expires = 0;
    let lastSave = 0;
    let resume = 0;

    function cleanup() {
        request?.abort();
        engine?.destroy();
        engine = undefined;
        video.pause();
        video.removeAttribute('src');
        video.querySelectorAll('track').forEach(track => track.remove());
        quality.replaceChildren(new globalThis.Option('Automática', '-1'));
        qualityLabel.hidden = true;
        captions.hidden = true;
        video.load();
    }

    function fail() {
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

    async function load(play) {
        cleanup();
        button.disabled = true;
        status.textContent = 'Verificando disponibilidade…';
        request = new globalThis.AbortController();
        try {
            const response = await globalThis.fetch(authorize, {
                method: 'POST', credentials: 'same-origin', signal: request.signal,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
            if (!response.ok) throw new Error('Acesso recusado');
            const authorization = await response.json();
            version = authorization.versionId;
            expires = Date.parse(authorization.expiresAt);
            const url = deliveryUrl(authorization.url);
            for (const item of authorization.tracks) {
                const track = document.createElement('track');
                track.kind = 'captions';
                track.label = item.label;
                track.srclang = item.language;
                track.src = deliveryUrl(item.url);
                track.default = readLocal('captions', false) === true;
                video.append(track);
            }
            if (video.canPlayType('application/vnd.apple.mpegurl')) {
                video.src = url;
            } else {
                const { default: Hls } = await import('hls.js');
                if (!Hls.isSupported()) throw new Error('HLS indisponível');
                engine = new Hls();
                engine.on(Hls.Events.MANIFEST_PARSED, (_, data) => {
                    for (const [index, level] of data.levels.entries()) {
                        quality.add(new globalThis.Option(`${level.height || 'Variante'}${level.height ? 'p' : ' ' + (index + 1)}`, String(index)));
                    }
                    qualityLabel.hidden = data.levels.length < 2;
                });
                engine.on(Hls.Events.ERROR, (_, data) => {
                    if (!data.fatal) return;
                    if (Date.now() >= expires && video.currentTime > 0) {
                        resume = video.currentTime;
                        void load(!video.paused);
                    } else {
                        fail();
                    }
                });
                engine.loadSource(url);
                engine.attachMedia(video);
            }
            captions.hidden = video.textTracks.length === 0;
            status.textContent = '';
            button.hidden = true;
            chrome.hidden = false;
            video.controls = false;
            if (play) await video.play().catch(() => { status.textContent = 'Pressione reproduzir no player.'; });
        } catch (error) {
            if (error.name !== 'AbortError') fail();
        } finally {
            button.disabled = false;
        }
    }

    button.addEventListener('click', () => void load(true));
    quality.addEventListener('change', () => { if (engine) engine.currentLevel = Number(quality.value); });
    const playPause = () => { if (video.paused) void video.play().catch(fail); else video.pause(); };
    const changeMute = () => { video.muted = !video.muted; };
    const changeCaptions = () => {
        if (!video.textTracks.length) return;
        const enabled = Array.from(video.textTracks).some(track => track.mode === 'showing');
        video.textTracks[0].mode = enabled ? 'hidden' : 'showing';
    };
    const changeFullscreen = () => {
        if (document.fullscreenElement) void document.exitFullscreen().catch(() => {});
        else if (player.requestFullscreen) void player.requestFullscreen().catch(() => {});
        else video.webkitEnterFullscreen?.();
    };
    const targetTime = value => {
        if (Number.isFinite(video.duration)) video.currentTime = Math.max(0, Math.min(video.duration, value));
    };
    const clock = value => `${Math.floor(value / 60)}:${String(Math.floor(value % 60)).padStart(2, '0')}`;
    const syncTime = () => {
        const duration = Number.isFinite(video.duration) ? video.duration : 0;
        seek.max = String(duration);
        seek.disabled = duration <= 0;
        seek.value = String(video.currentTime);
        time.textContent = `${clock(video.currentTime)}${duration ? ' / ' + clock(duration) : ''}`;
    };
    const syncPlay = () => toggle.setAttribute('aria-label', video.paused ? 'Reproduzir' : 'Pausar');
    toggle.addEventListener('click', playPause);
    video.addEventListener('click', () => { if (!chrome.hidden) playPause(); });
    video.addEventListener('play', syncPlay);
    video.addEventListener('pause', syncPlay);
    mute.addEventListener('click', changeMute);
    volume.addEventListener('input', () => { video.volume = Number(volume.value); video.muted = false; });
    video.addEventListener('volumechange', () => {
        const silent = video.muted || video.volume === 0;
        mute.setAttribute('aria-pressed', String(silent));
        mute.setAttribute('aria-label', silent ? 'Ativar som' : 'Silenciar');
        volume.value = String(video.muted ? 0 : video.volume);
    });
    captions.addEventListener('click', changeCaptions);
    fullscreen.hidden = !player.requestFullscreen && !video.webkitEnterFullscreen;
    fullscreen.addEventListener('click', changeFullscreen);
    document.addEventListener('fullscreenchange', () => fullscreen.setAttribute('aria-label', document.fullscreenElement ? 'Sair da tela cheia' : 'Tela cheia'));
    seek.addEventListener('input', () => targetTime(Number(seek.value)));
    const rate = player.querySelector('[data-player-rate]');
    rate.addEventListener('change', () => { video.playbackRate = Number(rate.value); });
    for (const offset of player.querySelectorAll('[data-seek-offset]')) {
        offset.addEventListener('click', () => targetTime(video.currentTime + Number(offset.dataset.seekOffset)));
    }
    const shortcuts = { k: playPause, m: changeMute, c: changeCaptions, f: changeFullscreen };
    document.addEventListener('keydown', event => {
        if (chrome.hidden || event.ctrlKey || event.metaKey || event.altKey || event.repeat || event.target.closest?.('input, select, textarea, button, summary')) return;
        const action = shortcuts[event.key.toLowerCase()];
        if (action) { event.preventDefault(); action(); }
    });
    video.addEventListener('loadedmetadata', () => {
        const stored = viewingState();
        const progress = stored[player.dataset.entry] ?? stored[player.dataset.legacy];
        if (!resume && progress && Number.isFinite(progress.time) && !progress.finished
            && (progress.version === version || (!progress.version && Math.abs(progress.duration - video.duration) <= 1))) {
            resume = progress.time;
        }
        if (resume >= 0 && resume < video.duration - 0.5) video.currentTime = resume;
        resume = 0;
        syncTime();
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
    video.addEventListener('ended', () => persist(true));
    video.addEventListener('error', () => { if (version && !engine) fail(); });
    globalThis.addEventListener('pagehide', () => { persist(video.ended); cleanup(); });
}

if (root) init(root);
