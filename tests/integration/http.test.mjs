import assert from 'node:assert/strict';
import { env } from 'node:process';
import { test } from 'node:test';
import { URL } from 'node:url';
import { chromium, request } from 'playwright';

const baseURL = env.CINE_BASE_URL;
const revision = env.CINE_EXPECTED_REVISION;
assert.ok(baseURL, 'CINE_BASE_URL deve apontar explicitamente para o Nginx');
const target = new URL(baseURL);
assert.ok(['http:', 'https:'].includes(target.protocol) && !target.username && !target.password, 'URL base inválida');
assert.match(revision ?? '', /^(?:[0-9a-f]{40}|local-unverified)$/, 'CINE_EXPECTED_REVISION inválida');

test('Nginx entrega uma resposta dinâmica do Laravel com a revisão e o marcador do banco', async () => {
    const api = await request.newContext({ baseURL });
    try {
        const probe = await api.get('/__cine/verify', { timeout: 12000, maxRedirects: 0 });
        assert.equal(probe.status(), 200, `Sonda dinâmica retornou HTTP ${probe.status()}`);
        assert.match(probe.headers()['cache-control'], /no-store/);
        assert.deepEqual(await probe.json(), {
            application: 'cine-laravel',
            revision,
            database_marker: 'cine-m0',
        });
    } finally {
        await api.dispose();
    }
});

test('Chromium abre o catálogo Blade e usa o CSS compilado pelo Vite', async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL });
        const css = page.waitForResponse(response => /\/build\/assets\/app-[\w-]+\.css$/.test(response.url()), { timeout: 10000 });
        const [home, stylesheet] = await Promise.all([page.goto('/', { timeout: 10000 }), css]);

        assert.equal(home?.status(), 200);
        assert.equal(stylesheet.status(), 200);
        assert.match(stylesheet.headers()['cache-control'], /immutable/);
        assert.equal(await page.getByRole('heading', { level: 1 }).textContent(), 'Catálogo');
        assert.equal(await page.getByText('Nenhum título disponível no momento.').count(), 1);

        const login = page.getByRole('link', { name: 'Entrar', exact: true });
        for (const width of [1440, 1021, 801, 651, 390, 320]) {
            await page.setViewportSize({ width, height: 800 });
            const bounds = await login.boundingBox();
            assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width, `Link de login fora da tela a ${width}px`);
            assert.equal(new URL(await login.getAttribute('href'), baseURL).pathname, '/login');
            assert.equal(await page.evaluate(() => globalThis.document.documentElement.scrollWidth), width);
        }
        await login.click();
        const card = page.getByRole('region', { name: 'Entrar no painel' });
        await card.getByRole('heading', { name: 'Entrar no painel' }).waitFor();
        await card.getByRole('button', { name: 'Entrar' }).waitFor();
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 800 });
            const bounds = await card.boundingBox();
            assert.ok(bounds && Math.abs(bounds.x + bounds.width / 2 - width / 2) <= 2, `Card de login desalinhado a ${width}px`);
            assert.equal(await page.evaluate(() => globalThis.document.documentElement.scrollWidth), width);
        }
    } finally {
        await browser.close();
    }
});

test('Nginx recusa caminhos do protótipo e do código interno', async () => {
    const api = await request.newContext({ baseURL });
    try {
        for (const path of ['/assets/catalog.js', '/assets/art/farol.webp', '/assets/filmes/spring.mp4', '/references/', '/references/prototipo/index.html', '/references/prototipo/assets/catalog.js', '/references/prototipo/assets/cine.js', '/.env', '/vendor/autoload.php', '/index.php']) {
            const response = await api.get(path, { timeout: 10000, maxRedirects: 0 });
            assert.equal(response.status(), 404, path);
        }
    } finally {
        await api.dispose();
    }
});
