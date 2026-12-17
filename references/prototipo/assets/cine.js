'use strict';

const icons = {
  play: '<path d="M7 4.5v15L20 12z" fill="currentColor" stroke="none"/>',
  pause: '<path d="M9 5v14m6-14v14" stroke-width="3"/>',
  captions: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 10H8a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1h2m7-4h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1h2"/>',
  rewind: '<path d="M8 7H4V3m.4 4A8 8 0 1 1 4 17"/><text x="12" y="15.5" font-size="8" font-weight="700" text-anchor="middle" fill="currentColor" stroke="none">10</text>',
  forward: '<path d="M16 7h4V3m-.4 4A8 8 0 1 0 20 17"/><text x="12" y="15.5" font-size="8" font-weight="700" text-anchor="middle" fill="currentColor" stroke="none">10</text>',
  volume: '<path d="M3 9h4l5-4v14l-5-4H3zM16 9a4 4 0 0 1 0 6m2.5-8.5a7.5 7.5 0 0 1 0 11"/>',
  muted: '<path d="M3 9h4l5-4v14l-5-4H3zM16 9l5 6m0-6-5 6"/>',
  fullscreen: '<path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/>',
  shrink: '<path d="M4 9h5V4m6 0v5h5M4 15h5v5m6 0v-5h5"/>',
  settings: '<path d="m10 3-.6 2.5a7 7 0 0 0-1.7 1L5.2 6 3 9.7l1.9 1.8a7 7 0 0 0 0 1L3 14.3 5.2 18l2.5-.5a7 7 0 0 0 1.7 1L10 21h4l.6-2.5a7 7 0 0 0 1.7-1l2.5.5 2.2-3.7-1.9-1.8a7 7 0 0 0 0-1L21 9.7 18.8 6l-2.5.5a7 7 0 0 0-1.7-1L14 3z"/><circle cx="12" cy="12" r="3"/>',
  home: '<path d="m3 10 9-7 9 7v10h-7v-6h-4v6H3z"/>',
  grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
  film: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 3v18m10-18v18M3 9h4m-4 6h4m10-6h4m-4 6h4"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  check: '<path d="m5 12 4 4L19 6"/>',
  info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
  search: '<circle cx="10.7" cy="10.7" r="6.5"/><path d="m16 16 4 4"/>',
  close: '<path d="m6 6 12 12M18 6 6 18"/>',
  left: '<path d="m14 6-6 6 6 6"/>',
  right: '<path d="m10 6 6 6-6 6"/>',
  down: '<path d="m6 9 6 6 6-6"/>',
  arrow: '<path d="M20 12H4m7-7-7 7 7 7"/>',
  order: '<path d="M4 6h16M4 12h11m-11 6h6"/>',
  bolt: '<path d="m13 2-9 12h7l-1 8 10-12h-7z"/>',
  orbit: '<ellipse cx="12" cy="12" rx="10" ry="5" transform="rotate(-38 12 12)"/><circle cx="12" cy="12" r="2"/>',
  mountain: '<path d="m2 19 7-12 3 5 3-7 7 14H2z"/>',
  heart: '<path d="M12 20 4 12a4.5 4.5 0 0 1 6-7l2 2 2-2a4.5 4.5 0 0 1 6 7z"/>',
  bookmark: '<path d="M6 4h12v16l-6-4-6 4z"/>'
};
const icon = name => `<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${icons[name]}</svg>`;
const $ = selector => document.querySelector(selector);
const hero = $('#hero');
const heroArt = $('.hero-art');
const heroCopy = $('.hero-copy');
const heroMotion = $('.hero-motion');
const heroOptions = $('.hero-options');
const heroRotation = $('#hero-rotation');
const heroSelection = $('.hero-selection');
const catalog = $('#catalog');
const search = $('#search');
const titlePage = $('#title-page');
const player = $('#player');
const credits = $('#credits');
const query = $('#query');
const video = $('#film');
const playerError = $('.player-error');
const playerStage = $('.player-stage');
const playerHeading = $('.player-heading');
const playerControls = $('.player-controls');
const playerPlay = $('#player-play');
const playerSeek = $('#player-seek');
const playerTime = $('#player-time');
const playerDuration = $('#player-duration');
const playerAudio = $('.player-audio');
const playerVolumePopup = $('.player-volume-popup');
const playerMute = $('#player-mute');
const playerVolume = $('#player-volume');
const playerCaptions = $('#player-captions');
const playerSettings = $('.player-settings');
const playerSettingsToggle = playerSettings.querySelector('summary');
const playerFullscreen = $('#player-fullscreen');
const skipButtons = playerControls.querySelectorAll('[data-seek]');
const speedButtons = playerSettings.querySelectorAll('[data-rate]');
const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
const mobileLayout = matchMedia('(max-width: 650px)');
const touchPlayer = matchMedia('(hover: none)');
const pageSize = 36;
const shelfBatch = 20;
const searchSuggestionLimit = 12;
const playerIdleDelay = 3000;
const byId = new Map(titles.map(item => [item.id, item]));
const featured = ['spring', 'charge', 'wing-it', 'farol'].map(id => byId.get(id));
const fullFilms = titles.filter(item => item.video);
const sections = { inicio:'Início', filmes:'Filmes', series:'Séries', curtas:'Curtas completos', explorar:'Explorar', lista:'Minha lista' };
const tone = { Suspense:'cool', Policial:'warm', Drama:'warm', Aventura:'bright', Comédia:'bright', Romance:'green', Documentário:'green', Terror:'cool', Mistério:'cool', Fantasia:'green', Animação:'bright', 'Ficção científica':'cool', Ação:'bright' };
const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
const typeLabel = item => item.video ? 'Curta' : item.type === 'filmes' ? 'Filme' : 'Série';
const imageURL = (item, format = '') => `assets/art/${item.id}${format ? '-' + format : ''}.webp`;
const searchIndex = new Map(titles.map(item => [item.id, normalize(`${item.name} ${item.genre} ${typeLabel(item)} ${item.desc} ${item.year} ${item.director || ''}`)]));
const allGenres = [...new Set(titles.map(item => item.genre))].sort((a,b) => a.localeCompare(b,'pt-BR'));
const artNames = new Map(titles.map(item => [item.id, normalize(item.name)]));
const shelfSupply = new Map();
const pageStates = new Map();
const titlePath = item => `#titulo/${item.id}`;

function read(key, fallback) {
  try { return JSON.parse(localStorage.getItem('cine.' + key)) ?? fallback; }
  catch { return fallback; }
}
function write(key, value) {
  try { localStorage.setItem('cine.' + key, JSON.stringify(value)); } catch {}
}

const saved = read('list', []);
const list = new Set(Array.isArray(saved) ? saved : []);
const priorViewing = read('viewing', {});
const progress = priorViewing && typeof priorViewing === 'object' ? priorViewing : {};
let slide = 0;
let rotationEnabled = true;
let heroInView = true;
let touchStart;
let view;
let shownPath;
let browsePath;
let activeTitle;
let browseTerm = '';
let collectionId = '';
let filterGenre = '';
let filterSort = 'selection';
let visibleCount = pageSize;
let toastTimer;
let current;
let lastWrite = 0;
let heroMotionTimer;
let playerAudioTimer;
let playerIdleTimer;
let playerKeyboardActive = false;
let captionsEnabled = read('captions', false) === true;

const inProgress = item => item.video && progress[item.id]?.time >= 2 && !progress[item.id]?.finished;
const watchLabel = item => inProgress(item) ? 'Continuar assistindo' : 'Assistir agora';
const savedLabel = item => `${list.has(item.id) ? 'Remover da minha lista' : 'Adicionar à minha lista'}: ${item.name}`;
const latestWatched = () => fullFilms.filter(item => progress[item.id]).sort((a,b) => progress[b.id].updated - progress[a.id].updated);

