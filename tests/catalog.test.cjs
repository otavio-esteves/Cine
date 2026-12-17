const assert = require('node:assert/strict');
const { readFileSync, statSync } = require('node:fs');
const { resolve } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const root = resolve(__dirname,'../references/prototipo');
const titles = runInNewContext(readFileSync(resolve(root,'assets/catalog.js'),'utf8') + '\ntitles');

test('o catálogo tem IDs únicos e as duas imagens de cada obra estão presentes', () => {
  const seen = new Set();
  for (const item of titles) {
    assert.match(item.id,/^[a-z0-9]+(?:-[a-z0-9]+)*$/);
    assert.ok(!seen.has(item.id),`ID duplicado: ${item.id}`);
    seen.add(item.id);
    for (const suffix of ['', '-poster']) {
      const path = `assets/art/${item.id}${suffix}.webp`;
      assert.ok(statSync(resolve(root,path),{throwIfNoEntry:false})?.size > 0,path);
    }
  }
});

test('toda obra tem crédito e fonte, ou registro explícito de procedência pendente', () => {
  const legacyIds = new Set(['farol','neon','inverno','lado','orbita','mare','poeira']);
  for (const item of titles) {
    if (item.artSourceStatus === 'unverified') {
      assert.ok(legacyIds.has(item.id) && !item.video,item.id);
      continue;
    }
    assert.ok(item.credit?.trim(),`Crédito ausente: ${item.id}`);
    assert.equal(new URL(item.source).protocol,'https:',item.id);
    if (item.video) assert.match(item.license,/^[34]\.0$/,item.id);
  }
});

function seconds(timestamp) {
  const [hours,minutes,time] = timestamp.split(':').map(Number);
  return hours * 3600 + minutes * 60 + time;
}

test('todo curta tem vídeo e legendas em português dentro da duração informada', () => {
  for (const item of titles.filter(entry => entry.video)) {
    assert.ok(statSync(resolve(root,item.video)).size > 0,item.id);
    assert.match(item.captions,/\.pt-BR\.vtt$/,item.id);
    const vtt = readFileSync(resolve(root,item.captions),'utf8').trim();
    assert.match(vtt,/^WEBVTT\n/,item.id);
    const cues = vtt.split(/\n\n+/).slice(1).filter(block => !block.startsWith('NOTE'));
    assert.ok(cues.length > 0,item.id);
    let lastEnd = 0;
    for (const cue of cues) {
      const match = /^(\d{2}:\d{2}:\d{2}\.\d{3}) --> (\d{2}:\d{2}:\d{2}\.\d{3})(?: [^\n]*)?\n\S/m.exec(cue);
      assert.ok(match,`Legenda inválida em ${item.id}: ${cue}`);
      const [start,end] = match.slice(1).map(seconds);
      assert.ok(start >= lastEnd && end > start && end <= item.duration,`Tempo inválido em ${item.id}: ${match[0]}`);
      lastEnd = end;
    }
  }
});
