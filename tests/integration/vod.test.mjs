import assert from 'node:assert/strict';
import { Buffer } from 'node:buffer';
import console from 'node:console';
import { readFileSync } from 'node:fs';
import { env } from 'node:process';
import { test } from 'node:test';
import { URL } from 'node:url';
import { chromium } from 'playwright';

const title = '10000000-0000-4000-8000-000000000001';
const version = '10000000-0000-4000-8000-000000000004';

const playbackAdvances = () => {
    const media = globalThis.document.querySelector('video');
    return !media.paused && media.currentTime > 0.2;
};

async function waitForPlayback(page) {
    const state = await page.waitForFunction(() => {
        const media = globalThis.document.querySelector('video');
        if (!media.paused && media.currentTime > 0.2) return 'playing';
        const start = globalThis.document.querySelector('[data-start]');
        if (!start.hidden && !start.disabled && start.textContent.trim() === 'Reproduzir') return 'manual';
        return false;
    });
    if (await state.jsonValue() === 'manual') {
        await page.locator('[data-start]').click();
        await page.waitForFunction(playbackAdvances);
    }
}

test('envia MP4 e MKV, reproduz HLS, carrega WebVTT e encerra entregas após retirada', { timeout: 90000 }, async () => {
    const browser = await chromium.launch();
    try {
        const viewer = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        const markup = await viewer.request.get('/watch/estacao-das-orquideas');
        assert.equal(markup.status(), 200);
        assert.doesNotMatch(await markup.text(), /<video\b[^>]*\bcontrols(?:\s|=|>)/);
        await viewer.goto('/title/estacao-das-orquideas');
        const start = globalThis.performance.now();
        const [authorization] = await Promise.all([
            viewer.waitForResponse(response => response.url().endsWith(`/playback/${version}/authorize`)),
            viewer.getByRole('link', { name: 'Assistir agora' }).click(),
        ]);
        assert.equal(authorization.status(), 200);
        assert.match(authorization.headers()['cache-control'], /no-store/);
        const ticket = await authorization.json();
        assert.equal(ticket.versionId, version);
        assert.equal(ticket.tracks[0].language, 'pt-BR');
        const playlist = await viewer.request.get(ticket.url);
        assert.equal(playlist.status(), 200);
        assert.match(await playlist.text(), /small\.m3u8/);
        const video = viewer.locator('video');
        await viewer.waitForFunction(playbackAdvances);
        assert.equal(await video.evaluate(element => element.controls), false);
        console.log(`Início até reprodução efetiva: ${Math.round(globalThis.performance.now() - start)} ms`);
        await viewer.getByRole('button', { name: 'Pausar', exact: true }).click();
        const seek = viewer.getByRole('slider', { name: 'Posição da reprodução' });
        const seekBox = await seek.boundingBox();
        await seek.click({ position: { x: seekBox.width / 2, y: seekBox.height / 2 } });
        await viewer.waitForFunction(() => {
            const media = globalThis.document.querySelector('video');
            const slider = globalThis.document.querySelector('[data-player-seek]');
            const fill = Number.parseFloat(globalThis.getComputedStyle(slider).getPropertyValue('--fill'));
            return media.paused && fill > 45 && fill < 55 && Math.abs(fill - 100 * media.currentTime / media.duration) < 0.1;
        });
        await seek.press('Home');
        assert.equal(await seek.evaluate(element => Number.parseFloat(globalThis.getComputedStyle(element).getPropertyValue('--fill'))), 0);
        const captions = await viewer.request.get(ticket.tracks[0].url);
        assert.equal(captions.status(), 200);
        assert.match(await captions.text(), /^WEBVTT/);
        assert.equal((await viewer.request.get(ticket.url.replace('index.m3u8', 'source.mp4'))).status(), 404);

        const operator = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        await operator.goto('/login');
        await operator.getByLabel('E-mail').fill('auditoria@cine.invalid');
        await operator.getByLabel('Senha').fill(env.CINE_AUDIT_PASSWORD);
        await operator.getByRole('button', { name: 'Entrar' }).click();
        await operator.getByLabel('Ou código de recuperação').fill('auditoria-local-uso-unico');
        await operator.getByRole('button', { name: 'Confirmar' }).click();
        await operator.waitForURL('**/conta');
        const header = operator.locator('.site-header');
        const editorialLink = header.getByRole('link', { name: 'Painel editorial' });
        const accountLink = header.getByRole('link', { name: 'Minha conta' });
        assert.ok((await editorialLink.boundingBox()).x < (await accountLink.boundingBox()).x);
        await operator.setViewportSize({ width: 320, height: 720 });
        const mobileNav = operator.getByRole('navigation', { name: 'Navegação principal' });
        const mobileEditorialLink = mobileNav.getByRole('link', { name: 'Painel editorial' });
        const mobileAccountLink = mobileNav.getByRole('link', { name: 'Minha conta' });
        assert.ok((await mobileEditorialLink.boundingBox()).x < (await mobileAccountLink.boundingBox()).x);
        await mobileEditorialLink.click();
        await operator.waitForURL('**/admin');
        const list = operator.getByRole('region', { name: 'Painel editorial' });
        const create = list.getByRole('link', { name: 'Nova obra' });
        const search = list.getByRole('searchbox', { name: 'Pesquisar obras' });
        const submit = list.getByRole('button', { name: 'Buscar' });
        const headerItems = [list.getByRole('heading', { name: 'Painel editorial' }), search, submit, create];
        const centers = await Promise.all(headerItems.map(async item => {
            const box = await item.boundingBox();
            return box.y + box.height / 2;
        }));
        assert.ok(centers[0] < centers[1]);
        assert.ok(Math.max(...centers.slice(1)) - Math.min(...centers.slice(1)) < 2);
        let requests = 0;
        operator.on('request', request => {
            if (request.resourceType() === 'fetch' && new URL(request.url()).pathname === '/admin') requests++;
        });
        await search.pressSequentially('orquideas');
        await list.getByText('1 resultado', { exact: true }).waitFor();
        assert.equal(requests, 1);
        assert.equal(await search.evaluate(input => input === globalThis.document.activeElement), true);
        assert.equal(new URL(operator.url()).searchParams.get('q'), 'orquideas');
        await search.fill('xyz-inexistente');
        await list.getByText('Nenhuma obra encontrada').waitFor();
        await search.clear();
        await list.getByText('2 obras cadastradas', { exact: true }).waitFor();
        assert.equal(new URL(operator.url()).search, '');
        await search.fill('orquideas');
        await submit.click();
        await list.getByText('1 resultado', { exact: true }).waitFor();
        const publication = list.locator('[data-publication-picker]');
        await publication.locator('summary').click();
        await publication.getByRole('link', { name: 'Não publicadas', exact: true }).click();
        await list.getByText('Nenhuma obra encontrada').waitFor();
        assert.equal(new URL(operator.url()).searchParams.get('q'), 'orquideas');
        assert.equal(new URL(operator.url()).searchParams.get('publicacao'), 'nao-publicadas');
        await publication.locator('summary').click();
        await publication.getByRole('link', { name: 'Publicadas', exact: true }).click();
        await list.getByText('1 resultado', { exact: true }).waitFor();
        assert.equal(await list.getByRole('row').count(), 1);
        assert.ok(await operator.evaluate(() => globalThis.document.documentElement.scrollWidth <= globalThis.innerWidth));
        const titleUrl = `**/admin/titles/${title}`;
        const work = operator.getByRole('row').filter({ hasText: 'Estação das Orquídeas' });
        const statusCell = work.getByRole('cell', { name: 'Publicada' });
        await statusCell.scrollIntoViewIfNeeded();
        const statusBox = await statusCell.boundingBox();
        await operator.mouse.click(statusBox.x + statusBox.width - 4, statusBox.y + statusBox.height / 2);
        await operator.waitForURL(titleUrl);

        await operator.goBack();
        await operator.setViewportSize({ width: 1280, height: 720 });
        await work.getByRole('link').press('Enter');
        await operator.waitForURL(titleUrl);
        const upload = operator.locator('form[data-editorial-upload]');
        const toast = operator.locator('[data-editorial-toast]');
        const picker = upload.locator('[data-category-picker]');
        const category = picker.getByRole('checkbox', { name: 'Ficção', exact: true });
        assert.equal(await category.isVisible(), false);
        await picker.locator('summary').click();
        assert.equal(await category.isChecked(), true);
        await picker.locator('summary').click();
        assert.equal(await category.isVisible(), false);
        await operator.getByRole('heading', { name: 'Estação das Orquídeas' }).waitFor();
        const publish = upload.getByRole('button', { name: 'Salvar e publicar', exact: true });
        const actions = upload.locator('.editorial-publish-actions button');
        const boxes = await actions.evaluateAll(buttons => buttons.map(button => {
            const { x, y } = button.getBoundingClientRect();
            return { label: button.textContent.trim(), x, y };
        }));
        assert.deepEqual(boxes.map(box => box.label), ['Deletar obra', 'Remover publicação', 'Salvar e publicar']);
        assert.ok(boxes.every((box, index) => box.y === boxes[0].y && (!index || box.x > boxes[index - 1].x)));
        assert.equal(await publish.evaluate(button => button.value), '1');
        const cover = upload.locator('[name="image"]');
        await cover.setInputFiles({ name: 'capa-grande.png', mimeType: 'image/png', buffer: Buffer.alloc(1024 ** 2 + 1) });
        await publish.click();
        await upload.getByText('Envie uma capa de até 768 KiB.', { exact: true }).waitFor();
        await cover.setInputFiles([]);
        for (const [name, fixture, contentType] of [
            ['auditoria.mp4', '/app/audit/input.mp4', 'video/mp4'],
            ['auditoria.MKV', '/app/audit/episode.mkv', 'video/x-matroska'],
        ]) {
            const previous = operator.url();
            await upload.locator('[data-video-file]').setInputFiles({ name, mimeType: 'application/octet-stream', buffer: readFileSync(fixture) });
            const [received] = await Promise.all([
                operator.waitForResponse(response => response.request().method() === 'PUT' && response.url().includes('/vod/upload/'), { timeout: 10000 }),
                publish.click(),
            ]);
            assert.equal(received.status(), 202);
            assert.equal(received.request().headers()['content-type'], contentType);
            await operator.waitForURL(url => url.href !== previous && url.searchParams.has('envio'));
            const videoId = new URL(operator.url()).searchParams.get('envio');
            assert.ok(videoId);
            const endpoint = `${new URL(operator.url()).pathname}/media/${videoId}/progress`;
            let progress = await (await operator.request.get(endpoint)).json();
            for (let attempt = 0; attempt < 20 && progress.state !== 'ready'; attempt++) {
                await operator.waitForTimeout(500);
                progress = await (await operator.request.get(endpoint)).json();
            }
            assert.equal(progress.state, 'ready');
            const channel = await viewer.request.get('/tv', { headers: { Accept: 'application/json' } });
            assert.equal(channel.status(), 200);
            const { position, remaining } = await channel.json();
            assert.ok(Math.abs(position + remaining - 8) < 0.01);
            await toast.getByText('Obra publicada.', { exact: true }).waitFor({ timeout: 12000 });
            const box = await toast.boundingBox();
            assert.ok(box.y < 120 && operator.viewportSize().width - box.x - box.width <= 32);
            assert.equal(await toast.evaluate(el => globalThis.getComputedStyle(el).position), 'fixed');
            await toast.getByRole('button', { name: 'Fechar notificação' }).click();
            await toast.waitFor({ state: 'detached', timeout: 1500 });
        }

        const mkvVersion = new URL(operator.url()).searchParams.get('envio');
        assert.ok(mkvVersion);
        assert.equal(await operator.getByRole('button', { name: 'Atualizar publicação' }).count(), 0);
        const captionsPanel = operator.locator('[data-caption-version="' + mkvVersion + '"]');
        await operator.getByText('Legendas em português', { exact: true }).click();
        for (const action of ['Enviar legenda', 'Substituir legenda']) {
            await captionsPanel.locator('[name="captions"]').setInputFiles({
                name: 'exemplo.vtt', mimeType: 'text/vtt',
                buffer: Buffer.from(`WEBVTT\n\n00:00:00.000 --> 00:00:03.000\n${action}\n`),
            });
            await captionsPanel.getByLabel('Origem da legenda').fill('Exemplo sintético');
            await captionsPanel.getByRole('button', { name: action }).click();
            await captionsPanel.getByText('Legenda disponível', { exact: false }).waitFor();
        }
        const authorize = `/playback/${mkvVersion}/authorize`;
        const [mkvAuthorization] = await Promise.all([
            viewer.waitForResponse(response => response.url().endsWith(authorize)),
            viewer.reload(),
        ]);
        assert.equal(mkvAuthorization.status(), 200);
        const { url: mkvPlaylist } = await mkvAuthorization.json();
        assert.equal((await viewer.request.get(mkvPlaylist.replace('index.m3u8', 'source.mkv'))).status(), 404);
        await waitForPlayback(viewer);

        const csrf = await viewer.locator('meta[name="csrf-token"]').getAttribute('content');
        await viewer.mouse.move(50, 240);
        await viewer.getByRole('button', { name: 'Legendas' }).click();
        await viewer.waitForFunction(() => globalThis.document.querySelector('video').textTracks[0]?.cues?.[0]?.text === 'Substituir legenda');
        await captionsPanel.getByRole('button', { name: 'Retirar legenda desta versão' }).click();
        await captionsPanel.getByText(/Legenda retirada/).waitFor();
        const renewed = await viewer.request.post(authorize, { headers: { 'X-CSRF-TOKEN': csrf } });
        assert.equal(renewed.status(), 200);
        const liveTicket = await renewed.json();
        assert.deepEqual(liveTicket.tracks, []);
        assert.equal((await viewer.request.get(liveTicket.url)).status(), 200);
        const started = globalThis.performance.now();
        await operator.getByRole('button', { name: 'Remover publicação' }).click();
        await toast.getByText('Obra retirada do catálogo.', { exact: true }).waitFor();
        const denied = await viewer.request.get(liveTicket.url);
        const latency = Math.round(globalThis.performance.now() - started);
        assert.equal(denied.status(), 404);
        assert.ok(Date.now() < Date.parse(liveTicket.expiresAt));
        assert.ok(latency < 30000, 'Retirada excedeu o limite do exemplo');
        assert.equal((await viewer.request.post(authorize, { headers: { 'X-CSRF-TOKEN': csrf } })).status(), 404);
        assert.equal((await viewer.request.get('/title/estacao-das-orquideas')).status(), 404);
        assert.equal((await viewer.request.get('/title/relogio-de-papel')).status(), 200);
        console.log(`Retirada local, da ação à primeira negativa observada: ${latency} ms`);
        await toast.waitFor({ state: 'detached', timeout: 6500 });

        await operator.goto('/admin');
        await list.getByRole('link', { name: 'Nova obra' }).click();
        await upload.getByLabel('Título', { exact: true }).fill('Rascunho temporário');
        await upload.getByLabel('Slug', { exact: true }).fill('rascunho-temporario');
        const typePicker = upload.locator('[data-type-picker]');
        await typePicker.locator('summary').click();
        await typePicker.locator('.filter-choice').filter({ hasText: 'Série' }).click();
        assert.equal(await upload.locator('[data-video-file]').isVisible(), false);
        await upload.getByRole('button', { name: 'Salvar rascunho', exact: true }).click();
        await toast.getByText('Ficha salva.', { exact: true }).waitFor();
        await operator.getByText('Temporadas e episódios', { exact: true }).waitFor();
        const remove = operator.getByRole('button', { name: 'Deletar obra', exact: true });
        await remove.waitFor();
        const draftUrl = operator.url();
        await remove.click();
        const dialog = operator.getByRole('dialog', { name: /Rascunho temporário/ });
        await dialog.getByRole('button', { name: 'Cancelar' }).click();
        await dialog.waitFor({ state: 'hidden' });
        await remove.click();
        await dialog.getByRole('button', { name: 'Deletar definitivamente' }).click();
        await operator.waitForURL('**/admin');
        await toast.getByText('Obra deletada.', { exact: true }).waitFor();
        assert.equal((await operator.request.get(draftUrl)).status(), 404);
    } finally {
        await browser.close();
    }
});

