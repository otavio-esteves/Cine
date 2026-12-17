import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { env, execPath } from 'node:process';
import { test } from 'node:test';

test('o inventário preserva as alegações de procedência por tipo de arquivo', () => {
    const worktree = env.CINE_INVENTORY_WORKTREE;
    assert.ok(worktree, 'Informe CINE_INVENTORY_WORKTREE com a revisão histórica.');

    const { output } = JSON.parse(execFileSync(execPath, ['scripts/inventory.mjs', worktree], { encoding: 'utf8' }));
    const { media, titles } = JSON.parse(readFileSync(output, 'utf8'));
    const videoIds = new Set(titles.filter(title => title.reason === 'technical-and-rights-review-required').map(title => title.legacyId));
    const movieArt = media.filter(item => videoIds.has(item.legacyId) && item.path.startsWith('assets/art/'));
    assert.ok(movieArt.some(item => item.purpose === 'highlight-art' && item.legacyId === 'charge'));
    for (const { path, source, licenceClaim, credit, approval } of movieArt) {
        assert.deepEqual({ source, licenceClaim, credit, approval }, {
            source: null, licenceClaim: null, credit: null, approval: 'pending',
        }, path);
    }

    const charge = media.find(item => item.path === 'assets/filmes/charge.mp4');
    const captions = media.find(item => item.path === 'assets/legendas/charge.pt-BR.vtt');
    const highlight = media.find(item => item.path === 'assets/filmes/spring-destaque.mp4');
    const photo = media.find(item => item.path === 'assets/art/silencio-poster.webp');
    assert.equal(charge?.licenceClaim, 'CC BY 4.0');
    assert.equal(captions?.licenceClaim, 'CC BY-SA 4.0 (adaptação)');
    assert.equal(highlight?.licenceClaim, null);
    assert.equal(photo?.licenceClaim, 'Licença Unsplash');
});
