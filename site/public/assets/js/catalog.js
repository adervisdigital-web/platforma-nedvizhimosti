// Каталог и страница ЖК: фильтры (сохраняются в адресе), сортировка, «Показать ещё», вид «На карте».
(() => {
  const $ = (q, r = document) => r.querySelector(q), $$ = (q, r = document) => [...r.querySelectorAll(q)];
  // ---- проекты домов: фильтр по линейке и этажности
  const dm = $$('.dm-card');
  if (dm.length) {
    let line = '', fl = '';
    const apply = () => {
      let n = 0;
      dm.forEach(c => { const ok = (!line || c.dataset.l === line) && (!fl || c.dataset.fl === fl); c.hidden = !ok; n += ok; });
      $('[data-dm-empty]').hidden = n > 0;
      $$('[data-line]').forEach(b => b.setAttribute('aria-pressed', b.dataset.line === line));
      $$('.dm-f [data-fl]').forEach(b => b.setAttribute('aria-pressed', b.dataset.fl === fl));
    };
    $$('[data-line]').forEach(b => b.addEventListener('click', () => { line = b.dataset.line; apply(); }));
    $$('.dm-f [data-fl]').forEach(b => b.addEventListener('click', () => { fl = fl === b.dataset.fl ? '' : b.dataset.fl; apply(); }));
  }
  const list = $('[data-ct-list]'); if (!list) return;
  const form = $('[data-ct-form]'), sortSel = $('[data-ct-sort]'), cntEl = $('[data-ct-count]');
  $$('[data-ct-form]').forEach(f => f.addEventListener('submit', e => e.preventDefault()));   // фильтры применяются сразу; Enter не перезагружает страницу
  // приложение: кнопка шторки фильтров — «Показать 4 квартиры» (assets/css/appscreens.css)
  const cntX = n => $$('[data-ct-cnt-x]').forEach(x => { x.textContent = n ? 'Показать ' + n + ' ' + (n % 10 === 1 && n % 100 !== 11 ? 'квартиру' : n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14) ? 'квартиры' : 'квартир') : 'Ничего не нашлось'; });
  const moreWrap = $('[data-ct-more-wrap]'), moreBtn = $('[data-ct-more]'), empty = $('[data-ct-empty]'), map = $('[data-ct-map]');
  const cards = $$('.ct-card', list), STEP = 12;
  let shown = STEP, view = 'list', lmap = null, layer = null;
  // Серверный режим (больше 200 квартир): фильтр, сортировка, «Показать ещё» и карта — запросами ?part=cards|map, в странице только 24 карточки.
  const SERVER = list.dataset.ctServer === '1', SSTEP = +(list.dataset.ctStep || 24);
  let sTotal = +(list.dataset.ctTotal || 0), sNext = sTotal > SSTEP ? SSTEP : null, sReq = 0, sTimer = 0;
  // «6» или «6,5» в поле цены — это миллионы; «6 500 000» — рубли
  const price = v => { v = String(v || '').replace(/\s/g, '').replace(',', '.').replace(/[^\d.]/g, ''); if (!v) return null; const n = +v; return n < 1000 ? n * 1e6 : n; };
  const dec = v => { v = String(v || '').replace(',', '.').replace(/[^\d.]/g, ''); return v ? +v : null; };
  const params = new URLSearchParams(location.search);

  if (form) {   // из адреса — в поля
    for (const el of form.elements) {
      if (!el.name || !params.has(el.name)) continue;
      el.type === 'checkbox' ? (el.checked = params.get(el.name) === '1') : (el.value = params.get(el.name));
    }
  }
  if (sortSel && params.has('sort')) sortSel.value = params.get('sort');
  if (params.get('view') === 'map') view = 'map';

  const crit = () => {
    if (!form) return {};
    const f = form.elements, g = n => f[n] ? f[n].value : '';
    return {pmin: price(g('pmin')), pmax: price(g('pmax')), amin: dec(g('amin')), d: g('d'), z: g('z'), fin: f.fin && f.fin.checked, ready: f.ready && f.ready.checked,
      metro: f.metro && f.metro.checked, school: f.school && f.school.checked, fl: g('fl'), due: +g('due') || 0,
      r: g('r').split(',').filter(x => /^\d$/.test(x)).map(Number)};             // комнаты «1,2» (4 — 4 и больше), как pn_ct_filter
  };
  const match = (c, k) => {
    const d = c.dataset;
    return !(k.pmin && +d.p < k.pmin || k.pmax && +d.p > k.pmax || k.amin && +d.a < k.amin || k.d && d.d !== k.d || k.z && d.z !== k.z
      || k.fin && d.f !== '1' || k.ready && d.ready !== '1'
      || k.metro && !(d.metro !== '' && +d.metro <= 1000) || k.school && !(d.school !== '' && +d.school <= 500)   // «Что рядом» у ЖК (app/nearby.php)
      || (k.fl === 'nf' || k.fl === 'nfnl') && +d.fl <= 1 || (k.fl === 'nl' || k.fl === 'nfnl') && +d.fls > 0 && +d.fl >= +d.fls
      || k.due && +d.due !== 0 && +d.due > k.due * 100 + 12
      || k.r && k.r.length && !k.r.includes(Math.min(4, +d.r)));
  };
  // Комнаты (шторка приложения): кнопки «Студия · 1 · 2 · 3 · 4+» можно нажать несколько; значение — в скрытом поле r («1,2»).
  const roomsIn = form && $('[data-ct-rooms]', form);
  const roomsSync = () => { if (!roomsIn) return; const v = roomsIn.value.split(','); $$('[data-ct-room]', form).forEach(b => b.setAttribute('aria-pressed', String(v.includes(b.dataset.ctRoom)))); };
  // Небольшой каталог с комнатами из ссылки: в странице только они (отобрал сервер) — за другими комнатами страница загружается заново.
  const roomsPre = roomsIn ? roomsIn.value.split(',').filter(Boolean) : [];
  if (roomsIn) {
    roomsSync();
    $$('[data-ct-room]', form).forEach(b => b.addEventListener('click', () => {
      const on = b.getAttribute('aria-pressed') !== 'true';
      b.setAttribute('aria-pressed', String(on));
      roomsIn.value = $$('[data-ct-room][aria-pressed="true"]', form).map(x => x.dataset.ctRoom).join(',');
      if (!SERVER && roomsPre.length && (!roomsIn.value || roomsIn.value.split(',').some(x => !roomsPre.includes(x)))) {
        syncUrl();
        history.replaceState(null, '', location.pathname + location.search + (document.documentElement.classList.contains('pn-app') ? '#filters' : ''));
        location.reload();
        return;
      }
      form.dispatchEvent(new Event('change'));
    }));
    form.addEventListener('reset', () => { roomsIn.value = ''; setTimeout(roomsSync, 0); });   // у скрытого поля сброс не возвращает пустое значение сам
  }
  const sorters = {p: (a, b) => a.dataset.p - b.dataset.p, '-p': (a, b) => b.dataset.p - a.dataset.p, ppm: (a, b) => a.dataset.ppm - b.dataset.ppm,
    '-a': (a, b) => b.dataset.a - a.dataset.a, new: (a, b) => b.dataset.id - a.dataset.id, '': (a, b) => a.dataset.i - b.dataset.i};

  const syncUrl = () => {
    const q = new URLSearchParams();
    if (form) for (const el of form.elements) {
      if (!el.name) continue;
      if (el.type === 'checkbox') { if (el.checked) q.set(el.name, '1'); } else if (el.value.trim()) q.set(el.name, el.value.trim());
    }
    if (sortSel && sortSel.value) q.set('sort', sortSel.value);
    if (view === 'map') q.set('view', 'map');
    const s = q.toString();
    history.replaceState(null, '', location.pathname + (s ? '?' + s : '') + location.hash);
    const has = [...q.keys()].some(k => k !== 'view' && k !== 'sort');
    $$('[data-ct-reset]').forEach(b => { if (!b.closest('[data-ct-empty]')) b.hidden = !has; });
    window.dispatchEvent(new Event('pn:ctq'));                       // условия сменились — кнопка «Следить за новыми» сверяет состояние
    return q;
  };

  const sState = () => {
    if (cntEl) cntEl.textContent = sTotal;
    cntX(sTotal);
    if (empty) empty.hidden = sTotal > 0;
    const rest = sTotal - list.children.length;
    if (moreWrap) { moreWrap.hidden = view !== 'list' || sNext === null; if (sNext !== null) moreBtn.textContent = `Показать ещё ${Math.min(SSTEP, rest)} из ${rest}`; }
    list.hidden = view !== 'list';
  };
  const sLoad = async (part, offset = 0) => {
    const q = syncUrl(); q.delete('view'); q.set('part', part); if (part === 'cards') q.set('offset', offset);
    const my = ++sReq; list.setAttribute('aria-busy', 'true'); if (moreBtn) moreBtn.disabled = true;
    try {
      const r = await fetch(location.pathname + '?' + q, {headers: {Accept: 'application/json'}});
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const d = await r.json(); if (my !== sReq) return null;
      return d;
    } catch (e) {
      if (my === sReq && window.toast) toast('Не удалось загрузить квартиры — проверьте интернет и попробуйте ещё раз');
      return null;
    } finally { if (my === sReq) { list.removeAttribute('aria-busy'); if (moreBtn) moreBtn.disabled = false; } }
  };
  const sCards = async (append) => {
    const d = await sLoad('cards', append ? sNext : 0); if (!d) return;
    if (append) list.insertAdjacentHTML('beforeend', d.html); else list.innerHTML = d.html;
    sTotal = d.total; sNext = d.next; sState();
    document.dispatchEvent(new Event('pn:cards'));                 // отметки «избранное»/«сравнить» на новых карточках
  };
  const sMap = async () => {
    const d = await sLoad('map'); if (!d) return;
    sTotal = d.total; sState(); if (map) { map.hidden = false; drawMap(null, d.groups); }
  };
  const sApply = (now = false) => {
    syncUrl(); clearTimeout(sTimer);
    const go = () => (view === 'map' ? sMap() : (map && (map.hidden = true), sCards(false)));
    now ? go() : (sTimer = setTimeout(go, 280));
  };

  const apply = (reset = true) => {
    if (SERVER) return sApply();
    if (reset) shown = STEP;
    const k = crit(), ok = cards.filter(c => match(c, k));
    ok.sort(sorters[sortSel ? sortSel.value : ''] || sorters['']).forEach(c => list.append(c));
    cards.forEach(c => { c.hidden = !ok.includes(c); c.classList.remove('ct-off'); });
    ok.forEach((c, i) => c.classList.toggle('ct-off', view === 'list' && i >= shown));
    if (cntEl) cntEl.textContent = ok.length;
    cntX(ok.length);
    if (empty) empty.hidden = ok.length > 0;
    if (moreWrap) {
      const rest = ok.length - shown;
      moreWrap.hidden = view !== 'list' || rest <= 0;
      if (rest > 0) moreBtn.textContent = `Показать ещё ${Math.min(STEP, rest)} из ${rest}`;
    }
    list.hidden = view !== 'list';
    if (map) { map.hidden = view !== 'map'; if (view === 'map') drawMap(ok); }
    syncUrl();
  };

  // ---- карта: точки по ЖК / району, в подсказке — квартиры точки
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const drawMap = (ok, groups) => {
    if (!window.L) {
      if (!document.getElementById('leafletJs')) { const sc = document.createElement('script'); sc.id = 'leafletJs'; sc.src = 'assets/vendor/leaflet/leaflet.js'; document.head.append(sc); }
      return setTimeout(() => drawMap(ok, groups), 200);
    }
    if (!lmap) {
      lmap = L.map(map, {scrollWheelZoom: false}).setView([56.84, 60.6], 11);
      PN.tiles(lmap);                                                          // плитки через наш сервер (data.js)
    }
    setTimeout(() => lmap.invalidateSize(), 50);
    if (layer) layer.remove();
    layer = L.layerGroup().addTo(lmap);
    const pts = [];
    if (groups) {
      groups.forEach(g => {
        const p = [g.lat, g.lng]; pts.push(p);
        const more = g.n > g.items.length ? `<p class="ct-pop-more">и ещё ${g.n - g.items.length} — уточните фильтры</p>` : '';
        const html = '<div class="ct-pop">' + g.items.map(i => `<a href="${esc(i.href)}"><b>${esc(i.t)}</b><span>${esc(i.p)}</span></a>`).join('') + more + '</div>';
        L.marker(p, {icon: L.divIcon({className: 'ct-pin', html: `<span>${g.n > 1 ? g.n + ' кв. · от ' : ''}${(g.min / 1e6).toFixed(1).replace('.', ',')} млн</span>`, iconSize: null})})
          .bindPopup(html, {maxWidth: 280}).addTo(layer);
      });
      if (pts.length) lmap.fitBounds(pts, {padding: [50, 50], maxZoom: Math.min(...pts.map(p => PN.mapZoom(p[0], p[1], 14)))});
      return;
    }
    const groups2 = {};
    ok.forEach(c => { if (c.dataset.lat) (groups2[c.dataset.lat + ',' + c.dataset.lng] ||= []).push(c); });
    Object.entries(groups2).forEach(([ll, cs]) => {
      const p = ll.split(',').map(Number); pts.push(p);
      const min = Math.min(...cs.map(c => +c.dataset.p));
      const html = '<div class="ct-pop">' + cs.map(c => { const a = $('h3 a', c); return `<a href="${esc(a.getAttribute('href'))}"><b>${esc(a.textContent)}</b><span>${esc($('.ct-price b', c).textContent)}</span></a>`; }).join('') + '</div>';
      L.marker(p, {icon: L.divIcon({className: 'ct-pin', html: `<span>${cs.length > 1 ? cs.length + ' кв. · от ' : ''}${(min / 1e6).toFixed(1).replace('.', ',')} млн</span>`, iconSize: null})})
        .bindPopup(html, {maxWidth: 280}).addTo(layer);
    });
    if (pts.length) lmap.fitBounds(pts, {padding: [50, 50], maxZoom: Math.min(...pts.map(p => PN.mapZoom(p[0], p[1], 14)))});
  };

  if (form) { form.addEventListener('input', () => apply()); form.addEventListener('change', () => apply()); }
  // телефон: фильтры свёрнуты в кнопку «Фильтры», на ней — сколько условий включено
  const ftog = $('[data-ct-ftog]'), fn = $('[data-ct-fn]');
  if (ftog && form) {
    const fcount = () => { let n = 0; for (const el of form.elements) if (el.name && (el.type === 'checkbox' ? el.checked : el.value.trim())) n++;
      for (const x of [fn, ...$$('[data-ct-fn-x]')]) if (x) { x.textContent = n; x.hidden = !n; } };
    const app = document.documentElement.classList.contains('pn-app'), shade = $('[data-ct-shade]');
    // приложение: шторка — как окно для клавиатуры и диктора: всё, кроме шторки и затемнения, inert (Tab и диктор не уходят под шторку),
    // фокус — на заголовок «Фильтры» (не в поле: клавиатура телефона сразу не выезжает), закрыли — фокус на кнопку, которой открыли
    let sheetFrom = null, inerted = [];
    const sheetModal = o => {
      if (o) {
        sheetFrom = document.activeElement;
        for (let el = form; el.parentElement && el !== document.body; el = el.parentElement)
          for (const sib of el.parentElement.children) if (sib !== el && sib !== shade && !sib.inert) { sib.inert = true; inerted.push(sib); }
        const h = form.querySelector('.ct-sh-h b'); if (h) { h.tabIndex = -1; h.focus({preventScroll: true}); }
      } else {
        inerted.forEach(x => { x.inert = false; }); inerted = [];
        const t = sheetFrom && sheetFrom.isConnected && sheetFrom !== document.body ? sheetFrom : null; sheetFrom = null; t && t.focus({preventScroll: true});
      }
    };
    ftog.addEventListener('click', () => { const o = !form.classList.contains('is-open'); form.classList.toggle('is-open', o); ftog.setAttribute('aria-expanded', o);
      if (app) { document.documentElement.classList.toggle('ct-lock', o); if (shade) shade.hidden = !o; sheetModal(o); return; }   // приложение: шторка снизу, клавиатуру сразу не открываем
      if (o) { const f = form.querySelector('input, select'); f && setTimeout(() => f.focus({preventScroll: true}), 60); } });
    // приложение: «Фильтры» в ряду подборок, «Показать N квартир», затемнение и Esc закрывают шторку; ссылка …/#filters открывает её сразу
    $$('[data-ct-ftog-x]').forEach(b => b.addEventListener('click', () => ftog.click()));
    $$('[data-ct-fdone]').forEach(b => b.addEventListener('click', () => { if (form.classList.contains('is-open')) ftog.click(); }));
    if (shade) shade.addEventListener('click', () => { if (form.classList.contains('is-open')) ftog.click(); });
    if (app) { form.setAttribute('data-pa-sheet', ''); form.addEventListener('pa:close', () => { if (form.classList.contains('is-open')) ftog.click(); }); }   // смахнули вниз (appshell.js)
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && app && form.classList.contains('is-open')) ftog.click(); });
    if (app && location.hash === '#filters') { history.replaceState(null, '', location.pathname + location.search); ftog.click(); }
    form.addEventListener('input', fcount); form.addEventListener('change', fcount);
    $$('[data-ct-reset]').forEach(b => b.addEventListener('click', () => setTimeout(fcount, 0)));   // их несколько: строка над списком, шторка приложения
    fcount();
  }
  if (sortSel) sortSel.addEventListener('change', () => apply(false));
  if (moreBtn) moreBtn.addEventListener('click', () => { if (SERVER) { if (sNext !== null) sCards(true); return; } shown += STEP; apply(false); });
  $$('[data-ct-reset]').forEach(b => b.addEventListener('click', () => {
    const extra = form ? $$('[data-ct-extra]', form) : [];
    if (form) { form.reset(); extra.forEach(x => x.remove()); }       // фильтры, пришедшие с главной, — тоже
    if (form && form.classList.contains('ct-zf')) form.hidden = true;  // ЖК: строка «Показаны: …» больше не нужна
    if (!SERVER && (extra.length || roomsPre.length)) { location.replace(location.pathname + location.hash); return; }   // их карточки отобрал сервер — вернуть все
    if (sortSel) sortSel.value = ''; apply();
  }));
  $$('[data-view]').forEach(b => b.addEventListener('click', () => {
    view = b.dataset.view; $$('[data-view]').forEach(x => x.setAttribute('aria-pressed', x === b)); SERVER ? sApply(true) : apply(false);
  }));
  $$('[data-view]').forEach(x => x.setAttribute('aria-pressed', x.dataset.view === view));
  if (SERVER) { syncUrl(); sState(); if (view === 'map') sApply(true); }   // первая страница уже отфильтрована сервером
  else apply(false);
})();