test('abre o vídeo com som e pede um clique se o navegador bloquear a reprodução ao recarregar', { timeout: 30000 }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL, viewport: { width: 390, height: 800 } });
        const video = page.locator('video');
        const start = page.locator('[data-start]');
        await page.goto('/title/relogio-de-papel');
        await page.locator('.episode-play').first().click();
        await page.waitForFunction(playbackAdvances);
        assert.equal(await video.evaluate(element => element.muted), false);
        await page.getByRole('button', { name: 'Silenciar' }).click();
        assert.equal(await video.evaluate(element => element.muted), true);

        await page.addInitScript(() => {
            const media = globalThis.HTMLVideoElement.prototype;
            const play = media.play;
            let interacted = false;
            globalThis.document.addEventListener('pointerdown', () => { interacted = true; }, { capture: true, once: true });
            media.play = function () {
                if (!this.muted && !interacted) {
                    return Promise.reject(new globalThis.DOMException('Som requer interação', 'NotAllowedError'));
                }
                return play.call(this);
            };
        });
        await page.reload();
        await start.waitFor();
        assert.equal((await start.textContent()).trim(), 'Reproduzir');
        assert.deepEqual(await video.evaluate(element => [element.paused, element.muted]), [true, false]);
        await start.click();
        await page.waitForFunction(playbackAdvances);
        assert.equal(await video.evaluate(element => element.muted), false);
        await start.waitFor({ state: 'hidden' });
    } finally {
        await browser.close();
    }
});

