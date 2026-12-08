// Слой данных сайта: читает встроенный JSON (#pn-data). Одинаково работает на сервере и в статической сборке.
(() => {
  const el = document.getElementById('pn-data');
  let D = {};
  try { D = el ? JSON.parse(el.textContent) : {}; } catch (e) { console.error('pn-data', e); }
  const CITY = [[56.35, 59.7], [57.2, 61.1]];                                 // подробные плитки (зум ≥ 14) — только агломерация (app/tiles.php)
  window.PN = {
    // зум для точки: в агломерации — как просили, дальше — не крупнее 13 (там подробных плиток нет — был бы серый квадрат)
    mapZoom: (lat, lng, z) => lat >= CITY[0][0] && lat <= CITY[1][0] && lng >= CITY[0][1] && lng <= CITY[1][1] ? z : Math.min(z, 13),
    // Плитки карты: на рабочем сайте — через наш сервер (tiles/…, app/tiles.php: браузер не ходит к зарубежному OSM), в витрине — напрямую.
    // Карта — район Екатеринбурга: те же границы и зумы, что у /tiles/ (за ними плиток нет).
    tiles: map => {
      map.options.maxBoundsViscosity = 1; map.setMaxBounds([[55.8, 58.8], [57.8, 62.4]]); map.setMinZoom(9);
      const t = L.tileLayer(D.tiles || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {minZoom: 9, maxZoom: 18, attribution: '© участники OpenStreetMap'}).addTo(map);
      // плитка не пришла (всплеск запросов на пустом кэше) — ещё раз через секунду, один раз
      t.on('tileerror', e => { const i = e.tile; if (i.dataset.retry) return; i.dataset.retry = '1'; setTimeout(() => { i.src = i.src.split('?')[0] + '?r=1'; }, 1000); });
      return t;
    },
    items: () => D.items || [],
    total: () => D.total ?? (D.items || []).length,
    capped: () => !!D.capped,                        // на главной — подборка, весь список — в каталоге
    // все квартиры для счётчиков (поиск, районы, ЖК, плитки); при подборке — из компактного индекса
    all: () => !D.all ? (D.items || []) : D.all.rows.map(([t, r, p, f, due, di, zi, disc, sp]) =>
      ({t, r, p, fin: f ? 'С отделкой' : 'Без отделки', due, d: D.all.d[di], zk: D.all.z[zi], disc, special: sp})),
    houses: () => D.houses || [],
    reviews: () => D.reviews || [],
    faq: () => (D.faq || []).map(([src, flags, answer]) => [new RegExp(src, flags), answer]),
    quick: () => D.quick || [],
    progs: () => D.progs || [],
    geo: () => D.geo || {},
    settings: () => D.settings || {},
    // Путь к фото: загруженные в админке ('u/ГГГГММ/id') — WebP из uploads/, фото прототипа — копия WebP 480/960/1600
    // из assets/img/<папка>/ (site/tools/make_webp.py делает их для каждого JPG; тест следит, что копии есть у всех).
    img: (name, folder = '', w = 960) => String(name).startsWith('u/') ? `uploads/${String(name).slice(2)}-${w}.webp`
      : `assets/img/${folder ? folder + '/' : ''}${name}-${w >= 1600 ? 1600 : w > 480 ? 960 : 480}.webp`,
    demo: !!D.demo,
    api: D.api || 'api/',
  };
  // Ипотека по правилам из админки (как app/mortgage.php): лимит льготной части, сверх лимита — рыночная ставка;
  // у семейной ставка и лимит — по числу детей. pay(цена, взнос %, лет, программа, детей) → {pay, loan, over, parts: [[сумма, ставка]]}.
  PN.mort = (() => {
    const c = Object.assign({progs: [], tiers: [], market: 20, date: null}, D.mort || {});
    const ann = (L, r, n) => L <= 0 ? 0 : r > 0 ? L * (r / 1200) / (1 - Math.pow(1 + r / 1200, -n)) : L / n;
    const terms = (p, kids = 1) => {
      if (p && p.family && c.tiers.length) {
        let t = null; c.tiers.forEach(x => { if (x.kids <= Math.max(1, kids) && (!t || x.kids > t.kids)) t = x; });
        if (t) return {rate: +t.rate, limit: t.limit || null};
      }
      return {rate: +(p ? p.rate : c.market), limit: p && p.limit || null};
    };
    const pay = (price, down, years, p, kids = 1) => {
      const L = price * (1 - down / 100), n = years * 12, t = terms(p, kids);
      const parts = t.limit && L > t.limit ? [[t.limit, t.rate], [L - t.limit, +c.market]] : [[L, t.rate]];
      const m = parts.reduce((s, [a, r]) => s + ann(a, r, n), 0);
      return {pay: m, loan: L, over: m * n - L, parts};
    };
    const def = isNew => (isNew ? c.progs.find(p => p.family) : c.progs.find(p => /рыноч/i.test(p.name))) || c.progs[c.progs.length - 1] || {name: 'Рыночная', rate: c.market};
    const date = () => c.date ? c.date.split('-').reverse().join('.') : '';
    return {cfg: c, ann, terms, pay, def, date};
  })();
  // Отправка заявки: на витрине (demo) — никуда, честно говорим об этом; на сервере — POST api/lead.
  const T0 = Math.floor(Date.now() / 1000);
  // Откуда пришёл посетитель (источник заявки, app/leads/accept.php lead_source_text): метки utm_*, Директ (yclid), Google Ads (gclid)
  // или сайт, с которого перешли. Хранится последний не прямой заход, 30 дней; переходы внутри сайта не перезаписывают.
  try {
    const p = new URL(location.href).searchParams, s = {};
    ['utm_source', 'utm_medium', 'utm_campaign'].forEach(k => { const v = p.get(k); if (v) s[k.slice(4)] = v.slice(0, 80); });
    if (p.get('yclid')) s.yclid = 1; if (p.get('gclid')) s.gclid = 1;
    const ref = document.referrer ? new URL(document.referrer).hostname : '';
    if (ref && ref !== location.hostname) s.ref = ref;
    if (Object.keys(s).length) localStorage.setItem('pn_src', JSON.stringify({...s, at: Date.now()}));
  } catch (e) { /* хранилище недоступно — заявка уйдёт без источника */ }
  const srcGet = () => { try { const s = JSON.parse(localStorage.getItem('pn_src') || 'null'); return s && Date.now() - s.at < 30 * 864e5 ? s : null; } catch (e) { return null; } };
  const say = m => setTimeout(() => window.toast && toast(m), 1600);
  PN.send = (fields, onOk = () => {}, onFail = () => {}) => {
    if (D.demo) { onOk({ok: true, demo: true}); say('Это демо-версия сайта: заявка никуда не отправлена'); return; }
    const hp = (document.getElementById('pnHp') || {}).value || '';
    fetch(PN.api + 'lead', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({...fields, consent: 1, hp, t0: T0, src: srcGet()})})
      .then(r => r.json())
      .catch(() => ({ok: false, message: 'Нет связи с сервером — позвоните нам: ' + ((D.settings || {}).phone || '')}))
      // заявка ушла — событие pn:goal: цель Яндекс Метрики (metrika.js, если счётчик включён)
      .then(r => { if (r.ok) { document.dispatchEvent(new CustomEvent('pn:goal', {detail: {kind: fields.kind}})); onOk(r); } else { window.toast && toast(r.message || 'Заявка не отправлена — позвоните нам'); onFail(r); } });
  };
})();