function metadata(item) {
  return `<div class="meta"><span>${item.year}</span><i aria-hidden="true"></i><span>${item.genre}</span><i aria-hidden="true"></i><span>${item.length}</span>${item.age ? `<span class="rating" aria-label="Classificação ${item.age}">${item.age}</span>` : ''}</div>`;
}

function saveContents(item, showLabel) {
  const saved = list.has(item.id);
  return icon(saved ? 'check' : 'plus') + (showLabel ? `<span>${saved ? 'Na minha lista' : 'Minha lista'}</span>` : '');
}

function saveButton(item, className = 'btn square') {
  return `<button class="${className} save" type="button" data-save="${item.id}" aria-label="${savedLabel(item)}" aria-pressed="${list.has(item.id)}">${saveContents(item,className.includes('title-save'))}</button>`;
}

function watchButton(item) {
  return `<button class="btn primary" type="button" data-watch="${item.id}">${icon('play')}<span data-watch-label>${watchLabel(item)}</span></button>`;
}

heroMotion.muted = true;
heroMotion.addEventListener('playing', () => heroMotion.classList.toggle('is-active', hero.dataset.feature === 'spring' && hero.dataset.paused !== 'true'));

function showHeroArt(item) {
  let image = heroArt.querySelector(`img[data-id="${item.id}"]`);
  if (!image) {
    image = document.createElement('img');
    image.dataset.id = item.id;
    image.alt = '';
    image.fetchPriority = slide === 0 ? 'high' : 'auto';
    image.addEventListener('load', () => {
      if (hero.dataset.feature === item.id) showHeroArt(item);
    }, {once:true});
    image.src = imageURL(item,'hero');
    heroArt.prepend(image);
  }
  if (image.naturalWidth) {
    for (const art of heroArt.querySelectorAll('img')) art.classList.toggle('is-active', art === image);
  }
}

function renderHero() {
  const item = featured[slide];
  if (!heroOptions.children.length) {
    heroOptions.innerHTML = featured.map((entry,index) => `<button class="hero-choice" type="button" data-slide="${index}" aria-label="Mostrar ${entry.name}"></button>`).join('');
  }
  hero.dataset.feature = item.id;
  showHeroArt(item);
  for (const button of heroOptions.children) {
    if (Number(button.dataset.slide) === slide) button.setAttribute('aria-current', 'true');
    else button.removeAttribute('aria-current');
  }
  const heroTitle = item.hero ? `<span>${item.hero[0]}</span> <strong>${item.hero[1]}</strong>` : item.name;
  heroCopy.innerHTML = `<p class="eyebrow">${icon('film')}${item.video ? 'Curta completo · Blender Studio' : '<span>Seleção <span class="brand-name">cinne</span></span>'}</p>
    <h1 id="hero-heading" tabindex="-1">${heroTitle}</h1>
    ${metadata(item)}<p class="summary">${item.desc}</p>
    <div class="actions">${item.video ? watchButton(item) : ''}<a class="btn${item.video ? '' : ' primary'}" href="${titlePath(item)}" data-detail="${item.id}">${icon('info')}Detalhes</a>${saveButton(item)}</div>`;
  updateRotation();
}

function updateHeroMotion() {
  const shouldPlay = hero.dataset.feature === 'spring' && hero.dataset.rotate === 'true' && hero.dataset.paused !== 'true' &&
    !mobileLayout.matches && !navigator.connection?.saveData;
  if (shouldPlay) {
    if (heroMotion.paused && !heroMotionTimer) {
      heroMotionTimer = setTimeout(() => {
        heroMotionTimer = undefined;
        if (!heroMotion.getAttribute('src')) heroMotion.src = 'assets/filmes/spring-destaque.mp4';
        heroMotion.play().catch(() => {});
      }, 2100);
    }
  } else {
    clearTimeout(heroMotionTimer);
    heroMotionTimer = undefined;
    heroMotion.pause();
    heroMotion.classList.remove('is-active');
  }
}

function selectSlide(index, focus = false) {
  const next = (index + featured.length) % featured.length;
  if (next !== slide) {
    slide = next;
    renderHero();
  }
  if (focus) heroOptions.children[slide].focus({preventScroll:true});
}

function chooseSlide(index, focus = false) {
  if (rotationEnabled) {
    rotationEnabled = false;
    updateRotation();
  }
  selectSlide(index, focus);
}

function updateRotation() {
  hero.dataset.rotate = String(rotationEnabled && !reducedMotion.matches);
  hero.dataset.paused = String(document.hidden || hero.hidden || !heroInView || Boolean($('dialog[open]')));
  heroRotation.hidden = reducedMotion.matches;
  const label = rotationEnabled ? 'Pausar destaques' : 'Retomar destaques';
  if (heroRotation.getAttribute('aria-label') !== label) {
    heroRotation.setAttribute('aria-label',label);
    heroRotation.innerHTML = icon(rotationEnabled ? 'pause' : 'play');
  }
  updateHeroMotion();
}

function card(item, options = {}, index = 0) {
  const { poster = false, resume = false, actions = true, showType = false, eager = false, shelfCard = false } = options;
  const caption = !shelfCard || resume;
  const percent = resume ? Math.min(100,Math.round(progress[item.id].time / progress[item.id].duration * 100)) : 0;
  return `<article class="card${poster ? ' poster' : ''}${actions ? ' card-with-actions' : ''}" data-tone="${tone[item.genre]}" style="--order:${Math.min(index,8)}">
    ${resume ? `<button class="card-main" type="button" data-watch="${item.id}">` : `<a class="card-main" href="${titlePath(item)}" data-detail="${item.id}">`}
      <span class="card-media">
        <img src="${imageURL(item,poster ? 'poster' : '')}" width="${poster ? 380 : 760}" height="${poster ? 540 : 428}" alt="" loading="${eager && index < 6 ? 'eager' : 'lazy'}" decoding="async">
        ${item.video ? `<span class="card-badge video-badge">${icon('play')}${item.length}</span>` : ''}
        <strong class="card-wordmark">${item.name}</strong>
        ${resume ? `<progress class="progress" value="${percent}" max="100" aria-label="Progresso da reprodução"></progress>` : ''}
      </span>
      ${caption ? `<span class="card-caption">
        ${resume ? '<span class="sr-only">Continuar assistindo</span>' : ''}
        <span class="card-meta"><span>${resume ? `${percent}% assistido` : `${showType ? `${typeLabel(item)} · ` : ''}${item.genre}`}</span><span>${item.year}</span></span>
      </span>` : ''}
    ${resume ? '</button>' : '</a>'}
    ${actions ? `<div class="card-controls">${item.video && !resume ? `<button class="icon quick-play" type="button" data-watch="${item.id}" aria-label="${watchLabel(item)}: ${item.name}">${icon('play')}</button>` : ''}${saveButton(item,'icon')}</div>` : ''}
  </article>`;
}

function shelf(id, label, items, options = {}) {
  if (!items.length) return '';
  const cardOptions = { ...options, shelfCard:true };
  shelfSupply.set(id, {items,options:cardOptions});
  const cards = options.defer ? '' : items.slice(0,shelfBatch).map((item,index) => card(item, cardOptions, index)).join('');
  return `<section class="shelf" id="${id}" aria-labelledby="${id}-title">
    <div class="shelf-head"><h2 id="${id}-title">${label}</h2>
      ${options.href ? `<a class="shelf-link" href="${options.href}">Ver tudo <span class="sr-only">em ${label}</span>${icon('right')}</a>` : ''}<div class="shelf-controls"${options.defer ? ' hidden' : ''}>
        <button class="icon" type="button" data-scroll="-1" aria-label="Voltar na seção ${label}" disabled>${icon('left')}</button>
        <button class="icon next" type="button" data-scroll="1" aria-label="Avançar na seção ${label}">${icon('right')}</button>
      </div>
    </div>
    <div class="track${options.poster ? ' posters' : ''}${options.defer ? ' track-pending' : ''}">${cards}</div>
  </section>`;
}