// «Следить за новыми» — поиск с оповещениями (app/searches.php): условия каталога (подборка + фильтры из адреса) сохраняются в кабинете,
// раз в час сайт присылает новое и подешевевшее. Гость — запоминаем поиск (pn_watch_pending) и ведём на вход, сохранит kabinet.js.
(() => {
  const btn = document.querySelector('[data-ct-watch]');
  if (!btn) return;
  // условия — те же, что сохраняет сервер (PN_SEARCH_KEYS): список приходит с кнопкой, иначе «Вы следите» путало поиски с «Метро» и без
  const KEYS = (btn.dataset.ctKeys || 'pmin,pmax,amin,d,z,fin,ready,r,t,q,metro,school,fl,due').split(',');
  const label = btn.querySelector('[data-ct-watch-t]');
  const path = () => location.pathname.replace(/^\/+/, '');
  const sig = (p, qs) => p + '?' + [...new URLSearchParams(qs)].filter(([k, v]) => KEYS.includes(k) && v.trim()).map(([k, v]) => k + '=' + v.trim()).sort().join('&');
  const say = t => { if (typeof window.toast === 'function') window.toast(t); };
  const logged = /(?:^|;\s*)pn_in=1/.test(document.cookie);
  let me = null, list = [];
  const mine = () => list.find(x => sig(x.path, x.query) === sig(path(), location.search));
  const paint = () => {
    const on = !!mine();
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    label.textContent = on ? 'Вы следите' : 'Следить за новыми';
    btn.title = on ? 'Нажмите, чтобы больше не следить' : 'Сообщим о новых квартирах и снижении цены';
  };
  const get = p => fetch('api/me/' + p, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : null).catch(() => null);
  const post = (p, body) => fetch('api/me/' + p, {method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF': me ? me.csrf : ''}, body: JSON.stringify(body)})
    .then(r => r.json().catch(() => ({ok: false}))).catch(() => ({ok: false, message: 'Нет связи. Проверьте интернет и попробуйте ещё раз'}));
  const load = async () => {
    me = await get('me');
    const j = me && me.ok ? await get('searches') : null;
    list = j && j.ok ? j.items : [];
    paint();
  };
  if (logged) load();
  window.addEventListener('pn:ctq', paint);
  const toLogin = () => {
    try { localStorage.setItem('pn_watch_pending', JSON.stringify({path: path(), query: location.search.slice(1), t: Date.now()})); } catch (e) {}
    location.href = 'kabinet/vhod/?next=%2Fkabinet%2Fizbrannoe%2F';
  };
  btn.addEventListener('click', async () => {
    if (!logged) { toLogin(); return; }
    if (btn.disabled) return;
    btn.disabled = true;
    if (!me || !me.ok) await load();
    if (!me || !me.ok) { btn.disabled = false; toLogin(); return; }   // вход истёк — войти заново, поиск сохранится после входа
    const m = mine();
    if (m) {
      const r = await post('searches/' + m.id + '/delete', {});
      if (r.ok) { list = list.filter(x => x !== m); say('Больше не следим за этим поиском'); } else say(r.message || 'Не получилось — попробуйте ещё раз');
    } else {
      const r = await post('searches', {path: path(), query: location.search.slice(1)});
      if (r.ok) { list.push({id: r.id, path: r.path, query: r.query}); say('Сообщим, когда появится новая квартира или подешевеет найденная. Список — в «Избранном»'); }
      else say(r.message || 'Не получилось — попробуйте ещё раз');
    }
    btn.disabled = false;
    paint();
  });
})();