test('abre o episódio pelo card e oculta os controles até haver outra interação', { timeout: 30000 }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL, hasTouch: true, reducedMotion: 'reduce',
            viewport: { width: 1280, height: 800 } });
        page.setDefaultTimeout(7000);
        await page.goto('/title/relogio-de-papel');
        const episodes = page.getByRole('region', { name: 'Episódios' });
        const card = episodes.locator('.episode-card').first();
        await card.getByRole('link', { name: 'Assistir O Primeiro Ponteiro' }).waitFor();
        const heading = card.getByRole('heading');
        assert.equal((await heading.textContent()).trim(), 'O Primeiro Ponteiro');
        const artwork = card.locator('.episode-art');
        const titleBox = await heading.boundingBox();
        assert.ok(titleBox.y < (await artwork.boundingBox()).y);
        const columns = () => episodes.locator('.episodes').evaluate(list => globalThis.getComputedStyle(list).gridTemplateColumns.split(' ').length);
        assert.equal(await columns(), 4);
        await page.setViewportSize({ width: 390, height: 800 });
        assert.equal(await columns(), 1);
        await artwork.scrollIntoViewIfNeeded();
        const frame = await artwork.boundingBox();
        await page.touchscreen.tap(frame.x + frame.width / 2, frame.y + frame.height / 2);
        await page.waitForURL('**/watch/relogio-de-papel/episodes/*');
        await waitForPlayback(page);

        const controls = page.locator('[data-player-controls]');
        const settings = page.locator('.player-settings');
        const video = page.locator('video');
        await page.getByLabel('Opções de reprodução').click();
        await page.getByLabel('Velocidade').selectOption('0.75');
        await controls.waitFor({ state: 'hidden', timeout: 7000 });
        assert.equal(await settings.getAttribute('open'), null);
        assert.equal(await page.locator('.player-heading').isVisible(), false);
        assert.equal(await video.evaluate(element => element.paused), false);
        await page.touchscreen.tap(180, 230);
        await controls.waitFor();
        assert.equal(await video.evaluate(element => element.paused), false);
        await controls.waitFor({ state: 'hidden', timeout: 7000 });
        await video.evaluate(element => { element.currentTime = 0; });
        await page.keyboard.press('Tab');
        await controls.waitFor();
        const pause = page.getByRole('button', { name: 'Pausar', exact: true });
        await page.keyboard.press('Tab');
        await pause.and(page.locator(':focus-visible')).waitFor();
        await page.waitForTimeout(3700);
        assert.equal(await pause.and(page.locator(':focus-visible')).count(), 1);
        await page.keyboard.press('Space');
        assert.equal(await video.evaluate(element => element.paused), true);
    } finally {
        await browser.close();
    }
});

