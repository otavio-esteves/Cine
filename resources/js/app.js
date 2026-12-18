import Alpine from '@alpinejs/csp';
import { initLibrary, playbackDefaults, readLocal, writeLocal } from './library.js';

const { document, location, history, matchMedia } = globalThis;

Alpine.data('highlights', () => ({
    index: 0,
    checkTimer: null,
    check: null,
    slides: [],
    status: '',
    rotationLabel: 'Iniciar destaques',
    init() {
        this.slides = Array.from(this.$root.querySelectorAll('[data-slide]'));
        this.checkTimer = globalThis.setInterval(() => void this.refresh(), 30000);
        if (this.slides.length < 2) return;
        this.$root.querySelector('[data-highlight-controls]').hidden = false;
        this.render();
        this.syncVisibility();
        if (readLocal('rotateHighlights', playbackDefaults.rotateHighlights) && !matchMedia('(prefers-reduced-motion: reduce)').matches) this.play();
    },
    destroy() {
        this.pause();
        globalThis.clearInterval(this.checkTimer);
        this.check?.abort();
    },
    render() {
        this.slides.forEach((slide, index) => { slide.hidden = index !== this.index; });
        for (const choice of this.$root.querySelectorAll('[data-highlight-choice]')) {
            if (choice.dataset.highlightChoice === this.slides[this.index]?.dataset.highlightId) choice.setAttribute('aria-current', 'true');
            else choice.removeAttribute('aria-current');
        }
    },
    move(step, announce = true) {
        this.index = (this.index + step + this.slides.length) % this.slides.length;
        this.render();
        if (announce) this.status = `Destaque ${this.index + 1} de ${this.slides.length}`;
    },
    async refresh() {
        const area = this.$root;
        this.check?.abort();
        this.check = new globalThis.AbortController();
        try {
            const response = await globalThis.fetch('/highlights', { signal: this.check.signal });
            if (!response.ok) return;
            const selection = new globalThis.DOMParser().parseFromString(await response.text(), 'text/html');
            const ids = new Set(Array.from(selection.querySelectorAll('[data-highlight-id]'), item => item.dataset.highlightId));
            const active = this.slides[this.index];
            const focus = document.activeElement;
            const focusedInside = area.contains(focus);
            const remaining = this.slides.filter(slide => ids.has(slide.dataset.highlightId));
            const controls = area.querySelector('[data-highlight-controls]');
            if (controls) controls.hidden = remaining.length < 2;
            for (const slide of this.slides) {
                if (!ids.has(slide.dataset.highlightId)) slide.remove();
            }
            for (const choice of area.querySelectorAll('[data-highlight-choice]')) {
                if (!ids.has(choice.dataset.highlightChoice)) choice.remove();
            }
            this.slides = remaining;
            this.index = Math.max(0, this.slides.findIndex(slide => slide.dataset.highlightId === active?.dataset.highlightId));
            if (this.slides.length < 2) this.pause();
            if (!this.slides.length) {
                area.hidden = true;
                globalThis.clearInterval(this.checkTimer);
            }
            this.render();
            if (focusedInside && (!area.contains(focus) || focus.closest('[hidden]'))) {
                (this.slides[this.index]?.querySelector('a') ?? document.querySelector('#results-title'))?.focus();
            }
        } catch {
            // Keep the current selection until a valid response is available.
        }
    },
    async previous() { this.pause(); await this.refresh(); if (this.slides.length > 1) this.move(-1); },
    async next() { this.pause(); await this.refresh(); if (this.slides.length > 1) this.move(1); },
    async select(event) {
        const id = event.currentTarget.dataset.highlightChoice;
        this.pause();
        await this.refresh();
        const index = this.slides.findIndex(slide => slide.dataset.highlightId === id);
        if (index >= 0) this.move(index - this.index);
    },
    advance(event) {
        if (event.animationName === 'highlight-progress' && event.currentTarget.hasAttribute('aria-current') && this.$root.hasAttribute('data-rotating')) {
            this.move(1, false);
        }
    },
    syncVisibility() {
        this.$root.toggleAttribute('data-rotation-hidden', document.hidden);
    },
    pauseOnFocus(event) {
        if (!event.target.closest('.hero-rotation')) this.pause();
    },
    play() {
        this.$root.setAttribute('data-rotating', '');
        this.rotationLabel = 'Pausar destaques';
    },
    pause() {
        this.$root.removeAttribute('data-rotating');
        this.rotationLabel = 'Iniciar destaques';
    },
    toggle() { if (this.$root.hasAttribute('data-rotating')) this.pause(); else this.play(); },
}));

