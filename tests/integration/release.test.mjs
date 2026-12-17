import assert from 'node:assert/strict';
import { env } from 'node:process';
import { test } from 'node:test';

test('reversão e retorno preservam a retirada na origem TLS', async () => {
    const base = env.CINE_OPERATIONS_URL;
    const probe = await globalThis.fetch(base + '/__cine/verify');
    assert.equal(probe.status, 200);
    assert.equal((await probe.json()).revision, env.CINE_EXPECT_RELEASE);
    assert.equal((await globalThis.fetch(base + '/title/estacao-das-orquideas')).status, 404);
    assert.equal((await globalThis.fetch(base + '/title/relogio-de-papel')).status, env.CINE_ROLLBACK ? 404 : 200);
});
