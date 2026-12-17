import assert from 'node:assert/strict';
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
        await page.getByRole('link', { name: 'Minha lista' }).click();
        await page.getByRole('link', { name: 'Estação das Orquídeas' }).waitFor();
        await page.getByRole('button', { name: 'Limpar dados deste dispositivo' }).click();
        await page.getByText('Sua lista está vazia.').waitFor();
        await page.goto('/#titulo/fixture-estacao');
        await page.waitForURL('**/title/estacao-das-orquideas');
        await page.goto('/');
        await page.getByRole('heading', { name: 'Destaques do catálogo' }).waitFor();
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
