import assert from 'node:assert/strict';
import console from 'node:console';
import { readFileSync } from 'node:fs';
import { env } from 'node:process';
import { test } from 'node:test';
import { chromium } from 'playwright';

const title = '10000000-0000-4000-8000-000000000001';
const version = '10000000-0000-4000-8000-000000000004';

test('reproduz HLS, carrega WebVTT e encerra novas entregas após retirada', { timeout: 90000 }, async () => {
    const browser = await chromium.launch();
    try {
        const viewer = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        await viewer.goto('/watch/estacao-das-orquideas');
        const start = globalThis.performance.now();
        const [authorization] = await Promise.all([
            viewer.waitForResponse(response => response.url().endsWith(`/playback/${version}/authorize`)),
            viewer.getByRole('button', { name: 'Carregar reprodução' }).click(),
        ]);
        assert.equal(authorization.status(), 200);
        assert.match(authorization.headers()['cache-control'], /no-store/);
        const ticket = await authorization.json();
        assert.equal(ticket.versionId, version);
        assert.equal(ticket.tracks[0].language, 'pt-BR');
        const playlist = await viewer.request.get(ticket.url);
        assert.equal(playlist.status(), 200);
        assert.match(await playlist.text(), /small\.m3u8/);
        await viewer.waitForFunction(() => globalThis.document.querySelector('video').readyState >= 2);
        const video = viewer.locator('video');
        await video.evaluate(element => element.play());
        await viewer.waitForFunction(() => globalThis.document.querySelector('video').currentTime > 0.2);
        console.log(`Início até reprodução efetiva: ${Math.round(globalThis.performance.now() - start)} ms`);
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
        await upload.locator('[data-video-file]').setInputFiles({ name: 'auditoria.mp4', mimeType: 'video/mp4', buffer: readFileSync('/app/audit/input.mp4') });
        const [received] = await Promise.all([
            operator.waitForResponse(response => response.request().method() === 'PUT' && response.url().includes('/vod/upload/'), { timeout: 10000 }),
            upload.getByRole('button', { name: 'Salvar e enviar' }).click(),
        ]);
        assert.equal(received.status(), 202);
        await operator.waitForURL(/envio=/);
        const ready = operator.getByText('Vídeo pronto: auditoria.mp4', { exact: true });
        for (let attempt = 0; attempt < 20 && !await ready.isVisible(); attempt++) {
            await operator.waitForTimeout(500);
            await operator.reload();
        }
        await ready.waitFor({ timeout: 5000 });

        const csrf = await viewer.locator('meta[name="csrf-token"]').getAttribute('content');
        const authorize = `/playback/${version}/authorize`;
        const renewed = await viewer.request.post(authorize, { headers: { 'X-CSRF-TOKEN': csrf } });
        assert.equal(renewed.status(), 200);
        const liveTicket = await renewed.json();
        assert.equal((await viewer.request.get(liveTicket.url)).status(), 200);
        const started = globalThis.performance.now();
        await operator.getByRole('button', { name: 'Retirar publicação' }).click();
        const denied = await viewer.request.get(liveTicket.url);
        const latency = Math.round(globalThis.performance.now() - started);
        assert.equal(denied.status(), 404);
        assert.ok(Date.now() < Date.parse(liveTicket.expiresAt));
        assert.ok(latency < 30000, 'Retirada excedeu o limite do exemplo');
        assert.equal((await viewer.request.post(authorize, { headers: { 'X-CSRF-TOKEN': csrf } })).status(), 404);
        assert.equal((await viewer.request.get('/title/estacao-das-orquideas')).status(), 404);
        assert.equal((await viewer.request.get('/title/relogio-de-papel')).status(), 200);
        console.log(`Retirada local, da ação à primeira negativa observada: ${latency} ms`);
    } finally {
        await browser.close();
    }
});

test('renova a reprodução pelo caminho nativo e retoma a posição', { timeout: 30000 }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        await page.addInitScript(() => {
            const media = globalThis.HTMLVideoElement.prototype;
            media.canPlayType = () => 'probably';
            Object.defineProperties(media, {
                src: {
                    set() {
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
            media.play = function () { this.dataset.playing = 'true'; return Promise.resolve(); };
            media.pause = function () { this.dataset.playing = 'false'; };
        });
        let authorizations = 0;
        await page.route('**/playback/*/authorize', async route => {
            const response = await route.fetch();
            const json = await response.json();
            authorizations++;
            if (authorizations === 1) json.expiresAt = new Date(Date.now() - 1000).toISOString();
            await route.fulfill({ response, json });
        });
        await page.goto('/watch/relogio-de-papel/episodes/10000000-0000-4000-8000-000000000003');
        await page.getByRole('button', { name: 'Carregar reprodução' }).click();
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
    } finally {
        await browser.close();
    }
});
