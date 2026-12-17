const assert = require('node:assert/strict');
const { createReadStream, statSync } = require('node:fs');
const { createServer } = require('node:http');
const { extname, resolve, sep } = require('node:path');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const root = resolve(__dirname,'../references/prototipo');
const types = {
  '.html':'text/html; charset=utf-8',
  '.css':'text/css; charset=utf-8',
  '.js':'text/javascript; charset=utf-8',
  '.vtt':'text/vtt; charset=utf-8',
  '.mp4':'video/mp4',
  '.png':'image/png',
  '.webp':'image/webp',
  '.woff2':'font/woff2'
};

const server = createServer((request,response) => {
  const pathname = new URL(request.url,'http://localhost').pathname;
  const file = resolve(root,pathname === '/' ? 'index.html' : '.' + pathname);
  const type = types[extname(file)];
  const info = file.startsWith(root + sep) && type && statSync(file,{throwIfNoEntry:false});
  if (!info?.isFile()) {
    response.writeHead(404).end();
    return;
  }
  const headers = {'Content-Type':type,'Accept-Ranges':'bytes'};
  const range = /^bytes=(\d+)-(\d*)$/.exec(request.headers.range || '');
  const start = range ? Number(range[1]) : 0;
  const end = range?.[2] ? Math.min(Number(range[2]),info.size - 1) : info.size - 1;
  if (start > end) {
    response.writeHead(416,{'Content-Range':`bytes */${info.size}`}).end();
    return;
  }
  headers['Content-Length'] = end - start + 1;
  if (range) headers['Content-Range'] = `bytes ${start}-${end}/${info.size}`;
  response.writeHead(range ? 206 : 200,headers);
  if (request.method === 'HEAD') response.end();
  else {
    const stream = createReadStream(file,{start,end});
    response.on('close', () => stream.destroy());
    stream.pipe(response);
  }
});

let base;
let browser;

before(async () => {
  await new Promise(resolve => server.listen(0,'127.0.0.1',resolve));
  base = `http://127.0.0.1:${server.address().port}/`;
  browser = await chromium.launch({executablePath:process.env.CINNE_BROWSER});
});

after(async () => {
  await browser?.close();
  await new Promise(resolve => server.close(resolve));
});

async function openPage(t, hash = '', options = {}) {
  const context = await browser.newContext({reducedMotion:'reduce',viewport:{width:1440,height:900},...options});
  const page = await context.newPage();
  const errors = [];
  page.setDefaultTimeout(7000);
  page.on('pageerror',error => errors.push(error.message));
  page.on('response',response => {
    if (response.status() >= 400) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
  });
  t.after(async () => {
    await context.close();
    assert.deepEqual(errors,[]);
  });
  await page.goto(base + hash);
  return page;
}

async function startSpring(page) {
  await page.locator('.title-copy [data-watch]').click();
  await page.waitForFunction(() => {
    const film = document.querySelector('#film');
    return !film.paused && film.currentTime > 0;
  });
}

test('coleções e busca movem o foco para a nova página e o histórico restaura o link',async t => {
  const page = await openPage(t);
  const collection = page.locator('.collection[href="#explorar?colecao=suspense"]');
  await collection.focus();
  await page.keyboard.press('Enter');
  await page.locator('#browse-title:focus').waitFor();
  assert.equal(await page.locator('#browse-title').textContent(),'Crime & suspense');
  await page.goBack();
  await page.locator('.collection[href="#explorar?colecao=suspense"]:focus').waitFor();

  await page.keyboard.press('/');
  await page.locator('#query').fill('o ultimo farol');
  assert.equal(await page.locator('.search-result strong').first().textContent(),'O Último Farol');
  await page.locator('#query').press('Enter');
  await page.locator('#browse-title:focus').waitFor();
  assert.equal(await page.locator('#browse-title').textContent(),'Resultados da busca');
  await page.locator('#browse-results [data-detail="farol"]').press('Enter');
  await page.locator('#title-heading:focus').waitFor();
});

