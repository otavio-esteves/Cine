import assert from 'node:assert/strict';
import { env } from 'node:process';
import { test } from 'node:test';
import { chromium } from 'playwright';

test('reproduz episódio com legenda a partir do banco e dos originais restaurados', { timeout: 45000 }, async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL: env.CINE_CATALOG_AUDIT_URL });
        const blocked = await page.request.get('/watch/estacao-das-orquideas');
        assert.equal(blocked.status(), 404);
        await page.goto('/watch/relogio-de-papel/episodes/10000000-0000-4000-8000-000000000003');
        const playback = await page.waitForFunction(() => {
            const video = globalThis.document.querySelector('video');
            if (!video.paused && video.currentTime > 0.2) return 'playing';
            const start = globalThis.document.querySelector('[data-start]');
            return !start.hidden && !start.disabled && start.textContent.trim() === 'Reproduzir' && 'manual';
        });
        if (await playback.jsonValue() === 'manual') {
            await page.locator('[data-start]').click();
            await page.waitForFunction(() => {
                const video = globalThis.document.querySelector('video');
                return !video.paused && video.currentTime > 0.2;
            });
        }
        const trackResponse = page.waitForResponse(response => /\/captions\/[^/]+\/pt-BR\.vtt/.test(response.url()));
        await page.getByRole('button', { name: 'Legendas' }).click();
        assert.equal((await trackResponse).status(), 200);
        await page.waitForFunction(() => globalThis.document.querySelector('video').textTracks[0]?.cues?.length > 0);
    } finally {
        await browser.close();
    }
});
