import assert from 'node:assert/strict';
import { Buffer } from 'node:buffer';
import { env } from 'node:process';
import { test } from 'node:test';
import { chromium } from 'playwright';

test('busca, ficha, foco, links antigos e lista local no Laravel', { skip: !env.CINE_CATALOG_AUDIT_URL }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL, reducedMotion: 'reduce' });
        const response = await page.goto('/search?q=estacao&category=ficcao');
        assert.ok(response?.ok());
        assert.match(response.headers()['content-security-policy'], /script-src 'self'/);
        await page.getByRole('link', { name: /Estação das Orquídeas/ }).click();
        await page.getByRole('heading', { name: 'Estação das Orquídeas' }).waitFor();
        await page.waitForFunction(() => globalThis.document.activeElement?.id === 'page-heading');
        await page.getByRole('button', { name: 'Adicionar à minha lista' }).click();
        await page.goBack();
        await page.waitForFunction(() => globalThis.document.activeElement?.textContent.includes('Estação das Orquídeas'));
        const unavailable = '10000000-0000-4000-8000-000000000099';
        await page.evaluate(id => {
            const saved = JSON.parse(globalThis.localStorage.getItem('cine.list'));
            globalThis.localStorage.setItem('cine.list', JSON.stringify([...saved, id]));
        }, unavailable);
        await page.getByRole('link', { name: 'Minha lista' }).click();
        await page.getByRole('link', { name: 'Estação das Orquídeas' }).waitFor();
        assert.equal(await page.locator('[data-library-items] > li').count(), 1);
        assert.ok(await page.evaluate(id => JSON.parse(globalThis.localStorage.getItem('cine.list')).includes(id), unavailable));
        await page.evaluate(() => globalThis.localStorage.setItem('cine.captions', 'true'));
        const clear = page.getByRole('button', { name: 'Limpar dados deste dispositivo' });
        const confirmation = page.getByRole('dialog', { name: 'Limpar dados deste navegador?' });
        await clear.click();
        await confirmation.getByRole('button', { name: 'Cancelar' }).click();
        assert.equal(await page.locator('[data-library-items] > li').count(), 1);
        assert.equal(await page.evaluate(() => globalThis.localStorage.getItem('cine.captions')), 'true');
        await clear.click();
        await confirmation.getByRole('button', { name: 'Limpar dados', exact: true }).click();
        await page.getByText('Dados deste navegador apagados. Sua lista está vazia.').waitFor();
        assert.equal(await page.evaluate(() => globalThis.localStorage.getItem('cine.captions')), null);
        const legacy = 'a'.repeat(120);
        await page.getByText('Importar ou exportar dados').click();
        await page.getByLabel('Arquivo de dados do Cine').setInputFiles({
            name: 'cine.json', mimeType: 'application/json',
            buffer: Buffer.from(JSON.stringify({ format: 1, captions: false, list: [legacy, legacy + 'a', 'fixture-estacao'] })),
        });
        await page.getByRole('button', { name: 'Importar e substituir os dados locais' }).click();
        await page.getByText('Dados locais importados.').waitFor();
        assert.deepEqual(await page.evaluate(() => JSON.parse(globalThis.localStorage.getItem('cine.list'))),
            [legacy, '10000000-0000-4000-8000-000000000001']);
        await page.goto('/#titulo/fixture-estacao');
        await page.waitForURL('**/title/estacao-das-orquideas');
        await page.goto('/');
        await page.locator('.hero [data-slide]:visible').waitFor();
        await page.getByRole('link', { name: 'Buscar', exact: true }).click();
        await page.getByRole('searchbox', { name: 'Buscar no catálogo' }).fill('estacao');
        await page.getByRole('dialog').getByRole('link', { name: /Estação das Orquídeas/ }).waitFor();
        await page.keyboard.press('Escape');
        await page.getByRole('dialog').waitFor({ state: 'hidden' });
        await page.getByRole('button', { name: 'Mostrar Relógio de Papel' }).click();
        await page.locator('[data-slide="1"]').waitFor();
        await page.getByRole('button', { name: 'Destaque anterior' }).click();
        await page.locator('[data-slide="0"]').waitFor();
        await page.getByRole('button', { name: 'Próximo destaque' }).click();
        await page.locator('[data-slide="1"]').waitFor();
        await page.route('**/highlights', route => route.fulfill({ body: '<span data-highlight-id="10000000-0000-4000-8000-000000000001"></span>' }));
        await page.locator('[data-slide="1"] a').focus();
        await page.getByRole('button', { name: 'Próximo destaque' }).click();
        await page.locator('[data-slide="1"]').waitFor({ state: 'detached' });
        await page.getByRole('button', { name: 'Próximo destaque' }).waitFor({ state: 'hidden' });
        await page.waitForFunction(() => Boolean(globalThis.document.activeElement?.closest('[data-slide="0"]')));
        await page.setViewportSize({ width: 390, height: 844 });
        const mobile = page.getByRole('navigation', { name: 'Navegação principal' });
        await mobile.getByRole('link', { name: 'Explorar' }).click();
        await page.getByRole('heading', { name: 'Explorar' }).waitFor();
        assert.equal(await page.evaluate(() => globalThis.document.documentElement.scrollWidth), 390);
    } finally {
        await browser.close();
    }
});

