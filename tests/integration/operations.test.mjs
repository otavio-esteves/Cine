import assert from 'node:assert/strict';
import console from 'node:console';
import { performance } from 'node:perf_hooks';
import { env } from 'node:process';
import { test } from 'node:test';

test('ingresso TLS isolado, métricas e tempo de resposta local', { timeout: 30000 }, async () => {
    const { fetch, URL, AbortSignal } = globalThis;
    const base = new URL(env.CINE_OPERATIONS_URL);
    const probe = await fetch(new URL('/up', base));
    assert.equal(probe.status, 200);
    const html = await (await fetch(base)).text();
    const css = html.match(/href="([^"]+\.css)"/)?.[1];
    assert.ok(css?.startsWith(base.origin + '/build/assets/'), css);
    const asset = await fetch(css);
    assert.equal(asset.status, 200);
    assert.match(asset.headers.get('cache-control'), /immutable/);
    await fetch(new URL('/search?q=cine-audit-sensitive-query', base));
    for (const direct of ['http://web:8080/', 'http://app:9000/']) {
        await assert.rejects(fetch(direct, { signal: AbortSignal.timeout(1500) }));
    }

    const records = await Promise.all(Array.from({ length: 5 }, async () => {
        const durations = [];
        for (let index = 0; index < 10; index++) {
            const start = performance.now();
            const response = await fetch(base, { signal: AbortSignal.timeout(3000) });
            await response.arrayBuffer();
            assert.equal(response.status, 200);
            durations.push(performance.now() - start);
        }
        return durations;
    }));
    const times = records.flat().sort((a, b) => a - b);
    const p95 = Math.round(times[Math.ceil(times.length * .95) - 1]);
    console.log(`TLS local: ${times.length} respostas, p95 ${p95} ms, 0 falhas.`);
    assert.ok(p95 <= 500, `p95 local fora da meta inicial: ${p95} ms`);
});