function resolveLegacy() {
    const title = location.hash.match(/^#(?:titulo|assistir)\/([a-z0-9-]{1,80})$/);
    if (title) {
        location.replace('/legacy/title/' + title[1]);
        return true;
    }
    if (location.hash.startsWith('#explorar')) {
        const category = new globalThis.URLSearchParams(location.hash.split('?')[1] ?? '').get('colecao');
        location.replace(category && /^[a-z0-9-]{1,80}$/.test(category) ? '/search?category=' + category : '/search');
        return true;
    }
    const sections = { '#inicio': '/', '#filmes': '/filmes', '#series': '/series', '#curtas': '/curtas', '#lista': '/library' };
    if (Object.hasOwn(sections, location.hash)) {
        location.replace(sections[location.hash]);
        return true;
    }
    return false;
}

function initFocus() {
    const key = location.pathname + location.search;
    document.addEventListener('click', event => {
        const link = event.target.closest?.('[data-title-link]');
        if (link && !event.metaKey && !event.ctrlKey) {
            history.replaceState({ ...history.state, cineFocus: link.dataset.titleLink, cinePath: key }, '');
        }
    });
    const restore = () => {
        if (history.state?.cinePath === key) {
            const link = [...document.querySelectorAll('[data-title-link]')].find(item => item.dataset.titleLink === history.state.cineFocus && !item.closest('[hidden]'));
            link?.focus();
        } else if (location.pathname.startsWith('/title/') || ['/search', '/explorar', '/filmes', '/series', '/curtas'].includes(location.pathname)) {
            const episodes = location.hash === '#episodes-title' ? document.getElementById('episodes-title') : null;
            (episodes ?? document.getElementById('page-heading'))?.focus();
        }
    };
    globalThis.addEventListener('pageshow', restore);
}

function initShelves() {
    for (const shelf of document.querySelectorAll('[data-shelf]')) {
        const track = shelf.querySelector('[data-shelf-track]');
        const controls = shelf.querySelector('[data-shelf-controls]');
        const [back, next] = controls.querySelectorAll('button');
        const update = () => {
            const remaining = track.scrollWidth - track.clientWidth;
            controls.hidden = remaining <= 2;
            back.disabled = track.scrollLeft <= 2;
            next.disabled = track.scrollLeft >= remaining - 2;
        };
        controls.addEventListener('click', event => {
            const step = event.target.closest('[data-scroll-shelf]')?.dataset.scrollShelf;
            if (step) track.scrollBy({ left: Number(step) * track.clientWidth, behavior: 'auto' });
        });
        track.addEventListener('scroll', update, { passive: true });
        new globalThis.ResizeObserver(update).observe(track);
        update();
    }
}

function initSearch() {
    const dialog = document.querySelector('[data-search-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const input = dialog.querySelector('input[type=search]');
    const results = dialog.querySelector('[data-search-results]');
    let opener;
    let pending;
    let timer;

    async function update() {
        pending?.abort();
        pending = new globalThis.AbortController();
        const request = pending;
        const url = new globalThis.URL(dialog.dataset.suggestions, location.origin);
        url.searchParams.set('q', input.value);
        try {
            const response = await globalThis.fetch(url, { signal: request.signal, headers: { Accept: 'text/html' } });
            if (!response.ok) throw new Error('Busca indisponível');
            const suggestions = new globalThis.DOMParser().parseFromString(await response.text(), 'text/html');
            if (request === pending && dialog.open) results.replaceChildren(...suggestions.body.children);
        } catch (error) {
            if (error.name !== 'AbortError' && request === pending) results.textContent = 'Use Enter para abrir os resultados da busca.';
        }
    }

    function open(link) {
        opener = link;
        dialog.showModal();
        input.focus();
        void update();
    }
    for (const link of document.querySelectorAll('[data-open-search]')) {
        link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            open(link);
        });
    }
    input.addEventListener('input', () => {
        pending?.abort();
        globalThis.clearTimeout(timer);
        timer = globalThis.setTimeout(update, 250);
    });
    dialog.querySelector('[data-close-search]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        globalThis.clearTimeout(timer);
        pending?.abort();
        opener?.focus();
    });
}