function fixedSelection(ids) {
  return ids.split(' ').map(id => byId.get(id));
}

const collections = [
  {id:'suspense', name:'Crime & suspense', icon:'search', cover:'a-cidade-em-silencio', genres:['Policial','Suspense','Mistério','Terror']},
  {id:'fantasia', name:'Outros mundos', icon:'orbit', cover:'o-cervo-da-aurora', genres:['Ficção científica','Fantasia']},
  {id:'natureza', name:'Natureza & viagem', icon:'mountain', cover:'mapa-do-degelo', genres:['Documentário','Aventura']},
  {id:'encontros', name:'Histórias humanas', icon:'heart', cover:'lagoa-de-setembro', genres:['Drama','Romance','Comédia']},
  {id:'movimento', name:'Ação & aventura', icon:'bolt', cover:'mergulho', genres:['Ação','Aventura']},
  {id:'curtas', name:'Cinema aberto', icon:'film', cover:'spring', genres:[]}
];
const filteredCollection = entry => entry.id === 'curtas' ? fullFilms : titles.filter(item => entry.genres.includes(item.genre) && !item.video);
const collectionLink = entry => entry.id === 'curtas' ? '#curtas' : `#explorar?colecao=${entry.id}`;
const newPicks = fixedSelection('a-cidade-em-silencio mares-de-tita a-rua-das-costureiras as-abelhas-do-telhado o-cervo-da-aurora lagoa-de-setembro municipio-47 a-travessia-da-fenda marfim');
const studioPicks = fixedSelection('farol orbita inverno silencio estacao mergulho cinzas latitude neon');
const editorialTitles = titles.filter(item => !item.video);
const leadWith = (first, items) => [...new Set([...first,...items])];
const browseYear = Math.max(...editorialTitles.map(item => item.year));
const genreShelves = [
  ['Policial','Investigações e crimes'], ['Ficção científica','Ficção científica'], ['Drama','Dramas'],
  ['Ação','Filmes e séries de ação'], ['Romance','Romances'], ['Documentário','Documentários'],
  ['Terror','Terror'], ['Comédia','Comédias'], ['Aventura','Aventuras'], ['Fantasia','Fantasia'],
  ['Suspense','Suspenses'], ['Mistério','Mistérios']
];

function mixedCollection(entry) {
  const items = filteredCollection(entry);
  const groups = [];
  for (const genre of entry.genres) groups.push(items.filter(item => item.genre === genre).reverse());
  const ordered = [];
  const longest = Math.max(...groups.map(group => group.length));
  for (let index = 0; index < longest; index++) {
    for (const group of groups) if (group[index]) ordered.push(group[index]);
  }
  return ordered;
}

function collectionGrid() {
  return `<section class="collection-strip" aria-labelledby="collection-title"><div class="shelf-head"><h2 id="collection-title">Coleções</h2><a class="shelf-link" href="#explorar">Explorar catálogo ${icon('right')}</a></div><div class="collection-grid">
    ${collections.map(entry => `<a class="collection" href="${collectionLink(entry)}"><img src="${imageURL(byId.get(entry.cover))}" alt="" loading="lazy" decoding="async"><span class="collection-icon">${icon(entry.icon)}</span><strong>${entry.name}</strong>${icon('right')}</a>`).join('')}
  </div></section>`;
}

function updateArrows(track) {
  if (!track.clientWidth || !track.firstElementChild) return;
  const controls = track.closest('.shelf').querySelector('.shelf-controls');
  const limit = track.scrollWidth - track.clientWidth;
  controls.hidden = limit < 4;
  controls.firstElementChild.disabled = track.scrollLeft < 3;
  controls.lastElementChild.disabled = limit - track.scrollLeft < 4;
}

function extendTrack(track, distance = track.clientWidth) {
  const source = shelfSupply.get(track.closest('.shelf').id);
  const count = track.children.length;
  const remaining = track.scrollWidth - track.clientWidth - track.scrollLeft;
  if (!source || count >= source.items.length || remaining > distance) return;
  track.insertAdjacentHTML('beforeend',source.items.slice(count,count+shelfBatch).map((item,index) => card(item,source.options,count+index)).join(''));
}

function hydrateTrack(track) {
  if (!track.classList.contains('track-pending')) return;
  deferredTracks.unobserve(track);
  track.classList.remove('track-pending');
  extendTrack(track,Infinity);
  updateArrows(track);
}

const deferredTracks = new IntersectionObserver(entries => {
  for (const entry of entries) {
    if (entry.isIntersecting && entry.target.isConnected) hydrateTrack(entry.target);
  }
}, {rootMargin:'400px 0px'});
const trackResize = new ResizeObserver(entries => entries.forEach(entry => updateArrows(entry.target)));
const shelfReveal = new IntersectionObserver(entries => {
  for (const entry of entries) {
    if (!entry.isIntersecting) continue;
    entry.target.classList.add('is-revealed');
    shelfReveal.unobserve(entry.target);
  }
}, {threshold:.14});
function bindTracks(root) {
  for (const track of root.querySelectorAll('.track')) {
    const section = track.closest('.shelf');
    if (track.classList.contains('track-pending')) {
      deferredTracks.observe(track);
      section.querySelector('.shelf-link')?.addEventListener('focus',() => hydrateTrack(track),{once:true});
    }
    trackResize.observe(track);
    shelfReveal.observe(section);
    track.addEventListener('scroll', () => {
      if (track.classList.contains('track-pending')) return;
      extendTrack(track);
      updateArrows(track);
    }, {passive:true});
    updateArrows(track);
  }
}

function unbindTracks(root) {
  for (const track of root.querySelectorAll('.track')) {
    deferredTracks.unobserve(track);
    shelfReveal.unobserve(track.closest('.shelf'));
    trackResize.unobserve(track);
  }
}

function resumeShelf() {
  return shelf('resume', 'Continue assistindo', latestWatched().filter(inProgress), {resume:true});
}

function recommendationShelf() {
  const item = latestWatched()[0] || byId.get([...list].at(-1));
  if (!item) return '';
  const related = titles.filter(other => other.genre === item.genre && other.id !== item.id);
  return shelf('recommendations', `Se você gostou de ${item.name}`, related, {poster:true});
}

function renderHome() {
  const newTitles = leadWith(newPicks,editorialTitles.filter(item => item.year === browseYear));
  const studio = leadWith(studioPicks,editorialTitles.filter(item => item.tag === 'Original cinne' || (item.year < browseYear && item.year >= 2025)));
  const themed = collections.filter(entry => entry.id !== 'curtas').map((entry,index) =>
    shelf(entry.id,entry.name,mixedCollection(entry),{poster:index % 2 === 1,href:collectionLink(entry),defer:true}));
  const genres = genreShelves.map(([genre,label],index) => shelf(`genero-${index}`,label,
    editorialTitles.filter(item => item.genre === genre),{poster:index % 3 !== 0,href:`#explorar?${new URLSearchParams({genero:genre})}`,defer:true}));
  catalog.innerHTML = `<div class="front-shelves">
      <div id="resume-slot">${resumeShelf()}</div>
      ${shelf('new', 'Destaques do catálogo', newTitles, {href:'#explorar',eager:true})}
      ${shelf('open-films', 'Curtas para assistir', fullFilms, {href:'#curtas',eager:true})}
    </div>
    ${collectionGrid()}
    <div id="recommendations-slot">${recommendationShelf()}</div>
    ${themed.slice(0,2).join('')}
    ${shelf('studio', 'Seleção cinne', studio, {poster:true,href:'#explorar',defer:true})}
    ${themed.slice(2).join('')}${genres.join('')}
    <div class="catalog-end"><a class="btn" href="#explorar">Ver Mais ${icon('right')}</a></div>`;
  bindTracks(catalog);
}

