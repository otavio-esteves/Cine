const storage = () => globalThis.localStorage;
const validId = id => typeof id === 'string' && /^[a-z0-9-]{1,120}$/.test(id);
export const playbackDefaults = { captions: false, resumePlayback: true, rotateHighlights: true, tvMuted: false };

export function readLocal(key, fallback) {
    try {
        return JSON.parse(storage().getItem('cine.' + key)) ?? fallback;
    } catch {
        return fallback;
    }
}

export function writeLocal(key, value) {
    try {
        storage().setItem('cine.' + key, JSON.stringify(value));
        return true;
    } catch {
        return false;
    }
}

function favorites() {
    const ids = readLocal('list', []);
    return Array.isArray(ids) ? [...new Set(ids.filter(validId))] : [];
}

function validProgress(data) {
    if (!data || typeof data !== 'object') return {};
    return Object.fromEntries(Object.entries(data).slice(0, 1000).filter(([id, entry]) => validId(id) && entry
        && Number.isFinite(entry.time) && Number.isFinite(entry.duration) && entry.time >= 0
        && entry.duration > 0 && entry.time <= entry.duration && entry.duration <= 86400)
        .map(([id, entry]) => [id, {
            time: entry.time, duration: entry.duration, finished: entry.finished === true,
            updated: Number.isFinite(entry.updated) ? entry.updated : Date.now(),
            ...(validId(entry.version) ? { version: entry.version } : {}),
        }]));
}

export function initLibrary(document) {
    const selected = (button, list) => list.includes(button.dataset.favorite) || list.includes(button.dataset.legacyId);
    const updateFavorites = (scope = document) => {
        const list = favorites();
        for (const button of scope.querySelectorAll('[data-favorite]')) {
            const saved = selected(button, list);
            const label = saved ? 'Remover da minha lista' : 'Adicionar à minha lista';
            button.setAttribute('aria-pressed', String(saved));
            button.setAttribute('aria-label', label);
            button.title = label;
            const text = button.querySelector('[data-favorite-label]');
            if (text) text.textContent = label;
            button.hidden = false;
        }
    };
    const library = document.querySelector('[data-library]');
    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-favorite]');
        if (!button) return;
        const { favorite: id, legacyId } = button.dataset;
        const list = favorites();
        const next = selected(button, list) ? list.filter(entry => entry !== id && entry !== legacyId) : [...list, id];
        if (!writeLocal('list', next)) return;
        if (library) {
            render();
            (items.querySelector('[data-title-link]') ?? status).focus();
        } else updateFavorites();
    });
    updateFavorites();

    if (!library) return updateFavorites;
    const available = new Map();
    const checked = new Set();
    const items = library.querySelector('[data-library-items]');
    const status = library.querySelector('[data-library-status]');
    const more = library.querySelector('[data-library-more]');
    const clear = library.querySelector('[data-library-clear]');
    const clearDialog = library.querySelector('[data-library-clear-dialog]');
    const transfer = library.querySelector('[data-library-transfer]');
    let pending;
    const remaining = saved => saved.filter(id => !checked.has(id) && !available.has(id));
    const render = () => {
        const saved = favorites();
        const rows = [...new Set(saved.map(id => available.get(id)).filter(Boolean))];
        const current = [...new Set(saved.map(id => available.get(id)?.dataset.id ?? id))];
        if (current.length !== saved.length || current.some((id, index) => id !== saved[index])) writeLocal('list', current);
        items.replaceChildren(...rows.map(row => row.cloneNode(true)));
        status.textContent = rows.length ? '' : 'Sua lista está vazia.';
        status.hidden = rows.length > 0;
        more.hidden = remaining(saved).length === 0;
        clear.hidden = !saved.length && !readLocal('viewing', null)
            && Object.keys(playbackDefaults).every(key => readLocal(key, null) === null);
        updateFavorites();
    };
    const reset = () => {
        pending?.abort();
        pending = undefined;
        available.clear();
        checked.clear();
        more.disabled = false;
    };
    const load = async () => {
        const ids = remaining(favorites()).slice(0, 50);
        if (pending || ids.length === 0) return true;
        const controller = new globalThis.AbortController();
        pending = controller;
        more.disabled = true;
        status.textContent = 'Carregando favoritos…';
        status.hidden = false;
        try {
            const response = await globalThis.fetch(library.dataset.library, {
                method: 'POST', signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ ids }),
            });
            if (!response.ok) throw new Error('Lista indisponível');
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            if (controller.signal.aborted) return false;
            for (const row of template.content.children) {
                available.set(row.dataset.id, row);
                if (row.dataset.legacyId) available.set(row.dataset.legacyId, row);
            }
            for (const id of ids) checked.add(id);
            render();
            return true;
        } catch {
            if (!controller.signal.aborted) {
                status.textContent = 'Não foi possível carregar os favoritos. Tente novamente.';
                status.hidden = false;
            }
            return false;
        } finally {
            if (pending === controller) {
                pending = undefined;
                more.disabled = false;
            }
        }
    };
    more.addEventListener('click', load);
    clear.addEventListener('click', () => {
        clearDialog.returnValue = '';
        clearDialog.showModal();
    });
    clearDialog.addEventListener('close', () => {
        if (clearDialog.returnValue !== 'clear') return;
        try {
            for (const key of ['list', 'viewing', ...Object.keys(playbackDefaults)]) storage().removeItem('cine.' + key);
            reset();
            render();
            status.textContent = 'Dados deste navegador apagados. Sua lista está vazia.';
            status.focus();
        } catch {
            status.textContent = 'O navegador bloqueou a limpeza dos dados.';
            status.hidden = false;
        }
    });
    status.tabIndex = -1;
    transfer.hidden = false;
    transfer.querySelector('[data-library-export]').addEventListener('click', () => {
        const payload = {
            format: 1, list: favorites().slice(0, 1000), viewing: validProgress(readLocal('viewing', {})),
            ...Object.fromEntries(Object.entries(playbackDefaults).map(([key, value]) => [key, readLocal(key, value) === true])),
        };
        const objectUrl = globalThis.URL.createObjectURL(new globalThis.Blob([JSON.stringify(payload)], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = 'cine-dados-locais.json';
        link.click();
        globalThis.setTimeout(() => globalThis.URL.revokeObjectURL(objectUrl), 1000);
    });
    transfer.querySelector('[data-library-import]').addEventListener('submit', async event => {
        event.preventDefault();
        const file = event.target.querySelector('input').files[0];
        try {
            if (!file || file.size > 262144) throw new Error('Arquivo fora do limite');
            const data = JSON.parse(await file.text());
            if (data.format !== 1 || !Array.isArray(data.list) || typeof data.captions !== 'boolean') throw new Error('Formato desconhecido');
            if (!writeLocal('list', data.list.slice(0, 1000).filter(validId)) || !writeLocal('viewing', validProgress(data.viewing))
                || !Object.entries(playbackDefaults).every(([key, value]) => writeLocal(key, typeof data[key] === 'boolean' ? data[key] : value))) {
                throw new Error('Armazenamento indisponível');
            }
            reset();
            render();
            if (await load()) {
                status.textContent = 'Dados locais importados.';
                status.hidden = false;
                status.focus();
            }
        } catch {
            status.textContent = 'O arquivo de dados não pôde ser importado.';
            status.hidden = false;
        }
    });
    render();
    void load();
    return updateFavorites;
}