document.querySelector('[data-account-feedback]')?.focus();

const preferences = document.querySelector('[data-account-preferences]');
if (preferences) {
    const status = preferences.querySelector('[role=status]');
    for (const input of preferences.querySelectorAll('input[type=checkbox]')) {
        input.checked = readLocal(input.name, playbackDefaults[input.name]) === true;
        input.addEventListener('change', () => {
            if (writeLocal(input.name, input.checked)) {
                status.dataset.state = 'saved';
                status.textContent = input.checked ? input.dataset.on : input.dataset.off;
            } else {
                input.checked = !input.checked;
                status.dataset.state = 'failed';
                status.textContent = 'O navegador não conseguiu salvar a preferência.';
            }
        });
    }
    preferences.hidden = false;
}

if (!resolveLegacy()) {
    initLibrary(document);
    initFocus();
    initShelves();
    initSearch();
    const header = document.querySelector('[data-site-header]');
    if (header) {
        const updateHeader = () => header.classList.toggle('is-solid', globalThis.scrollY > 24);
        globalThis.addEventListener('scroll', updateHeader, { passive: true });
        updateHeader();
    }
    Alpine.start();
}

async function sendVideoPart(url, file, uploadId, start, end) {
    const headers = {
        'Content-Type': 'video/mp4',
        'Content-Range': `bytes ${start}-${end - 1}/${file.size}`,
        'Upload-Id': uploadId,
    };
    const body = file.slice(start, end);
    const expectedStatus = end === file.size ? 202 : 204;
    for (let attempt = 0; attempt < 4; attempt++) {
        const response = await globalThis.fetch(url, { method: 'PUT', headers, body }).catch(() => null);
        if (response?.status === expectedStatus) return;
        if (response?.status === 507) throw new Error('O servidor está sem espaço para receber este arquivo.');
        if (response?.status === 409) throw new Error('O envio foi interrompido. Selecione o arquivo novamente para reiniciar.', { cause: 409 });
        if (response && response.status !== 429 && response.status < 500) throw new Error('O provedor recusou o arquivo.');
        if (attempt < 3) await new Promise(resolve => globalThis.setTimeout(resolve, 1000 * 2 ** attempt));
    }
    throw new Error('O envio foi interrompido. Clique em Enviar ao provedor para tentar continuar.');
}

function videoProblem(file, maxBytes) {
    if (!file) return '';
    if (file.size === 0) return 'O arquivo está vazio.';
    if (!/\.mp4$/i.test(file.name)) return 'Escolha um vídeo no formato MP4.';
    if (maxBytes && file.size > maxBytes) {
        const gibibytes = maxBytes >= 1024 ** 3;
        const limit = maxBytes / (gibibytes ? 1024 ** 3 : 1024 ** 2);
        return `O arquivo excede o limite de ${limit.toLocaleString('pt-BR')} ${gibibytes ? 'GiB' : 'MiB'}.`;
    }
    return '';
}