function refreshRail(slot, content) {
  if (!slot) return;
  const previous = slot.querySelector('.track');
  const position = previous?.scrollLeft ?? 0;
  const focusId = slot.contains(document.activeElement) ? document.activeElement.dataset.watch : null;
  if (previous) {
    shelfReveal.unobserve(previous.closest('.shelf'));
    trackResize.unobserve(previous);
  }
  slot.innerHTML = content;
  const next = slot.querySelector('.track');
  if (next) {
    next.scrollLeft = position;
    bindTracks(slot);
  }
  if (focusId) (slot.querySelector(`[data-watch="${focusId}"]`) ?? heroCopy.querySelector('[data-watch]'))?.focus({preventScroll:true});
}

function resultsFor(term) {
  const cleaned = normalize(term);
  if (!cleaned) return titles;
  const tokens = cleaned.split(/\s+/);
  const score = item => {
    const name = artNames.get(item.id);
    if (name === cleaned) return 2;
    return Number(name.startsWith(cleaned));
  };
  return titles.filter(item => tokens.every(word => searchIndex.get(item.id).includes(word))).sort((a,b) => score(b) - score(a));
}

function searchSuggestions(term, matches) {
  const excluded = new Set(matches);
  const anchors = matches.slice(0,4);
  const anchorGenres = new Set(anchors.map(item => item.genre));
  const relatedGenres = new Set(collections.filter(entry => entry.genres.some(genre => anchorGenres.has(genre))).flatMap(entry => entry.genres));
  const hasShort = anchors.some(item => item.video);
  const tokens = normalize(term).split(/\s+/).filter(token => token.length >= 3);
  const candidates = titles.filter(item => !excluded.has(item));
  const ranked = candidates.map(item => {
    const name = artNames.get(item.id);
    const index = searchIndex.get(item.id);
    const words = tokens.reduce((score,token) => score + (name.includes(token) ? 5 : Number(index.includes(token))),0);
    const genres = anchors.filter(match => match.genre === item.genre);
    const score = words + genres.length * 12 + Number(genres.some(match => typeLabel(match) === typeLabel(item))) +
      (relatedGenres.has(item.genre) ? 3 : 0) + (hasShort && item.video ? 4 : 0);
    return {item,score};
  }).filter(entry => entry.score > 0).sort((a,b) => b.score - a.score);
  const related = ranked.length > 0;
  const items = related ? ranked.map(entry => entry.item) : leadWith(newPicks.filter(item => !excluded.has(item)),candidates);
  if (!items.length) return '';
  const label = related ? 'Pode estar relacionado' : 'Sugestões do catálogo';
  return `<section class="search-related" aria-label="${label}">
    <h2>${label}</h2>
    <div class="search-suggestion-grid">${items.slice(0,searchSuggestionLimit).map((item,index) => card(item,{actions:false,showType:true,eager:true},index)).join('')}</div>
  </section>`;
}

function itemsForView() {
  if (view === 'lista') return [...list].reverse().map(id => byId.get(id)).filter(Boolean);
  if (view === 'curtas') return fullFilms;
  const items = resultsFor(browseTerm);
  if (collectionId) {
    const collection = collections.find(entry => entry.id === collectionId);
    return items.filter(item => !item.video && collection.genres.includes(item.genre));
  }
  return view === 'explorar' ? items : items.filter(item => item.type === view);
}

const sortOptions = [
  {id:'selection', label:'Seleção cinne'}, {id:'recent', label:'Mais recentes'}, {id:'name', label:'De A a Z'}
];
const gridObserver = new IntersectionObserver(([entry]) => {
  if (entry.isIntersecting && entry.target.isConnected && !catalog.hidden) loadMoreResults();
}, {rootMargin:'0px 0px 540px'});

function loadMoreResults(focusAdded = false) {
  visibleCount += pageSize;
  renderResults(true,focusAdded);
}

function renderResults(more = false, focusAdded = false) {
  gridObserver.disconnect();
  const matches = itemsForView();
  const items = matches.filter(item => !filterGenre || item.genre === filterGenre);
  if (filterSort === 'recent') items.sort((a,b) => b.year - a.year);
  if (filterSort === 'name') items.sort((a,b) => a.name.localeCompare(b.name,'pt-BR'));
  const results = $('#browse-results');
  const count = `${items.length} ${items.length === 1 ? 'título' : 'títulos'}`;
  $('#browse-count').textContent = browseTerm ? `${count} para “${browseTerm}”` : count;
  if (browseTerm && !more) $('#browse-related').innerHTML = searchSuggestions(browseTerm,matches);
  if (!items.length) {
    const empty = view === 'lista' ? 'Salve filmes e séries para encontrar tudo aqui.' : 'Nenhum título encontrado.';
    results.innerHTML = `<div class="empty">${icon(view === 'lista' ? 'bookmark' : 'search')}<p>${empty}</p><a href="#explorar" class="btn">Explorar títulos</a></div>`;
    return;
  }
  const landscape = ['filmes','series','curtas'].includes(view);
  const options = {poster:!landscape,showType:!landscape,eager:landscape};
  const start = more ? results.querySelector('.result-grid').children.length : 0;
  const cards = items.slice(start,visibleCount).map((item,index) => card(item,options,start+index)).join('');
  if (!more) results.innerHTML = `<div class="result-grid${landscape ? ' result-landscape' : ''}">${cards}</div><div class="browse-more"></div>`;
  else results.querySelector('.result-grid').insertAdjacentHTML('beforeend',cards);
  const footer = results.querySelector('.browse-more');
  footer.innerHTML = visibleCount < items.length ? '<button class="btn" type="button" data-load-more>Carregar mais títulos</button>' : '';
  if (footer.firstElementChild) gridObserver.observe(footer);
  if (focusAdded) results.querySelectorAll('.card-main')[start]?.focus();
}

function filterMenu(group, label, options, current) {
  const selected = options.find(option => option.id === current) || options[0];
  return `<details class="filter-menu" data-filter-menu="${group}">
    <summary><span class="filter-trigger-icon">${icon(group === 'sort' ? 'order' : 'grid')}</span><span>${label}<strong data-filter-current>${selected.label}</strong></span>${icon('down')}</summary>
    <div class="filter-options">
      <div class="filter-options-list" role="group" aria-label="${label}">${options.map(option => `<button type="button" data-filter="${option.id}" aria-pressed="${option.id === selected.id}"><span>${option.label}</span>${icon('check')}</button>`).join('')}</div>
    </div>
  </details>`;
}

function renderBrowse() {
  const collection = collections.find(entry => entry.id === collectionId);
  const heading = browseTerm ? 'Resultados da busca' : collection?.name || sections[view];
  const items = itemsForView();
  const genres = view === 'lista' || view === 'curtas' ? [] : allGenres.filter(genre => items.some(item => item.genre === genre));
  if (!genres.includes(filterGenre)) filterGenre = '';
  const filters = !genres.length ? '' : `<div class="filter-controls" aria-label="Filtros do catálogo">
    ${filterMenu('genre','Gênero',[{id:'',label:'Todos os gêneros'},...genres.map(genre => ({id:genre,label:genre}))],filterGenre)}
    ${filterMenu('sort','Ordenar',sortOptions,filterSort)}
  </div>`;
  const banner = collection ? `<img src="${imageURL(byId.get(collection.cover))}" alt="" class="browse-art">` : '';
  const note = view === 'curtas' ? '<p>Filmes do Blender Studio disponíveis para assistir no cinne.</p>' : '';
  catalog.innerHTML = `<section class="browse${banner ? ' collection-browse' : ''}" aria-labelledby="browse-title">${banner}<div><h1 id="browse-title" tabindex="-1">${heading}</h1><p class="browse-count" id="browse-count" role="status"></p>${note}</div>${filters}</section><div id="browse-results"></div>${browseTerm ? '<div id="browse-related"></div>' : ''}`;
  renderResults();
}

