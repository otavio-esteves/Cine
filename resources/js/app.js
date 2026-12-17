import Alpine from '@alpinejs/csp';
import { initLibrary } from './library.js';

const { document, location, history, matchMedia } = globalThis;

Alpine.data('highlights', () => ({
    index: 0,
    timer: null,
    checkTimer: null,
    check: null,
    slides: [],
    status: '',
    rotationLabel: 'Iniciar rotação',
    init() {
        this.slides = Array.from(this.$root.querySelectorAll('[data-slide]'));
        this.checkTimer = globalThis.setInterval(() => void this.refresh(), 30000);
        if (this.slides.length < 2) return;
        this.$root.querySelector('[data-highlight-controls]').hidden = false;
        this.render();
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches) this.play();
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
    play() {
        this.timer = globalThis.setInterval(() => {
            if (!document.hidden && !document.querySelector('dialog[open]') && !this.$root.matches(':hover')) this.move(1, false);
        }, 15000);
        this.$root.setAttribute('data-rotating', '');
        this.rotationLabel = 'Pausar destaques';
    },
    pause() {
        globalThis.clearInterval(this.timer);
        this.timer = null;
        this.$root.removeAttribute('data-rotating');
        this.rotationLabel = 'Iniciar destaques';
    },
    toggle() { if (this.timer === null) this.play(); else this.pause(); },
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
            document.querySelector('#page-heading')?.focus();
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
    document.addEventListener('keydown', event => {
        if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey || dialog.open
            || event.target.closest?.('input, textarea, select, [contenteditable]')) return;
        event.preventDefault();
        open(document.activeElement);
    });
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

for (const form of document.querySelectorAll('[data-vod-upload]')) {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const file = form.querySelector('input[type=file]').files[0];
        const status = form.querySelector('[role=status]');
        const button = form.querySelector('button');
        if (!file) return;
        button.disabled = true;
        status.textContent = 'Preparando envio…';
        try {
            const response = await globalThis.fetch(form.action, {
                method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value },
            });
            if (!response.ok) throw new Error('Envio recusado');
            const ticket = await response.json();
            const url = new globalThis.URL(ticket.url, location.origin);
            if (url.origin !== location.origin || !url.pathname.startsWith('/vod/upload/') || file.size > ticket.maxBytes) throw new Error('Arquivo fora do limite');
            const upload = await globalThis.fetch(url, { method: 'PUT', body: file, headers: { 'Content-Type': 'video/mp4' } });
            if (!upload.ok) throw new Error('O provedor recusou o arquivo');
            status.textContent = 'Original recebido. A versão aguarda processamento e revisão.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });
}
