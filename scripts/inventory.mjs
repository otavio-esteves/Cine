import assert from 'node:assert/strict';
import console from 'node:console';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { argv } from 'node:process';
import { URL, fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';

const baseline = '1d8e9e53948234285c36dba0a474981ac51f54c1';
const worktree = argv[2];
assert.ok(worktree, 'Informe o caminho de um worktree isolado do protótipo.');

const git = (...args) => execFileSync('git', ['-C', worktree, ...args], { encoding: 'utf8' });
const revision = git('rev-parse', 'HEAD').trim();
assert.equal(git('status', '--porcelain', '--untracked-files=no'), '', 'Use uma cópia limpa da revisão a inventariar.');
const tracked = git('ls-tree', '-r', '--name-only', '-z', revision).split('\0').filter(Boolean);
const prototype = tracked.includes('references/prototipo/assets/catalog.js') ? 'references/prototipo/' : '';
const files = tracked.map(path => prototype && path.startsWith(prototype) ? path.slice(prototype.length) : path);
const sourcePath = path => path.startsWith('assets/') ? prototype + path : path;
const read = path => readFileSync(resolve(worktree, sourcePath(path)));
const parse = source => Array.from(runInNewContext(`${source}\ntitles`, {}, { timeout: 1000 }));
const previous = new Map(parse(git('show', `${baseline}:assets/catalog.js`)).map(title => [title.id, title]));
const current = new Map();
const knownMedia = new Map();

const record = (path, title, purpose, source, licenceClaim, credit, evidenceRef) => {
    assert.ok(!knownMedia.has(path), `Caminho associado mais de uma vez: ${path}`);
    knownMedia.set(path, { legacyId: title?.id ?? null, purpose, source, licenceClaim, credit, evidenceRef });
};

const titles = parse(read('assets/catalog.js').toString('utf8')).map(title => {
    assert.match(title.id, /^[a-z0-9]+(?:-[a-z0-9]+)*$/);
    assert.ok(!current.has(title.id), `ID repetido: ${title.id}`);
    assert.ok(['filmes', 'series'].includes(title.type));
    current.set(title.id, title);

    const source = title.source ?? null;
    const credit = title.credit ?? null;
    const evidence = `${sourcePath('assets/catalog.js')}#${title.id}`;
    const artSource = title.video || title.artSourceStatus === 'unverified' ? null : source;
    const artLicence = artSource?.startsWith('https://unsplash.com/photos/') ? 'Licença Unsplash' : null;
    const artCredit = artSource === null ? null : credit;
    const artEvidence = artSource || title.artSourceStatus === 'unverified' ? evidence : null;
    for (const [suffix, purpose] of [['', 'background'], ['-poster', 'poster'], ['-hero', 'highlight-art']]) {
        const path = `assets/art/${title.id}${suffix}.webp`;
        if (suffix !== '-hero' || files.includes(path)) {
            assert.ok(files.includes(path), `Arte ausente: ${path}`);
            record(path, title, purpose, artSource, artLicence, artCredit, artEvidence);
        }
    }
    if (title.video) {
        const videoLicence = title.license ? `CC BY ${title.license}` : null;
        record(title.video, title, 'main-video', source, videoLicence, credit, evidence);
        record(title.captions, title, 'captions', title.captionSource ?? null,
            title.captionSource ? 'CC BY-SA 4.0 (adaptação)' : null, title.captionCredit ?? null, 'README.md');
    }
    if (title.id === 'spring' && files.includes('assets/filmes/spring-destaque.mp4')) {
        record('assets/filmes/spring-destaque.mp4', title, 'highlight-video', null, null, null, `${sourcePath('assets/cine.js')}#destaque`);
    }

    return {
        legacyId: title.id,
        type: title.type === 'series' ? 'series' : 'film',
        slug: title.id,
        destination: 'reference-only',
        reason: title.video ? 'technical-and-rights-review-required'
            : title.artSourceStatus === 'unverified' ? 'no-video-and-art-provenance-unverified' : 'no-video-and-rights-unreviewed',
        reviewOwner: 'Editorial e direitos',
    };
});

for (const path of files.filter(path => path.startsWith('assets/fonts/'))) {
    const inter = path.includes('inter');
    const evidence = inter ? 'assets/fonts/inter-OFL.txt' : 'assets/fonts/barlowcondensed-OFL.txt';
    const credit = read(evidence).toString('utf8').split('\n')[0];
    const source = inter ? 'https://github.com/rsms/inter' : 'https://github.com/jpt/barlow';
    record(path, null, path.endsWith('.txt') ? 'font-licence' : 'font', source, 'SIL OFL 1.1', credit, sourcePath(evidence));
}

const media = files.filter(path => /^(assets\/(?:art|filmes|fonts|legendas)\/|references\/)|^assets\/icon\.png$/.test(path))
    .map(path => {
        const metadata = knownMedia.get(path) ?? {
            legacyId: null,
            purpose: path.startsWith('references/') ? 'design-reference' : 'prototype-icon',
            source: null, licenceClaim: null, credit: null, evidenceRef: null,
        };
        return {
            path: sourcePath(path),
            version: `legacy:${revision}`,
            sha256: createHash('sha256').update(read(path)).digest('hex'),
            ...metadata,
            approval: 'pending',
        };
    });
assert.equal(media.filter(item => knownMedia.has(item.path)).length, knownMedia.size, 'Há referência a arquivo ausente.');

const reconciliation = {
    previous: previous.size,
    current: current.size,
    added: [...current.keys()].filter(id => !previous.has(id)),
    removed: [...previous.keys()].filter(id => !current.has(id)),
    changed: [...current.keys()].filter(id => previous.has(id)
        && JSON.stringify(current.get(id)) !== JSON.stringify(previous.get(id))),
    changedFiles: git('diff', '--name-status', baseline, revision).trim().split('\n').filter(Boolean),
};
const summary = {
    titles: titles.length,
    series: titles.filter(title => title.type === 'series').length,
    withVideo: titles.filter(title => title.reason === 'technical-and-rights-review-required').length,
    withPendingArt: titles.filter(title => title.reason === 'no-video-and-art-provenance-unverified').length,
    media: media.length,
    publicAssets: 0,
};
if (revision === baseline) {
    assert.deepEqual(summary, { titles: 275, series: 116, withVideo: 5, withPendingArt: 7, media: 583, publicAssets: 0 });
}

const root = fileURLToPath(new URL('../', import.meta.url));
const output = resolve(root, '.local', 'inventory', `legacy-${revision}.json`);
mkdirSync(dirname(output), { recursive: true, mode: 0o700 });
writeFileSync(output, JSON.stringify({ revision, reconciliation, summary, titles, media }, null, 2) + '\n', { mode: 0o600 });
console.log(JSON.stringify({ revision, reconciliation, summary, output }));