function rememberPage(trigger) {
  if (!shownPath) return;
  const root = activeTitle ? titlePage : catalog;
  const focus = search.open ? searchOpener : trigger || document.activeElement;
  const focusInPage = root.contains(focus) ? focus : null;
  const rails = new Map([...root.querySelectorAll('.track')].map(track => [track.closest('.shelf').id,track.scrollLeft]));
  pageStates.set(shownPath,{
    top:window.scrollY,rails,filterGenre,filterSort,visibleCount,
    focus,
    focusShelf:focusInPage?.closest('.shelf')?.id,
    focusTitle:focusInPage?.dataset.detail,
    focusHref:focusInPage?.getAttribute('href'),
    searchTerm:search.open ? query.value : null,
    searchResult:search.open ? trigger?.dataset.detail : null
  });
}

function routeHeading() {
  return $(activeTitle ? '#title-heading' : view === 'inicio' ? '#hero-heading' : '#browse-title');
}

function restorePage(root,state) {
  for (const track of root.querySelectorAll('.track')) {
    const id = track.closest('.shelf').id;
    const offset = state.rails.get(id) || 0;
    if (offset || id === state.focusShelf) hydrateTrack(track);
    while (offset > track.scrollWidth-track.clientWidth) {
      const previous = track.children.length;
      extendTrack(track,Infinity);
      if (track.children.length === previous) break;
    }
    track.scrollLeft = offset;
    updateArrows(track);
  }
  window.scrollTo({top:state.top,behavior:'instant'});
  const scope = state.focusShelf ? root.querySelector(`#${CSS.escape(state.focusShelf)}`) || root : root;
  let focus = state.focus;
  if (!focus?.isConnected || !focus.getClientRects().length || focus === document.body) {
    if (state.focusTitle) focus = scope.querySelector(`[data-detail="${CSS.escape(state.focusTitle)}"]`);
    else if (state.focusHref) focus = scope.querySelector(`a[href="${CSS.escape(state.focusHref)}"]`);
    else focus = null;
    focus ||= routeHeading();
  }
  focus?.focus({preventScroll:true});
  if (state.searchTerm !== null) {
    openSearch(focus || $('#search-toggle'),state.searchTerm);
    if (state.searchResult) search.querySelector(`[data-detail="${state.searchResult}"]`)?.focus();
  }
}

function navigate(path, trigger) {
  if (path === shownPath) {
    window.scrollTo({top:0,behavior:reducedMotion.matches ? 'instant' : 'smooth'});
    routeHeading()?.focus({preventScroll:true});
    return;
  }
  history.pushState({cineFrom:shownPath},'',`#${path}`);
  route({trigger});
}

function route({restore = false,trigger} = {}) {
  const path = location.hash.slice(1) || 'inicio';
  if ((path === 'conteudo' && view) || path === shownPath) return;
  const firstVisit = !shownPath;
  rememberPage(trigger);
  shownPath = path;
  const state = restore ? pageStates.get(path) : null;
  if (search.open) search.close();
  if (player.open) player.close();
  const item = path.startsWith('titulo/') ? byId.get(path.slice(7)) : undefined;
  if (item) {
    gridObserver.disconnect();
    activeTitle = item;
    document.title = `${item.name} · cinne`;
    hero.hidden = true;
    catalog.hidden = true;
    titlePage.hidden = false;
    renderTitle(item);
    if (state) restorePage(titlePage,state);
    else {
      window.scrollTo({top:0,behavior:'instant'});
      if (!firstVisit) routeHeading().focus({preventScroll:true});
    }
    updateHeader();
    updateRotation();
    return;
  }
  if (activeTitle) {
    unbindTracks(titlePage);
    titlePage.replaceChildren();
    titlePage.hidden = true;
    activeTitle = null;
  }
  const sameBrowse = browsePath === path && Boolean(state);
  const [requested,queryString] = path.split('?');
  view = Object.hasOwn(sections,requested) ? requested : 'inicio';
  document.title = view === 'inicio' ? 'cinne · Filmes, séries e curtas' : `${sections[view]} · cinne`;
  const params = new URLSearchParams(view === 'explorar' ? queryString : undefined);
  const collection = collections.find(entry => entry.id === params.get('colecao'));
  const genre = params.get('genero');
  browsePath = path;
  browseTerm = (params.get('q') || '').trim();
  collectionId = collection?.id || '';
  filterGenre = state?.filterGenre ?? (allGenres.includes(genre) ? genre : '');
  filterSort = state?.filterSort ?? (params.get('ordem') === 'recent' ? 'recent' : 'selection');
  visibleCount = state?.visibleCount ?? pageSize;
  hero.hidden = view !== 'inicio';
  if (!hero.hidden && !heroCopy.firstElementChild) renderHero();
  catalog.hidden = false;
  catalog.classList.toggle('home',view === 'inicio');
  for (const link of document.querySelectorAll('[data-nav]')) {
    if (link.dataset.nav === view) link.setAttribute('aria-current','page');
    else link.removeAttribute('aria-current');
  }
  gridObserver.disconnect();
  if (!sameBrowse) {
    unbindTracks(catalog);
    if (view === 'inicio') renderHome();
    else renderBrowse();
  } else if ($('#browse-results .browse-more button')) {
    gridObserver.observe($('#browse-results .browse-more'));
  }
  if (state) restorePage(catalog,state);
  else if (!firstVisit) {
    window.scrollTo({top:0,behavior:'instant'});
    routeHeading().focus({preventScroll:true});
  }
  updateHeader();
  updateRotation();
}

function renderSearch() {
  const term = query.value.trim();
  const results = term ? resultsFor(term) : featured;
  const label = term ? `${results.length} ${results.length === 1 ? 'resultado' : 'resultados'}` : 'Destaques do catálogo';
  const links = results.slice(0,6).map(item => `<a class="search-result" href="${titlePath(item)}" data-detail="${item.id}">
    <img src="${imageURL(item)}" width="81" height="46" alt="" decoding="async"><span><strong>${item.name}</strong><small>${typeLabel(item)} · ${item.genre} · ${item.year}</small></span>${icon('right')}
  </a>`).join('');
  const more = results.length > 6 ? `<button class="btn search-all" type="button" id="search-all">Ver todos os resultados</button>` : '';
  $('#search-results').innerHTML = `<p class="search-info" role="status">${label}</p>${links || '<p class="search-empty">Nenhum título corresponde à busca.</p>'}${more}${searchSuggestions(term,results)}`;
  search.scrollTop = 0;
}

let searchOpener;

function openSearch(opener = document.activeElement, term = view === 'explorar' ? browseTerm : '') {
  searchOpener = opener;
  query.value = term;
  renderSearch();
  search.showModal();
  query.select();
  updateRotation();
}

function openResults() {
  const term = query.value.trim();
  search.close();
  navigate(term ? `explorar?${new URLSearchParams({q:term})}` : 'explorar',searchOpener);
}