test('mostra o carregamento no centro e retoma do ponto da interrupção sem pedir um clique', { timeout: 30000 }, async () => {
    const browser = await chromium.launch();
    let restoreNetwork;
    let resumeAuthorization;
    const interruption = new Promise(resolve => { restoreNetwork = resolve; });
    const reconnection = new Promise(resolve => { resumeAuthorization = resolve; });
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL, viewport: { width: 390, height: 800 } });
        let authorizations = 0;
        await page.route('**/authorize', async route => {
            authorizations++;
            if (authorizations === 2) {
                restoreNetwork();
                await reconnection;
            }
            await route.continue();
        });
        await page.route(/\/vod\/play\/.*\/(?:small|large)-000[2-7]\.ts$/, async route => {
            if (authorizations === 1) {
                await interruption;
                await route.abort().catch(() => {});
            } else {
                await route.continue();
            }
        });

        await page.goto('/watch/relogio-de-papel/episodes/10000000-0000-4000-8000-000000000003');
        await waitForPlayback(page);
        const loading = page.locator('[data-player-loading]');
        await loading.getByText('Carregando vídeo…', { exact: true }).waitFor();
        assert.equal(authorizations, 1);
        const video = page.locator('video');
        const frame = page.locator('[data-player-frame]');
        await frame.waitFor();
        const frozen = await frame.evaluate(canvas => canvas.toDataURL());
        assert.ok(frozen.length > 100);
        assert.equal(await video.getAttribute('poster'), null);
        const stalledAt = await video.evaluate(element => element.currentTime);
        assert.ok(stalledAt >= 1.5);
        const [loaderBox, playerBox] = await Promise.all([loading.boundingBox(), video.boundingBox()]);
        assert.ok(Math.abs(loaderBox.x + loaderBox.width / 2 - playerBox.x - playerBox.width / 2) < 2);
        assert.ok(Math.abs(loaderBox.y + loaderBox.height / 2 - playerBox.y - playerBox.height / 2) < 2);

        await loading.getByText('Reconectando…', { exact: true }).waitFor();
        await frame.waitFor();
        assert.equal(await frame.evaluate(canvas => canvas.toDataURL()), frozen);
        const nextFrame = video.evaluate(element => new Promise(resolve => {
            element.addEventListener('playing', () => resolve(element.currentTime), { once: true });
        }));
        resumeAuthorization();
        const resumedAt = await nextFrame;
        assert.ok(resumedAt >= stalledAt - 0.25);
        await page.waitForFunction(position => {
            const media = globalThis.document.querySelector('video');
            return !media.paused && media.currentTime > position + 0.25;
        }, stalledAt, { timeout: 15000 });
        assert.equal(authorizations, 2);
        await loading.waitFor({ state: 'hidden' });
        await frame.waitFor({ state: 'hidden' });
        await page.mouse.move(50, 240);
        await page.getByRole('button', { name: 'Pausar', exact: true }).click();
        await video.evaluate(element => element.dispatchEvent(new globalThis.Event('waiting')));
        assert.equal(await loading.isVisible(), false);
        assert.equal(await video.evaluate(element => element.paused), true);
    } finally {
        restoreNetwork();
        resumeAuthorization();
        await browser.close();
    }
});