async function uploadRequest(url, csrf, body) {
    const response = await globalThis.fetch(url, {
        method: 'POST', credentials: 'same-origin', body,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data) throw new Error(Object.values(data?.errors ?? {})[0]?.[0] ?? data?.message ?? 'Não foi possível salvar o envio.');
    return data;
}

async function transferVideo(endpoint, csrf, file, transfer, status) {
    const ticket = await uploadRequest(endpoint, csrf);
    const url = new globalThis.URL(ticket.url, location.origin);
    if (url.origin !== location.origin || !url.pathname.startsWith('/vod/upload/')) throw new Error('Endereço de upload inválido.');
    const problem = videoProblem(file, ticket.maxBytes);
    if (problem) throw new Error(problem);

    if (Number.isSafeInteger(ticket.chunkBytes) && ticket.chunkBytes > 0) {
        transfer.id ??= globalThis.crypto.randomUUID();
        while (transfer.offset < file.size) {
            status.textContent = `Enviando vídeo… ${Math.floor(transfer.offset * 100 / file.size)}%`;
            const end = Math.min(transfer.offset + ticket.chunkBytes, file.size);
            await sendVideoPart(url, file, transfer.id, transfer.offset, end);
            transfer.offset = end;
        }
    } else {
        const upload = await globalThis.fetch(url, { method: 'PUT', body: file, headers: { 'Content-Type': 'video/mp4' } });
        if (!upload.ok) throw new Error('O provedor recusou o arquivo.');
    }
}

for (const form of document.querySelectorAll('[data-editorial-upload]')) {
    const input = form.querySelector('[data-video-file]');
    const status = form.querySelector('[role=status]');
    const button = form.querySelector('button');
    const submitLabel = button.querySelector('span');
    const savedWork = form.querySelector('[data-saved-work]');
    const cover = form.querySelector('[name=image]');
    const fields = [...form.querySelectorAll('input, textarea, select')].filter(field => !field.disabled && field.type !== 'hidden');
    let transfer = { offset: 0 };
    let saved;

    function updateSubmitLabel() {
        submitLabel.textContent = input.files.length || cover.files.length ? 'Salvar e enviar' : 'Salvar ficha';
    }
    input.addEventListener('change', updateSubmitLabel);
    cover.addEventListener('change', updateSubmitLabel);

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        const file = input.files[0];
        const problem = videoProblem(file, Number(form.dataset.maxBytes));
        if (problem) {
            status.textContent = problem;
            return;
        }
        const csrf = form.querySelector('[name=_token]').value;
        const body = new globalThis.FormData(form);
        if (file) body.set('video_name', file.name);
        button.disabled = true;
        for (const field of fields) field.disabled = true;
        status.textContent = 'Salvando obra…';
        try {
            saved ??= await uploadRequest(form.action, csrf, body);
            if (file && saved.ticketUrl) await transferVideo(saved.ticketUrl, csrf, file, transfer, status);
            status.textContent = file ? 'Vídeo recebido para processamento.' : 'Obra salva.';
            location.assign(saved.destination);
        } catch (error) {
            button.disabled = false;
            if (saved) {
                if (error.cause === 409) transfer = { offset: 0 };
                status.textContent = error.cause === 409
                    ? 'O envio foi interrompido. Clique em Continuar envio para reiniciar.' : error.message;
                submitLabel.textContent = 'Continuar envio';
                savedWork.href = saved.destination;
                savedWork.hidden = false;
            } else {
                for (const field of fields) field.disabled = false;
                status.textContent = error.message;
            }
        }
    });
}

function openFichaSection() {
    const id = location.hash.slice(1);
    const target = document.getElementById(id);
    if (!target) return;
    for (let details = target.closest('details'); details; details = details.parentElement?.closest('details')) {
        details.open = true;
    }
    if (target.closest('details')) target.scrollIntoView({ block: 'nearest' });
}

if (document.querySelector('.editorial-ficha')) {
    openFichaSection();
    globalThis.addEventListener('hashchange', openFichaSection);
}
