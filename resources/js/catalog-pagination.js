export function initCatalogPagination(document, initialize, recycle) {
    const list = document.querySelector('[data-page-items]');
    if (!list?.dataset.pageNext || typeof globalThis.IntersectionObserver !== 'function') return null;

    const status = document.querySelector('[data-page-status]');
    const fallback = document.querySelector('[data-page-fallback]');
    if (!status || !fallback) return null;
    const nextLink = fallback.querySelector('[data-next-page]');
    const episodeRange = fallback.querySelector('[data-episode-total]');
    const seen = new Set(Array.from(list.children, item => item.dataset.id));
    let next = list.dataset.pageNext;
    let page = Number(list.dataset.pageIndex);
    let pending;
    let controller;
    let failed = false;
    let paused = false;
    let restoring = false;

    const observer = new globalThis.IntersectionObserver(entries => {
        if (!restoring && entries.some(entry => entry.isIntersecting)) void load();
    }, { rootMargin: '0px 0px 180px' });

    function observe() {
        if (next && !pending && !failed && !paused && !restoring) observer.observe(status);
    }

    async function appendPage(signal) {
        const url = new globalThis.URL(next, document.baseURI);
        if (url.origin !== globalThis.location.origin) throw new Error('Página inválida');
        const response = await globalThis.fetch(url, {
            signal, headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok || response.redirected) throw new Error('Página indisponível');

        const template = document.createElement('template');
        template.innerHTML = await response.text();
        const incoming = template.content.querySelector('[data-page-items]');
        if (!incoming || Number(incoming.dataset.pageIndex) !== page + 1) throw new Error('Página inválida');
        if (signal.aborted) return;

        const batch = document.createDocumentFragment();
        page++;
        for (const item of [...incoming.children]) {
            const id = item.dataset.id;
            if (seen.has(id)) continue;
            seen.add(id);
            item.dataset.loadedPage = page;
            batch.append(item);
        }
        initialize(batch);
        list.append(batch);
        if (!restoring && list.hasAttribute('data-home-timeline')) recycle(list);
        next = incoming.dataset.pageNext;
        if (next && nextLink) nextLink.href = next;
        if (episodeRange) {
            const first = list.start;
            const last = first + list.children.length - 1;
            episodeRange.textContent = `${first}–${last} de ${episodeRange.dataset.episodeTotal} episódios`;
            if (nextLink) nextLink.hidden = !next;
        }
    }

    function load() {
        if (pending) return pending;
        if (!next || failed || paused) return null;

        observer.unobserve(status);
        controller = new globalThis.AbortController();
        const timeout = globalThis.setTimeout(() => controller.abort(new Error('Prazo de carregamento excedido')), 8000);
        list.setAttribute('aria-busy', 'true');
        status.textContent = 'Carregando mais…';
        pending = appendPage(controller.signal).catch(error => {
            if (error.name === 'AbortError') return;
            failed = true;
            fallback.hidden = false;
            status.textContent = 'Não foi possível carregar mais itens automaticamente.';
        }).finally(() => {
            globalThis.clearTimeout(timeout);
            controller = null;
            pending = null;
            list.removeAttribute('aria-busy');
            if (!failed) status.textContent = '';
            observe();
        });
        return pending;
    }

    if (episodeRange) {
        nextLink?.addEventListener('click', event => {
            if (!next || pending || failed || paused || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            void load();
        });
    } else {
        fallback.hidden = true;
    }
    status.hidden = false;
    globalThis.addEventListener('pagehide', () => {
        paused = true;
        observer.disconnect();
        controller?.abort();
    });
    globalThis.addEventListener('pageshow', () => {
        paused = false;
        observe();
    });
    observe();

    return async destination => {
        restoring = true;
        observer.unobserve(status);
        while (page < destination && next && !failed && !paused) {
            await load();
        }
        restoring = false;
        observe();
    };
}