function renderTitle(item) {
  unbindTracks(titlePage);
  titlePage.dataset.item = item.id;
  const matches = titles.filter(other => other.genre === item.genre && other.id !== item.id);
  const related = item.video ? leadWith(fullFilms.filter(other => other !== item),matches) : matches;
  const more = editorialTitles.filter(other => other.type === item.type && other.genre !== item.genre);
  const moreLabel = item.type === 'series' ? 'Mais séries do catálogo' : 'Mais filmes do catálogo';
  const facts = [
    ['Formato',typeLabel(item)],['Ano',item.year],['Gênero',item.genre],
    [item.type === 'series' ? 'Temporadas ou episódios' : 'Duração',item.length],
    ...(item.director ? [['Direção',item.director]] : [])
  ];
  const credit = item.video ? `<p class="title-credit">${item.credit} · <a href="${item.source}" target="_blank" rel="noopener">Fonte do filme</a> · <a href="https://creativecommons.org/licenses/by/${item.license}/" target="_blank" rel="noopener">CC BY ${item.license}</a></p>` : '';
  titlePage.innerHTML = `<section class="title-stage" aria-labelledby="title-heading">
    <div class="title-art" aria-hidden="true"><img src="${imageURL(item,featured.includes(item) ? 'hero' : '')}" alt="" fetchpriority="high"></div>
    <div class="title-inner">
      <a class="btn title-back" href="#explorar" data-title-back>${icon('arrow')}Voltar</a>
      <div class="title-copy">
        <p class="eyebrow">${item.video ? '<span><span class="brand-name">cinne</span> aberto · Blender Studio</span>' : 'Ficha de obra fictícia'}</p>
        <h1 id="title-heading" tabindex="-1">${item.name}</h1>
        ${metadata(item)}
        <p class="summary">${item.desc}</p>
        <div class="actions">${item.video ? watchButton(item) : ''}${saveButton(item,'btn title-save')}</div>
      </div>
    </div>
  </section>
  <div class="title-body">
    <div class="front-shelves">
      ${shelf('title-related','Você também pode gostar',related,{href:`#explorar?${new URLSearchParams({genero:item.genre})}`,eager:true})}
      ${shelf('title-more',moreLabel,more,{href:`#${item.type}`,eager:true})}
    </div>
    <section class="title-facts" aria-labelledby="title-facts-heading"><h2 id="title-facts-heading">Detalhes</h2><dl>${facts.map(([label,value]) => `<div><dt>${label}</dt><dd>${value}</dd></div>`).join('')}</dl>${credit}</section>
  </div>`;
  bindTracks(titlePage);
}

function toggleSaved(item, button) {
  const removed = list.delete(item.id);
  if (!removed) list.add(item.id);
  write('list', [...list]);
  for (const control of document.querySelectorAll(`[data-save="${item.id}"]`)) {
    control.setAttribute('aria-pressed', String(!removed));
    control.setAttribute('aria-label', savedLabel(item));
    control.innerHTML = saveContents(item,control.classList.contains('title-save'));
  }
  if (view === 'lista') {
    const focusInGrid = catalog.contains(button);
    renderResults();
    if (focusInGrid) $('#browse-results :is(button,a)')?.focus({preventScroll:true});
  }
  if (view === 'inicio') refreshRail($('#recommendations-slot'),recommendationShelf());
  const toast = $('#toast');
  toast.textContent = removed ? 'Removido da sua lista' : 'Salvo na sua lista';
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { toast.textContent = ''; }, 2300);
}

function saveProgress() {
  if (!current || !Number.isFinite(video.duration) || video.currentTime < 2) return;
  const finished = video.ended || video.currentTime >= video.duration - 2;
  progress[current.id] = {time:video.currentTime, duration:video.duration, finished, updated:Date.now()};
  write('viewing',progress);
  lastWrite = performance.now();
}

function playerClock(value) {
  const seconds = Math.floor(value);
  const minutes = Math.floor(seconds / 60);
  const secondPart = String(seconds % 60).padStart(2,'0');
  if (minutes < 60) return `${minutes}:${secondPart}`;
  return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2,'0')}:${secondPart}`;
}

function syncPlayerTimeline() {
  const duration = Number.isFinite(video.duration) ? video.duration : 0;
  const time = Math.min(video.currentTime,duration);
  const disabled = !duration || Boolean(video.error);
  playerSeek.disabled = disabled;
  for (const button of skipButtons) button.disabled = disabled;
  playerSeek.max = duration;
  playerSeek.value = time;
  playerSeek.style.setProperty('--fill',`${duration ? time / duration * 100 : 0}%`);
  const elapsed = playerClock(time);
  const total = playerClock(duration);
  playerSeek.setAttribute('aria-valuetext',`${elapsed} de ${total}`);
  playerTime.textContent = elapsed;
  playerDuration.textContent = total;
}

function seekFilm(time) {
  if (playerSeek.disabled) return;
  video.currentTime = Math.max(0,Math.min(time,video.duration));
  syncPlayerTimeline();
}

function syncPlayerPlayback() {
  const playing = !video.paused && !video.ended;
  playerPlay.innerHTML = icon(playing ? 'pause' : 'play');
  playerPlay.setAttribute('aria-label',playing ? 'Pausar' : video.ended ? 'Reproduzir novamente' : 'Reproduzir');
  playerPlay.disabled = Boolean(video.error);
}

function playerChromeHasFocus() {
  return playerControls.contains(document.activeElement) || playerHeading.contains(document.activeElement);
}

function hidePlayerChrome() {
  if (!player.open || video.paused || video.ended || video.error) return;
  if (playerKeyboardActive && playerChromeHasFocus()) return;
  if (playerControls.matches(':active')) {
    showPlayerChrome();
    return;
  }
  if (playerChromeHasFocus()) playerStage.focus({preventScroll:true});
  playerSettings.open = false;
  closePlayerAudio();
  playerStage.classList.add('is-idle');
}

function showPlayerChrome() {
  if (!player.open) return;
  playerStage.classList.remove('is-idle');
  clearTimeout(playerIdleTimer);
  if (!video.paused && !video.ended && !video.error) playerIdleTimer = setTimeout(hidePlayerChrome,playerIdleDelay);
}

function toggleFilmPlayback() {
  if (!current || playerPlay.disabled) return;
  if (!video.paused && !video.ended) video.pause();
  else {
    if (video.ended) seekFilm(0);
    video.play().catch(() => {});
  }
}

function syncPlayerSound() {
  const volume = video.muted ? 0 : video.volume;
  playerVolume.value = volume;
  playerVolume.style.setProperty('--fill',`${volume * 100}%`);
  playerVolume.setAttribute('aria-valuetext',`${Math.round(volume * 100)}%`);
  playerMute.innerHTML = icon(volume ? 'volume' : 'muted');
  playerMute.setAttribute('aria-label',volume ? 'Silenciar' : 'Ativar som');
}

function openPlayerAudio() {
  clearTimeout(playerAudioTimer);
  playerAudio.classList.add('is-open');
  playerVolumePopup.inert = false;
}

function closePlayerAudio() {
  clearTimeout(playerAudioTimer);
  playerAudio.classList.remove('is-open');
  playerVolumePopup.inert = true;
}

function togglePlayerSound() {
  if (video.volume === 0) {
    video.volume = .5;
    video.muted = false;
  } else {
    video.muted = !video.muted;
  }
}

function syncPlayerSpeed() {
  for (const button of speedButtons) button.setAttribute('aria-pressed',String(Number(button.dataset.rate) === video.playbackRate));
}

function syncPlayerCaptions() {
  const captions = video.querySelector('track');
  playerCaptions.hidden = !captions;
  playerCaptions.setAttribute('aria-pressed',String(Boolean(captions && captionsEnabled)));
  if (captions) captions.track.mode = captionsEnabled ? 'showing' : 'disabled';
}

function togglePlayerCaptions() {
  if (playerCaptions.hidden) return;
  captionsEnabled = !captionsEnabled;
  write('captions',captionsEnabled);
  syncPlayerCaptions();
}

function syncPlayerFullscreen() {
  const active = document.fullscreenElement === playerStage || video.webkitDisplayingFullscreen;
  playerFullscreen.hidden = !document.fullscreenEnabled && !video.webkitSupportsFullscreen;
  playerFullscreen.innerHTML = icon(active ? 'shrink' : 'fullscreen');
  playerFullscreen.setAttribute('aria-label',active ? 'Sair da tela cheia' : 'Tela cheia');
}