test('renova a reprodução nativa e troca a qualidade preservando posição e pausa', { timeout: 30000 }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        await page.addInitScript(() => {
            const media = globalThis.HTMLVideoElement.prototype;
            media.canPlayType = () => 'probably';
            Object.defineProperties(media, {
                src: {
                    set(url) {
                        this.dataset.sourceUrl = url;
                        this.dataset.sourceLoads = String(Number(this.dataset.sourceLoads || 0) + 1);
                        globalThis.queueMicrotask(() => this.dispatchEvent(new globalThis.Event('loadedmetadata')));
                    },
                },
                duration: { get: () => 90 },
                currentTime: {
                    get() { return Number(this.dataset.time || 0); },
                    set(time) { this.dataset.time = String(time); },
                },
                paused: { get() { return this.dataset.playing !== 'true'; } },
            });
            media.load = function () { this.currentTime = 0; };
            media.play = function () {
                this.dataset.playing = 'true';
                this.dispatchEvent(new globalThis.Event('play'));
                return Promise.resolve();
            };
            media.pause = function () {
                this.dataset.playing = 'false';
                this.dispatchEvent(new globalThis.Event('pause'));
            };
        });
        let authorizations = 0;
        await page.route('**/playback/*/authorize', async route => {
            const response = await route.fetch();
            const json = await response.json();
            authorizations++;
            if (authorizations === 1) json.expiresAt = new Date(Date.now() - 1000).toISOString();
            await route.fulfill({ response, json });
        });
        await page.route('**/vod/play/**/index.m3u8', route => route.fulfill({
            contentType: 'application/vnd.apple.mpegurl',
            body: '#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=300000,RESOLUTION=640x360\nleve.m3u8\n'
                + '#EXT-X-STREAM-INF:BANDWIDTH=1000000,RESOLUTION=1280x720\noriginal.m3u8\n',
        }));
        await page.goto('/watch/relogio-de-papel/episodes/10000000-0000-4000-8000-000000000003');
        const video = page.locator('video');
        await page.waitForFunction(() => globalThis.document.querySelector('video').dataset.playing === 'true', undefined, { timeout: 5000 });
        await page.getByRole('link', { name: 'Voltar para a ficha' }).focus();
        await page.keyboard.press('k');
        assert.equal(await video.evaluate(element => element.paused), false);
        await video.evaluate(element => {
            element.currentTime = 2;
            element.dispatchEvent(new globalThis.Event('error'));
        });
        await page.waitForFunction(() => {
            const current = globalThis.document.querySelector('video');
            return current.dataset.sourceLoads === '2' && !current.paused && current.currentTime === 2;
        }, undefined, { timeout: 5000 });
        assert.equal(authorizations, 2);

        await page.getByRole('button', { name: 'Pausar' }).click();
        await page.getByLabel('Opções de reprodução').click();
        const quality = page.getByLabel('Qualidade');
        await quality.selectOption({ label: 'Original · 720p' });
        assert.match(await video.getAttribute('data-source-url'), /\/original\.m3u8$/);
        assert.deepEqual(await video.evaluate(element => [element.paused, element.currentTime]), [true, 2]);
        await quality.selectOption({ label: '360p' });
        assert.match(await video.getAttribute('data-source-url'), /\/leve\.m3u8$/);
        assert.deepEqual(await video.evaluate(element => [element.paused, element.currentTime]), [true, 2]);
        await quality.selectOption({ label: 'Automática' });
        assert.match(await video.getAttribute('data-source-url'), /\/index\.m3u8$/);
        const settings = page.locator('.player-settings');
        assert.equal(await settings.getAttribute('open'), '');
        await video.click();
        assert.equal(await settings.getAttribute('open'), null);
        assert.equal(await video.evaluate(element => element.paused), true);
        assert.equal(authorizations, 2);
    } finally {
        await browser.close();
    }
});

test('renova a legenda após pausa longa e informa falha da faixa', { timeout: 30000 }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        let authorizations = 0;
        page.on('request', request => { if (request.url().endsWith('/authorize')) authorizations++; });
        await page.goto('/watch/relogio-de-papel/episodes/10000000-0000-4000-8000-000000000003');
        await waitForPlayback(page);
        const playbackAuthorizations = authorizations;
        await page.getByRole('button', { name: 'Pausar', exact: true }).click();
        const button = page.getByRole('button', { name: 'Legendas' });
        await page.clock.setFixedTime(new Date(Date.now() + 130000));
        await button.click();
        await page.waitForFunction(() => globalThis.document.querySelector('video').textTracks[0]?.cues?.length > 0);
        assert.equal(authorizations, playbackAuthorizations + 1);
        assert.equal(await page.locator('video').evaluate(video => video.paused), true);
        await button.click();
        await page.route('**/captions/**', route => route.fulfill({ status: 403, body: '' }));
        await button.click();
        await page.getByText('Legenda indisponível. Tente ativá-la novamente.').waitFor();
        assert.equal(await button.getAttribute('aria-pressed'), 'false');
    } finally {
        await browser.close();
    }
});
