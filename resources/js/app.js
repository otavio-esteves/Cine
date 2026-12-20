import Alpine from '@alpinejs/csp';
import { initCatalogPagination } from './catalog-pagination.js';
import { initLibrary, playbackDefaults, readLocal, writeLocal } from './library.js';

const { document, location, history, matchMedia } = globalThis;

function initCatalogIntro() {
    const template = document.querySelector('template[data-catalog-intro]');
    if (!template) return;
    const current = template.dataset.catalogIntro;

    function onArrival() {
        let previous;
        try {
            const key = 'cine.intro.page';
            previous = globalThis.sessionStorage.getItem(key);
            globalThis.sessionStorage.setItem(key, current);
        } catch {
            return;
        }

        const openingHome = previous === null && current === 'home';
        const changingTvMode = (previous === 'tv') !== (current === 'tv');
        if ((!openingHome && !changingTvMode) || !matchMedia('(prefers-reduced-motion: no-preference)').matches) return;

        const intro = template.content.firstElementChild.cloneNode(true);
        const finish = () => {
            intro.remove();
            globalThis.removeEventListener('pagehide', finish);
        };
        template.before(intro);
        const animation = intro.getAnimations().find(item => item.animationName === 'catalog-intro-out');
        if (!animation) {
            finish();
            return;
        }
        globalThis.addEventListener('pagehide', finish);
        void animation.finished.then(finish, finish);
    }

    onArrival();
    globalThis.addEventListener('pageshow', event => {
        if (event.persisted) onArrival();
    });
}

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
    const title = location.hash.match(/^#(?:titulo|assistir)\/([a-z0-9-]{1,120})$/);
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

function initFocus(loadThrough) {
    const key = location.pathname + location.search;
    document.addEventListener('click', event => {
        const link = event.target.closest?.('[data-title-link]');
        if (link && !event.metaKey && !event.ctrlKey) {
            const page = Number(link.closest('[data-loaded-page]')?.dataset.loadedPage) || null;
            history.replaceState({ ...history.state, cineFocus: link.dataset.titleLink, cinePath: key, cinePage: page }, '');
        }
    });
    const restore = async () => {
        if (history.state?.cinePath === key) {
            const findLink = () => [...document.querySelectorAll('[data-title-link]')]
                .find(item => item.dataset.titleLink === history.state.cineFocus && !item.closest('[hidden]'));
            if (!findLink() && history.state.cinePage) await loadThrough?.(history.state.cinePage);
            findLink()?.focus();
        } else if (location.pathname.startsWith('/title/') || ['/search', '/explorar', '/filmes', '/series', '/curtas'].includes(location.pathname)) {
            const episodes = location.hash === '#episodes-title' ? document.getElementById('episodes-title') : null;
            (episodes ?? document.getElementById('page-heading'))?.focus();
        }
    };
    globalThis.addEventListener('pageshow', restore);
}

const shelfObservers = new WeakMap();

function initShelves(scope = document) {
    for (const shelf of scope.querySelectorAll('[data-shelf]')) {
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
        const observer = new globalThis.ResizeObserver(update);
        observer.observe(track);
        shelfObservers.set(track, observer);
        update();
    }
}

function recycleTimeline(list) {
    const excess = list.children.length - 12;
    if (excess < 1) return;
    const batches = Array.from(list.children);
    const anchor = batches[excess];
    const before = anchor.getBoundingClientRect().top;
    for (const batch of batches.slice(0, excess)) {
        if (batch.getBoundingClientRect().bottom > -globalThis.innerHeight || batch.contains(document.activeElement)) break;
        for (const track of batch.querySelectorAll('[data-shelf-track]')) shelfObservers.get(track)?.disconnect();
        batch.remove();
    }
    globalThis.scrollBy({ top: anchor.getBoundingClientRect().top - before, behavior: 'instant' });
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

const invite = document.querySelector('[data-invite-link]');
if (invite) {
    const link = invite.querySelector('input');
    const copy = invite.querySelector('button');
    const status = invite.querySelector('[role=status]');
    copy.hidden = false;
    copy.addEventListener('click', async () => {
        try {
            await globalThis.navigator.clipboard.writeText(link.value);
            status.textContent = 'Link copiado.';
        } catch {
            link.focus();
            link.select();
            status.textContent = 'O navegador não permitiu a cópia automática. Copie o link selecionado.';
        }
    });
}

const toast = document.querySelector('[data-editorial-toast]');
if (toast) {
    let timer;
    function dismiss() {
        globalThis.clearTimeout(timer);
        document.removeEventListener('visibilitychange', scheduleDismissal);
        toast.classList.add('is-closing');
        globalThis.setTimeout(() => toast.remove(), 170);
    }
    function scheduleDismissal() {
        globalThis.clearTimeout(timer);
        if (!document.hidden && !toast.matches(':hover, :focus-within')) {
            timer = globalThis.setTimeout(dismiss, 4000);
        }
    }
    toast.querySelector('button').addEventListener('click', dismiss);
    for (const event of ['pointerenter', 'pointerleave', 'focusin', 'focusout']) {
        toast.addEventListener(event, scheduleDismissal);
    }
    document.addEventListener('visibilitychange', scheduleDismissal);
    globalThis.addEventListener('pagehide', () => {
        document.removeEventListener('visibilitychange', scheduleDismissal);
        globalThis.clearTimeout(timer);
        toast.remove();
    }, { once: true });
    scheduleDismissal();
}

const workSearch = document.querySelector('.editorial-search');
if (workSearch) {
    const input = workSearch.elements.namedItem('q');
    const publication = workSearch.elements.namedItem('publicacao');
    const picker = document.querySelector('[data-publication-picker]');
    const publicationLabel = picker.querySelector('[data-publication-label]');
    const publicationLinks = picker.querySelectorAll('[data-publication-option]');
    let results = document.getElementById('work-results');
    const count = document.querySelector('.editorial-count');
    const summary = document.querySelector('[data-work-summary]');
    const error = document.querySelector('.editorial-search-error');
    let displayed = { term: input.defaultValue.trim(), status: publication.value };
    let pending;
    let timer;

    function cancelSearch() {
        globalThis.clearTimeout(timer);
        pending?.abort();
        pending = null;
        results.removeAttribute('aria-busy');
        error.hidden = true;
    }

    function searchUrl(term, status) {
        const url = new globalThis.URL(workSearch.action);
        if (term) url.searchParams.set('q', term);
        if (status) url.searchParams.set('publicacao', status);
        return url;
    }

    async function searchWorks() {
        const term = input.value.trim();
        const status = publication.value;
        if (term === displayed.term && status === displayed.status) return;
        const url = searchUrl(term, status);
        const request = new globalThis.AbortController();
        pending = request;
        results.setAttribute('aria-busy', 'true');
        try {
            const response = await globalThis.fetch(url, {
                signal: request.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok || response.redirected) throw new Error('Pesquisa indisponível');
            const page = new globalThis.DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.getElementById('work-results');
            if (!next) throw new Error('Resultados indisponíveis');
            if (request !== pending) return;
            results.replaceWith(next);
            results = next;
            count.textContent = next.dataset.total;
            summary.textContent = next.dataset.summary;
            history.replaceState(history.state, '', url);
            displayed = { term, status };
            for (const link of publicationLinks) {
                const value = link.dataset.publicationOption;
                link.href = searchUrl(term, value);
                if (value === status) {
                    link.setAttribute('aria-current', 'true');
                    publicationLabel.textContent = link.querySelector('span').textContent;
                } else link.removeAttribute('aria-current');
            }
        } catch {
            if (request === pending) error.hidden = false;
        } finally {
            if (request === pending) {
                pending = null;
                results.removeAttribute('aria-busy');
            }
        }
    }

    function scheduleSearch(event) {
        cancelSearch();
        if (!event.isComposing) timer = globalThis.setTimeout(searchWorks, 300);
    }
    input.addEventListener('input', scheduleSearch);
    input.addEventListener('compositionend', scheduleSearch);
    picker.addEventListener('click', event => {
        const link = event.target.closest('[data-publication-option]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        publication.value = link.dataset.publicationOption;
        picker.open = false;
        picker.querySelector('summary').focus();
        cancelSearch();
        void searchWorks();
    });
    workSearch.addEventListener('submit', event => {
        if (!error.hidden) return;
        event.preventDefault();
        if (pending) return;
        globalThis.clearTimeout(timer);
        void searchWorks();
    });
}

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
    initCatalogIntro();
    const updateFavorites = initLibrary(document);
    initFocus(initCatalogPagination(document, batch => {
        updateFavorites(batch);
        initShelves(batch);
    }, recycleTimeline));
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

function videoContentType(file) {
    if (/\.mp4$/i.test(file.name)) return 'video/mp4';
    if (/\.mkv$/i.test(file.name)) return 'video/x-matroska';
    return null;
}

const videoProviderBusy = 'O provedor está ocupado com outro envio ou processamento. Aguarde e clique em Continuar envio.';

async function sendVideoPart(url, file, contentType, uploadId, start, end) {
    const headers = {
        'Content-Type': contentType,
        'Content-Range': `bytes ${start}-${end - 1}/${file.size}`,
        'Upload-Id': uploadId,
    };
    const body = file.slice(start, end);
    const expectedStatus = end === file.size ? 202 : 204;
    let response;
    for (let attempt = 0; attempt < 4; attempt++) {
        response = await globalThis.fetch(url, { method: 'PUT', headers, body }).catch(() => null);
        if (response?.status === expectedStatus) return;
        if (response?.status === 404) throw new Error('O provedor recusou o arquivo.', { cause: 404 });
        if (response?.status === 507) throw new Error('O servidor está sem espaço para receber este arquivo.');
        if (response?.status === 409) throw new Error('O envio foi interrompido. Selecione o arquivo novamente para reiniciar.', { cause: 409 });
        if (response && response.status !== 429 && response.status < 500) throw new Error('O provedor recusou o arquivo.');
        if (attempt < 3) await new Promise(resolve => globalThis.setTimeout(resolve, 1000 * 2 ** attempt));
    }
    throw new Error(response?.status === 429 ? videoProviderBusy : 'O envio foi interrompido. Clique em Continuar envio para tentar novamente.');
}

function videoProblem(file, maxBytes) {
    if (!file) return '';
    if (file.size === 0) return 'O arquivo está vazio.';
    if (!videoContentType(file)) return 'Escolha um vídeo no formato MP4 ou MKV.';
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
    if (response.status === 413) throw new Error('O envio da ficha excedeu o limite. Verifique se a capa tem até 768 KiB.');
    const data = await response.json().catch(() => null);
    if (!response.ok || !data) throw new Error(Object.values(data?.errors ?? {})[0]?.[0] ?? data?.message ?? 'Não foi possível salvar o envio.');
    return data;
}

async function videoUploadTicket(endpoint, csrf, file) {
    const ticket = await uploadRequest(endpoint, csrf);
    const url = new globalThis.URL(ticket.url, location.origin);
    if (url.origin !== location.origin || !url.pathname.startsWith('/vod/upload/')) throw new Error('Endereço de upload inválido.');
    const problem = videoProblem(file, ticket.maxBytes);
    if (problem) throw new Error(problem);
    return { ...ticket, url };
}

async function transferVideo(endpoint, csrf, file, transfer, status) {
    let ticket = await videoUploadTicket(endpoint, csrf, file);
    const contentType = videoContentType(file);

    if (Number.isSafeInteger(ticket.chunkBytes) && ticket.chunkBytes > 0) {
        transfer.id ??= globalThis.crypto.randomUUID();
        while (transfer.offset < file.size) {
            status.textContent = `Enviando vídeo… ${Math.floor(transfer.offset * 100 / file.size)}%`;
            const end = Math.min(transfer.offset + ticket.chunkBytes, file.size);
            try {
                await sendVideoPart(ticket.url, file, contentType, transfer.id, transfer.offset, end);
            } catch (error) {
                if (error.cause !== 404) throw error;
                ticket = await videoUploadTicket(endpoint, csrf, file);
                await sendVideoPart(ticket.url, file, contentType, transfer.id, transfer.offset, end);
            }
            transfer.offset = end;
        }
    } else {
        const upload = await globalThis.fetch(ticket.url, { method: 'PUT', body: file, headers: { 'Content-Type': contentType } });
        if (upload.status === 429) throw new Error(videoProviderBusy);
        if (!upload.ok) throw new Error('O provedor recusou o arquivo.');
    }
}

const categoryPickers = document.querySelectorAll('[data-category-picker]');
for (const picker of categoryPickers) {
    const selection = picker.querySelector('[data-category-summary]');
    const help = picker.querySelector('[data-category-help]');
    picker.addEventListener('change', event => {
        if (!event.target.matches('input[type=checkbox]')) return;
        const selected = [...picker.querySelectorAll('input:checked')];
        if (selected.length > 8) {
            event.target.checked = false;
            if (help) help.textContent = 'O limite é de oito categorias.';
            return;
        }
        const names = selected.map(input => input.dataset.categoryName).join(', ');
        selection.textContent = names || picker.dataset.emptyLabel;
        selection.title = names;
        if (help) help.textContent = 'Selecione até oito categorias.';
    });
}

const editorialPickers = document.querySelectorAll('[data-category-picker], [data-type-picker], [data-publication-picker]');
for (const picker of editorialPickers) {
    const close = () => {
        picker.open = false;
        picker.querySelector('summary').focus();
    };
    picker.addEventListener('keydown', event => {
        if (!picker.open) return;
        if (event.key === 'Escape' || (event.key === 'Enter' && event.target.matches('input[type=radio]'))) {
            event.preventDefault();
            close();
        }
    });
    picker.addEventListener('click', event => {
        if (event.detail > 0 && event.target.matches('input[type=radio]')) close();
    });
}
if (editorialPickers.length > 0) {
    document.addEventListener('click', event => {
        for (const picker of editorialPickers) {
            if (picker.open && !picker.contains(event.target)) picker.open = false;
        }
    });
}

for (const form of document.querySelectorAll('[data-editorial-upload]')) {
    const input = form.querySelector('[data-video-file]');
    const status = form.querySelector('[role=status]');
    const actions = form.querySelectorAll('.editorial-publish-actions button, [data-save-title]');
    const button = form.querySelector('[data-save-title]');
    const savedWork = form.querySelector('[data-saved-work]');
    const cover = form.querySelector('[name=image]');
    const fields = [...form.querySelectorAll('input:not([type=hidden]), textarea, select')];
    const type = form.elements.namedItem('type');
    if (type) {
        const filmElements = form.querySelectorAll('[data-film-only]');
        const filmControls = form.querySelectorAll('[data-film-only] input:enabled');
        const seriesNote = form.querySelector('[data-series-note]');
        const updateMedia = () => {
            const series = type.value === 'series';
            for (const element of filmElements) element.hidden = series;
            for (const control of filmControls) control.disabled = series;
            seriesNote.hidden = !series;
            if (button.hasAttribute('data-publish-film')) {
                button.value = series ? '0' : '1';
                button.querySelector('span').textContent = series ? 'Salvar rascunho' : 'Salvar e publicar';
            }
        };
        form.addEventListener('change', event => {
            if (event.target.name === 'type') updateMedia();
        });
        updateMedia();
    }
    let transfer = { offset: 0 };
    let saved;
    let busy = false;

    form.addEventListener('submit', async event => {
        const file = !input.disabled || saved ? input.files[0] : null;
        if (!file && !busy && form.hasAttribute('data-optional-video')) return;
        event.preventDefault();
        if (busy || button.disabled) return;
        if (cover && cover.files[0]?.size > Number(cover.dataset.maxBytes)) {
            status.textContent = 'Envie uma capa de até 768 KiB.';
            return;
        }
        const problem = videoProblem(file, Number(form.dataset.maxBytes));
        if (problem) {
            status.textContent = problem;
            return;
        }
        const csrf = form.querySelector('[name=_token]').value;
        const body = new globalThis.FormData(form, button);
        if (file) body.set(form.dataset.videoNameField ?? 'video_name', file.name);
        const enabled = [...actions, ...fields].filter(control => !control.disabled);
        busy = true;
        for (const control of enabled) control.disabled = true;
        status.textContent = file ? 'Preparando envio do vídeo…' : 'Salvando obra…';
        try {
            saved ??= await uploadRequest(form.action, csrf, body);
            if (file && saved.ticketUrl) await transferVideo(saved.ticketUrl, csrf, file, transfer, status);
            if (file) status.textContent = 'Vídeo recebido para processamento.';
            location.assign(saved.destination);
        } catch (error) {
            busy = false;
            if (saved) {
                button.disabled = false;
                if (error.cause === 409) transfer = { offset: 0 };
                status.textContent = error.cause === 409
                    ? 'O envio foi interrompido. Clique em Continuar envio para reiniciar.' : error.message;
                button.querySelector('span').textContent = 'Continuar envio';
                savedWork.href = saved.destination;
                savedWork.hidden = false;
            } else {
                for (const control of enabled) control.disabled = false;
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

document.querySelector('.editorial-storage')?.addEventListener('click', event => {
    const opener = event.target.closest('[data-storage-delete]');
    if (opener) document.getElementById(opener.getAttribute('aria-controls')).showModal();
    event.target.closest('[data-storage-cancel-delete]')?.closest('dialog').close();
});

const ficha = document.querySelector('.editorial-ficha');
if (ficha) {
    const deletion = ficha.querySelector('#delete-title');
    if (deletion) {
        ficha.querySelector('[data-delete-title]').addEventListener('click', () => deletion.showModal());
        deletion.querySelector('[data-cancel-delete]').addEventListener('click', () => deletion.close());
    }
    openFichaSection();
    globalThis.addEventListener('hashchange', openFichaSection);

    let editing = false;
    ficha.addEventListener('input', () => { editing = true; });
    ficha.addEventListener('change', () => { editing = true; });
    ficha.addEventListener('submit', () => { editing = true; });
    for (const indicator of ficha.querySelectorAll('[data-media-progress]')) {
        const meter = indicator.querySelector('[data-media-meter]');
        const label = indicator.querySelector('[data-media-label]');
        const percent = indicator.querySelector('[data-media-percent]');
        const refresh = indicator.querySelector('[data-media-refresh]');
        const statusLabels = {
            pending: 'Aguardando envio',
            uploading: 'Verificando envio',
            processing: 'Em processamento',
            failed: 'Falha no processamento',
            expired: 'Envio não concluído',
            withdrawn: 'Retirado',
        };

        async function poll() {
            try {
                const response = await globalThis.fetch(indicator.dataset.mediaProgress, {
                    headers: { Accept: 'application/json' }, credentials: 'same-origin',
                });
                if (response.status >= 400 && response.status < 500) return;
                if (response.ok) {
                    const current = await response.json();
                    const cancel = indicator.querySelector('[data-cancel-upload]');
                    if (cancel) cancel.hidden = ['ready', 'failed', 'expired', 'withdrawn'].includes(current.state);
                    if (statusLabels[current.state]) label.textContent = statusLabels[current.state];
                    meter.hidden = !['processing', 'ready'].includes(current.state);
                    percent.hidden = meter.hidden || !Number.isInteger(current.progress);
                    if (Number.isInteger(current.progress)) {
                        meter.value = Math.max(meter.value, current.progress);
                        percent.textContent = `${meter.value}%`;
                    }
                    if (current.state === 'ready') {
                        label.textContent = 'Pronto';
                        label.dataset.tone = 'success';
                        if (editing) refresh.hidden = false;
                        else location.reload();
                        return;
                    }
                    if (['failed', 'expired', 'withdrawn'].includes(current.state)) {
                        label.dataset.tone = 'danger';
                        return;
                    }
                }
            } catch {
                // The next poll can pick up after a transient failure.
            }
            globalThis.setTimeout(poll, 3500);
        }

        void poll();
    }
}