async function togglePlayerFullscreen() {
  if (playerFullscreen.hidden) return;
  try {
    if (document.fullscreenElement === playerStage) await document.exitFullscreen();
    else if (video.webkitDisplayingFullscreen) video.webkitExitFullscreen();
    else if (document.fullscreenEnabled) await playerStage.requestFullscreen();
    else video.webkitEnterFullscreen();
  } catch {}
}

function loadFilm() {
  if (!current) return;
  playerError.hidden = true;
  playerStage.style.removeProperty('--player-half-frame');
  video.poster = imageURL(current);
  video.src = current.video;
  syncPlayerTimeline();
  syncPlayerPlayback();
  video.play().catch(() => {});
}

function startFilm(item) {
  if (!item.video) return;
  current = item;
  lastWrite = 0;
  $('#player-title').textContent = item.name;
  playerKeyboardActive = false;
  closePlayerAudio();
  playerSettings.open = false;
  if (item.captions) {
    const track = document.createElement('track');
    track.kind = 'captions';
    track.srclang = 'pt-BR';
    track.label = 'Português (Brasil)';
    track.src = item.captions;
    video.append(track);
  }
  syncPlayerCaptions();
  player.showModal();
  showPlayerChrome();
  updateRotation();
  loadFilm();
}

function finishFilm() {
  if (!current) return;
  if (document.fullscreenElement === playerStage) document.exitFullscreen().catch(() => {});
  saveProgress();
  clearTimeout(playerIdleTimer);
  video.pause();
  video.removeAttribute('src');
  video.querySelector('track')?.remove();
  video.load();
  const label = watchLabel(current);
  for (const button of document.querySelectorAll(`[data-watch="${current.id}"]`)) {
    const text = button.querySelector('[data-watch-label]');
    if (text) text.textContent = label;
    if (button.classList.contains('quick-play')) button.setAttribute('aria-label',`${label}: ${current.name}`);
  }
  current = null;
  if (view === 'inicio') {
    refreshRail($('#resume-slot'),resumeShelf());
    refreshRail($('#recommendations-slot'),recommendationShelf());
  }
  updateRotation();
}

function scrollShelf(button, direction) {
  const track = button.closest('.shelf').querySelector('.track');
  if (direction > 0) extendTrack(track,track.clientWidth * 1.8);
  const style = getComputedStyle(track);
  const gap = parseFloat(style.columnGap);
  const innerWidth = track.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
  const stride = track.firstElementChild.getBoundingClientRect().width + gap;
  const count = Math.max(1, Math.floor((innerWidth + gap) / stride));
  track.scrollBy({left: direction * stride * count, behavior: reducedMotion.matches ? 'instant' : 'smooth'});
}

function updateHeader() {
  $('.site-header').classList.toggle('is-solid', (!activeTitle && view !== 'inicio') || window.scrollY > 30);
}

const escapeHTML = text => String(text).replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[char]));
function openCredits() {
  const content = $('#credit-list');
  if (!content.children.length) {
    const attribution = fullFilms.map(item => `<li><strong>${item.name}</strong> · ${item.credit}, direção de ${item.director} · <a href="${item.source}" target="_blank" rel="noopener">Fonte original</a> · <a href="https://creativecommons.org/licenses/by/${item.license}/" target="_blank" rel="noopener">CC BY ${item.license}</a></li>`).join('');
    const captionCredits = fullFilms.filter(item => item.captionSource).map(item => `<li><strong>${escapeHTML(item.name)}</strong> · ${escapeHTML(item.captionCredit)} · <a href="${escapeHTML(item.captionSource)}" target="_blank" rel="noopener">Faixa original</a></li>`).join('');
    const photos = titles.filter(item => item.credit && !item.video).map(item => `<li><strong>${item.name}</strong> · <a href="${escapeHTML(item.source)}" target="_blank" rel="noopener">Foto</a> de <a href="${escapeHTML(item.author || item.source)}" target="_blank" rel="noopener">${escapeHTML(item.credit)}</a>, Unsplash</li>`).join('');
    const legacy = titles.filter(item => item.artSourceStatus === 'unverified').map(item => `<li>${escapeHTML(item.name)}</li>`).join('');
    content.innerHTML = `<h3>Curtas completos</h3><p>Vídeos convertidos para MP4, com legendas descritivas em português. Capas recortadas de fotogramas dos próprios filmes. O destaque em movimento é um trecho sem áudio de Spring.</p><ul>${attribution}</ul>
      <details><summary>Legendas adaptadas</summary><p>Adaptações para o português de faixas do Wikimedia Commons. <a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener">CC BY-SA 4.0</a>.</p><ul>${captionCredits}</ul></details>
      <details><summary>Fotografias do catálogo</summary><p>Imagens recortadas e redimensionadas sob a <a href="https://unsplash.com/license" target="_blank" rel="noopener">licença do Unsplash</a>.</p><ul>${photos}</ul></details>
      <details><summary>Artes legadas</summary><p>Autoria e fonte ainda não verificadas no histórico do projeto.</p><ul>${legacy}</ul></details>`;
  }
  credits.showModal();
  updateRotation();
}

$('.search-icon').innerHTML = icon('search');
for (const element of document.querySelectorAll('[data-icon]')) element.insertAdjacentHTML('afterbegin',icon(element.dataset.icon));
for (const button of document.querySelectorAll('[data-close]:not([data-icon])')) button.innerHTML = icon('close');
for (const button of document.querySelectorAll('[data-open-search]')) button.addEventListener('click',() => openSearch(button));
$('#credits-toggle').addEventListener('click',openCredits);
query.addEventListener('input', renderSearch);
query.addEventListener('keydown', event => {
  if (event.key === 'Enter') {
    event.preventDefault();
    openResults();
    return;
  }
  if (event.key === 'ArrowDown') {
    const first = search.querySelector('.search-result, .search-related .card-main');
    if (first) {
      event.preventDefault();
      first.focus();
    }
  }
});
function closeFilters(except) {
  for (const menu of document.querySelectorAll('.filter-menu[open]')) if (menu !== except) menu.open = false;
}