test('um link direto carrega sua própria arte e as estantes da página inicial são adiadas',async t => {
  const page = await openPage(t,'#titulo/farol');
  await page.waitForLoadState('networkidle');
  const heroImages = await page.evaluate(() => performance.getEntriesByType('resource')
    .map(entry => entry.name.split('/').at(-1)).filter(name => name.endsWith('-hero.webp')));
  assert.deepEqual(heroImages,['farol-hero.webp']);

  await page.locator('.site-header .brand').click();
  assert.equal(await page.locator('#hero-heading').textContent(),'Spring');
  assert.equal(await page.locator('.hero-art img').count(),1);
  const track = page.locator('#genero-11 .track');
  assert.equal(await track.locator('.card').count(),0);
  await track.scrollIntoViewIfNeeded();
  await track.locator('.card').first().waitFor();
  assert.ok(await track.locator('.card').count() > 0);
});

test('o carrossel pode ser pausado e retomado e carrega a arte quando selecionada',async t => {
  const page = await openPage(t,'',{reducedMotion:'no-preference'});
  await page.getByRole('button',{name:'Pausar destaques'}).click();
  assert.equal(await page.locator('#hero').getAttribute('data-rotate'),'false');
  await page.getByRole('button',{name:'Retomar destaques'}).click();
  assert.equal(await page.locator('#hero').getAttribute('data-rotate'),'true');
  await page.getByRole('button',{name:'Próximo destaque'}).click();
  await page.locator('.hero-art img[data-id=charge].is-active').waitFor({state:'attached'});
  assert.equal(await page.locator('#hero-heading').textContent(),'Charge');
  assert.equal(await page.locator('#hero').getAttribute('data-rotate'),'false');
});

test('a lista persiste após recarregar e permite remover o título salvo',async t => {
  const page = await openPage(t,'#titulo/farol');
  await page.locator('.title-save').click();
  await page.locator('.site-header [data-nav=lista]').click();
  await page.reload();
  assert.equal(await page.locator('#browse-count').textContent(),'1 título');
  assert.equal(await page.locator('.result-grid .card-wordmark').textContent(),'O Último Farol');
  await page.locator('.result-grid .save').click();
  assert.equal(await page.locator('#browse-count').textContent(),'0 títulos');
});

test('o player oculta as opções inativas, aceita teclado e retoma o progresso',async t => {
  const page = await openPage(t,'#titulo/spring');
  await startSpring(page);
  const stage = page.locator('.player-stage');
  const controls = page.locator('.player-controls');
  await page.locator('.player-settings summary').click();
  assert.equal(await page.locator('.player-settings').getAttribute('open'),'');
  await controls.waitFor({state:'hidden'});
  assert.equal(await page.locator('.player-settings').getAttribute('open'),null);
  assert.equal(await page.locator('.player-heading').isVisible(),false);
  assert.equal(await page.locator('#film').evaluate(film => film.paused),false);

  await page.mouse.move(300,300);
  await controls.waitFor({state:'visible'});
  await page.locator('#player-mute').hover();
  await page.locator('.player-volume-popup').waitFor({state:'visible'});
  await page.waitForFunction(() => document.querySelector('.player-stage').classList.contains('is-idle'));
  assert.equal(await page.locator('.player-volume-popup').getAttribute('inert'),'');
  await stage.press('Tab');
  await page.locator('.player-back:focus').waitFor();
  await page.keyboard.press('c');
  const captions = page.locator('#player-captions');
  assert.equal(await captions.getAttribute('aria-pressed'),'true');
  await page.waitForFunction(() => document.querySelector('#film track').track.cues?.length > 0);
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('k');
  await page.locator('.player-back').click();
  await page.waitForFunction(() => JSON.parse(localStorage.getItem('cine.viewing'))?.spring?.time >= 19);

  await page.reload();
  assert.equal(await page.locator('.title-copy [data-watch]').textContent(),'Continuar assistindo');
  await startSpring(page);
  await page.waitForFunction(() => document.querySelector('#film').currentTime >= 19);
  assert.equal(await captions.getAttribute('aria-pressed'),'true');
});

test('tocar no vídeo mostra e esconde os controles sem interromper a reprodução',async t => {
  const page = await openPage(t,'#titulo/spring',{viewport:{width:390,height:844},isMobile:true,hasTouch:true});
  await startSpring(page);
  const controls = page.locator('.player-controls');
  const film = page.locator('#film');
  const tap = {position:{x:150,y:400}};
  await film.tap(tap);
  await controls.waitFor({state:'hidden'});
  await film.tap(tap);
  await controls.waitFor({state:'visible'});
  assert.equal(await film.evaluate(element => element.paused),false);
});