test('a navegação e os filtros cabem em um celular de 320 px', { skip: !env.CINE_CATALOG_AUDIT_URL }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({
            baseURL: env.CINE_CATALOG_AUDIT_URL,
            viewport: { width: 320, height: 568 },
            isMobile: true,
            hasTouch: true,
            reducedMotion: 'reduce',
        });
        await page.goto('/');
        await page.getByRole('link', { name: 'Cinne TV' }).waitFor();
        await page.getByRole('navigation', { name: 'Navegação principal' })
            .getByRole('link', { name: 'Explorar' }).tap();
        const types = page.getByRole('navigation', { name: 'Tipos de conteúdo' });
        await types.getByRole('link', { name: 'Séries' }).tap();
        assert.equal(await types.getByRole('link', { name: 'Séries' }).getAttribute('aria-current'), 'page');

        await page.goto('/search?q=estacao');
        const menus = page.locator('.browse .filter-menu');
        assert.equal(await menus.count(), 2);
        for (const menu of await menus.all()) {
            const trigger = menu.locator('summary');
            await trigger.tap();
            const options = await menu.locator('.filter-options').boundingBox();
            assert.ok(options && options.x >= 0 && options.x + options.width <= 320);
            await trigger.tap();
        }
        assert.equal(await page.evaluate(() => globalThis.document.documentElement.scrollWidth), 320);
    } finally {
        await browser.close();
    }
});

test('a abertura do Cinne aparece ao iniciar o catálogo, entrar e sair da TV', { skip: !env.CINE_CATALOG_AUDIT_URL }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({
            baseURL: env.CINE_CATALOG_AUDIT_URL,
            viewport: { width: 390, height: 844 },
            isMobile: true,
            hasTouch: true,
        });
        const image = page.waitForResponse(/\/cinne-intro[^/]*\.webp$/);
        await page.goto('/', { waitUntil: 'domcontentloaded' });
        const intro = page.locator('.catalog-intro');
        await intro.waitFor({ state: 'visible' });
        assert.ok((await image).ok());
        await intro.locator('path').last().evaluate(element =>
            element.getAnimations().find(animation => animation.animationName === 'catalog-intro-ink').finished);
        assert.equal(await intro.evaluate(element => globalThis.getComputedStyle(element).opacity), '1');
        await intro.waitFor({ state: 'hidden' });

        const brand = page.getByRole('link', { name: 'cinne, início' }).first();
        await brand.tap();
        assert.equal(await intro.count(), 0);

        const nav = page.getByRole('navigation', { name: 'Navegação principal' });
        await nav.getByRole('link', { name: 'Explorar' }).tap();
        await page.waitForURL('**/explorar');
        assert.equal(await intro.count(), 0);
        await page.locator('.card-main').first().tap();
        await page.waitForURL('**/title/*');
        assert.equal(await intro.count(), 0);
        const titleUrl = page.url();
        await brand.tap();
        await page.waitForURL('**/');
        assert.equal(await intro.count(), 0);

        const directTitle = await browser.newPage();
        await directTitle.goto(titleUrl);
        await directTitle.getByRole('link', { name: 'cinne, início' }).first().click();
        await directTitle.waitForURL('**/');
        assert.equal(await directTitle.locator('.catalog-intro').count(), 0);
        await directTitle.close();

        await page.getByRole('link', { name: 'Cinne TV' }).tap();
        await page.waitForURL('**/tv');
        await intro.waitFor({ state: 'visible' });
        await page.goBack();
        await intro.waitFor({ state: 'visible' });
        await page.goForward();
        await intro.waitFor({ state: 'visible' });
        await page.reload();
        assert.equal(await intro.count(), 0);
        const exit = page.locator('[data-tv] .player-back').or(brand);
        await exit.tap();
        await page.waitForURL('**/');
        await intro.waitFor({ state: 'visible' });

        await brand.tap();
        assert.equal(await intro.count(), 0);

        const reduced = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL, reducedMotion: 'reduce' });
        for (const path of ['/', '/tv']) {
            await reduced.goto(path);
            assert.equal(await reduced.locator('.catalog-intro').isVisible(), false);
        }
    } finally {
        await browser.close();
    }
});

test('a barra dos destaques acompanha a rotação e pausa durante a interação', { skip: !env.CINE_CATALOG_AUDIT_URL }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL, reducedMotion: 'no-preference' });
        await page.goto('/');
        const hero = page.locator('.hero');
        const active = hero.locator('.hero-choice[aria-current]');
        const progress = active.locator('.hero-progress');
        const outside = page.getByRole('link', { name: 'cinne, início' }).first();
        await outside.hover();
        await progress.waitFor();
        const first = await active.getAttribute('data-highlight-choice');
        assert.equal(await progress.evaluate(element => element.getAnimations()[0].effect.getTiming().duration), 15000);

        await hero.locator('[data-slide]:visible h2').hover();
        const paused = await progress.evaluate(element => {
            const animation = element.getAnimations()[0];
            return { state: animation.playState, time: animation.currentTime };
        });
        assert.equal(paused.state, 'paused');
        await outside.hover();
        await page.waitForFunction(time => globalThis.document.querySelector('.hero-choice[aria-current] .hero-progress')
            .getAnimations()[0]?.currentTime > time + 30, paused.time);

        await hero.getByRole('button', { name: 'Pausar destaques' }).click();
        await progress.waitFor({ state: 'hidden' });
        await hero.getByRole('button', { name: 'Iniciar destaques' }).click();
        await outside.hover();
        await progress.evaluate(element => element.getAnimations()[0].finish());
        await page.waitForFunction(id => globalThis.document.querySelector('.hero-choice[aria-current]')?.dataset.highlightChoice !== id, first);
        await progress.waitFor();
        assert.equal(await progress.evaluate(element => element.getAnimations()[0].playState), 'running');

        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.reload();
        await hero.locator('[data-highlight-controls]').waitFor();
        assert.equal(await hero.getAttribute('data-rotating'), null);
        await progress.waitFor({ state: 'hidden' });
    } finally {
        await browser.close();
    }
});