document.addEventListener('keydown', event => {
  const menu = event.target.closest('.filter-menu[open]');
  if (event.key === 'Escape' && menu) {
    menu.open = false;
    menu.querySelector('summary').focus();
    return;
  }
  if (event.key !== '/' || $('dialog[open]') || event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input,textarea,[contenteditable]')) return;
  event.preventDefault();
  closeFilters();
  openSearch();
});
document.addEventListener('click', event => {
  closeFilters(event.target.closest('.filter-menu'));
  const link = event.target.closest('a[href^="#"]');
  if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
    const path = link.getAttribute('href').slice(1);
    if (path === 'conteudo') return;
    event.preventDefault();
    if ('titleBack' in link.dataset && history.state?.cineFrom) history.back();
    else navigate(path,link);
    return;
  }
  const button = event.target.closest('button');
  if (!button) return;
  const {watch,save,slide:nextSlide,scroll,filter} = button.dataset;
  if (watch) startFilm(byId.get(watch));
  if (save) toggleSaved(byId.get(save),button);
  if (nextSlide !== undefined) chooseSlide(Number(nextSlide));
  if (scroll) scrollShelf(button,Number(scroll));
  if ('close' in button.dataset) button.closest('dialog').close();
  if (button.id === 'search-all') openResults();
  if ('loadMore' in button.dataset) loadMoreResults(true);
  if (filter !== undefined) {
    const menu = button.closest('.filter-menu');
    if (menu.dataset.filterMenu === 'genre') filterGenre = filter;
    else filterSort = filter;
    for (const option of menu.querySelectorAll('[data-filter]')) option.setAttribute('aria-pressed',String(option === button));
    menu.querySelector('[data-filter-current]').textContent = button.firstElementChild.textContent;
    menu.open = false;
    menu.querySelector('summary').focus({preventScroll:true});
    visibleCount = pageSize;
    renderResults();
  }
});
for (const dialog of [search,player,credits]) {
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const box = dialog.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
  });
  dialog.addEventListener('close', dialog === player ? finishFilm : updateRotation);
}
for (const button of heroSelection.querySelectorAll('[data-step]')) {
  button.addEventListener('click', () => chooseSlide(slide + Number(button.dataset.step)));
}
heroRotation.addEventListener('click', () => {
  rotationEnabled = !rotationEnabled;
  updateRotation();
});
heroOptions.addEventListener('animationend', event => {
  if (event.animationName === 'timer' && event.target.hasAttribute('aria-current')) selectSlide(slide + 1);
});
heroOptions.addEventListener('keydown', event => {
  const directions = {ArrowLeft:-1, ArrowUp:-1, ArrowRight:1, ArrowDown:1};
  if (!directions[event.key]) return;
  event.preventDefault();
  chooseSlide(slide + directions[event.key], true);
});
hero.addEventListener('touchstart', event => {
  touchStart = event.touches.length === 1 ? event.touches[0] : null;
}, {passive:true});
hero.addEventListener('touchend', event => {
  if (!touchStart || event.touches.length) return;
  const { clientX, clientY } = event.changedTouches[0];
  const delta = clientX - touchStart.clientX;
  if (Math.abs(delta) > 55 && Math.abs(delta) > 1.4 * Math.abs(clientY - touchStart.clientY)) chooseSlide(slide + (delta > 0 ? -1 : 1));
  touchStart = null;
}, {passive:true});
hero.addEventListener('touchcancel', () => { touchStart = null; });
new IntersectionObserver(([entry]) => {
  heroInView = entry.isIntersecting;
  updateRotation();
}, {threshold:.15}).observe(hero);
reducedMotion.addEventListener('change', updateRotation);
mobileLayout.addEventListener('change', updateRotation);
document.addEventListener('visibilitychange',updateRotation);

playerPlay.addEventListener('click',toggleFilmPlayback);
video.addEventListener('click',event => {
  if (event.pointerType === 'touch' || (!event.pointerType && touchPlayer.matches)) {
    if (playerStage.classList.contains('is-idle')) showPlayerChrome();
    else hidePlayerChrome();
  } else {
    showPlayerChrome();
    toggleFilmPlayback();
  }
});
playerStage.addEventListener('pointermove',event => {
  if (event.pointerType !== 'touch') showPlayerChrome();
});
playerStage.addEventListener('pointerdown',event => {
  playerKeyboardActive = false;
  if (event.pointerType !== 'touch' || event.target !== video) showPlayerChrome();
});
player.addEventListener('focusin',() => {
  if (playerChromeHasFocus()) showPlayerChrome();
});
playerCaptions.addEventListener('click',togglePlayerCaptions);
playerSeek.addEventListener('input',() => seekFilm(Number(playerSeek.value)));
for (const button of skipButtons) {
  button.addEventListener('click',() => seekFilm(video.currentTime + Number(button.dataset.seek)));
}
playerAudio.addEventListener('pointermove',event => {
  if (event.pointerType === 'mouse' && !playerSettings.open) openPlayerAudio();
});
playerAudio.addEventListener('pointerleave',event => {
  if (event.pointerType !== 'mouse' || playerAudio.querySelector(':focus-visible')) return;
  playerAudioTimer = setTimeout(closePlayerAudio,180);
});
playerAudio.addEventListener('focusin',() => {
  if (!playerSettings.open) openPlayerAudio();
});
playerAudio.addEventListener('focusout',event => {
  if (!playerAudio.contains(event.relatedTarget)) closePlayerAudio();
});
playerMute.addEventListener('click',() => {
  openPlayerAudio();
  togglePlayerSound();
});
playerVolume.addEventListener('input',() => {
  video.volume = Number(playerVolume.value);
  video.muted = false;
});
for (const button of speedButtons) {
  button.addEventListener('click',() => {
    video.defaultPlaybackRate = Number(button.dataset.rate);
    video.playbackRate = video.defaultPlaybackRate;
    playerSettings.open = false;
    playerSettingsToggle.focus();
  });
}
player.addEventListener('click',event => {
  if (!playerSettings.contains(event.target)) playerSettings.open = false;
  if (!playerAudio.contains(event.target)) closePlayerAudio();
});
playerFullscreen.addEventListener('click',togglePlayerFullscreen);
document.addEventListener('fullscreenchange',syncPlayerFullscreen);
document.addEventListener('fullscreenchange',showPlayerChrome);
video.addEventListener('webkitbeginfullscreen',syncPlayerFullscreen);
video.addEventListener('webkitendfullscreen',syncPlayerFullscreen);
player.addEventListener('keydown',event => {
  playerKeyboardActive = true;
  showPlayerChrome();
  const audioOpen = playerAudio.classList.contains('is-open');
  if (event.key === 'Escape' && (audioOpen || playerSettings.open)) {
    event.preventDefault();
    const toggle = audioOpen ? playerMute : playerSettingsToggle;
    playerSettings.open = false;
    toggle.focus();
    closePlayerAudio();
    return;
  }
  if (event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input,.player-settings')) return;
  const key = event.key.toLowerCase();
  if (key === 'k' || (key === ' ' && !event.target.closest('button,summary'))) toggleFilmPlayback();
  else if (key === 'm') togglePlayerSound();
  else if (key === 'c' && !playerCaptions.hidden) togglePlayerCaptions();
  else if (key === 'f') togglePlayerFullscreen();
  else if (key === 'arrowleft') seekFilm(video.currentTime - 10);
  else if (key === 'arrowright') seekFilm(video.currentTime + 10);
  else return;
  event.preventDefault();
});
video.addEventListener('loadedmetadata', () => {
  if (video.videoWidth) playerStage.style.setProperty('--player-half-frame',`${video.videoHeight / video.videoWidth * 50}vw`);
  syncPlayerTimeline();
  if (current && inProgress(current)) seekFilm(Math.min(progress[current.id].time,video.duration - 1));
  syncPlayerCaptions();
  syncPlayerFullscreen();
});
video.addEventListener('timeupdate', () => {
  syncPlayerTimeline();
  if (performance.now() - lastWrite > 2200) saveProgress();
});
for (const event of ['durationchange','emptied']) video.addEventListener(event,syncPlayerTimeline);
for (const event of ['play','pause','ended','emptied']) video.addEventListener(event,syncPlayerPlayback);
for (const event of ['playing','pause','ended']) video.addEventListener(event,showPlayerChrome);
video.addEventListener('volumechange',syncPlayerSound);
video.addEventListener('ratechange',syncPlayerSpeed);
video.addEventListener('ended',saveProgress);
video.addEventListener('pause',saveProgress);
video.addEventListener('error', () => {
  if (current) playerError.hidden = false;
  showPlayerChrome();
  syncPlayerPlayback();
  syncPlayerTimeline();
});
$('#retry-video').addEventListener('click',() => {
  loadFilm();
  playerPlay.focus();
});
video.volume = .5;
playerVolume.hidden = video.volume !== .5;
$('.player-device-volume').hidden = !playerVolume.hidden;
video.volume = 1;
syncPlayerTimeline();
syncPlayerPlayback();
syncPlayerSound();
syncPlayerSpeed();
syncPlayerFullscreen();
video.controls = false;
playerControls.hidden = false;
window.addEventListener('pagehide', () => { if (player.open) saveProgress(); });
history.scrollRestoration = 'manual';
window.addEventListener('hashchange', () => route({restore:true}));
window.addEventListener('popstate', () => route({restore:true}));
window.addEventListener('scroll', updateHeader, {passive:true});
route();
