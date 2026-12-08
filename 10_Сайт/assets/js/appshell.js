// Поведение режима приложения (html.pn-app): «назад», заголовок панели, предзагрузка, прокрутка; «потяни — обновить»,
// вибрация, «Нет сети». Разметка — app/templates/appbar.php, оформление — assets/css/appshell.css, включение — appmode.js.
(() => {
  'use strict';
  const html = document.documentElement;
  const PNApp = window.PNApp = window.PNApp || {buzz() {}};
  if (!html.classList.contains('pn-app')) {
    addEventListener('pageswap', e => { if (e.viewTransition) e.viewTransition.skipTransition(); });   // на сайте переходы — как раньше
    return;
  }
  const pa = document.getElementById('pa');
  if (!pa) return;
  const $ = (s, r = document) => r.querySelector(s);
  const store = (k, v) => { try { if (v === undefined) return sessionStorage.getItem(k); sessionStorage.setItem(k, v); } catch (e) { return null; } };
  const sameSite = u => { try { return new URL(u, location.href).origin === location.origin; } catch (e) { return false; } };

  // «‹»: назад по истории приложения. Открыли сразу этот экран (push, ярлык, ссылка) или пришли со входа — на экран своей вкладки (href).
  const back = $('[data-pa-back]', pa);
  if (back) back.addEventListener('click', e => {
    store('pn_vt', 'back');
    const ref = document.referrer && sameSite(document.referrer) ? new URL(document.referrer).pathname : '';
    const can = window.navigation && 'canGoBack' in navigation ? navigation.canGoBack : history.length > 1;
    if (!can || !ref || ref.includes('/kabinet/vhod/')) return;
    e.preventDefault(); history.back();
    const t = setTimeout(() => { location.href = back.href; }, 700);   // назад не сработал (первая запись окна) — на экран вкладки
    const stop = () => clearTimeout(t);
    addEventListener('pagehide', stop, {once: true}); addEventListener('popstate', stop, {once: true});
  });
  pa.addEventListener('click', e => { if (e.target.closest('.pa-tab')) store('pn_vt', 'tab'); });

  // Тень панели — когда прокрутили; заголовок — когда крупный заголовок экрана ушёл под панель. У квартиры и дома (фото от края)
  // панель прозрачная, пока фото под ней.
  const bar = $('.pa-bar', pa), hero = $('.pg-ob .ob-gal, body:not(.pg):not(.kb) #search');
  const barH = () => (bar ? bar.offsetHeight : 56);
  const onScroll = () => html.classList.toggle('pa-sc', scrollY > (hero ? Math.max(4, hero.offsetHeight - barH()) : 4));
  addEventListener('scroll', onScroll, {passive: true}); onScroll();
  // заголовок экрана приложения (.pa-lt) или первый видимый h1: h1 сайта в приложении бывает скрыт (каталог) — у скрытого нет размеров
  const h1 = [...document.querySelectorAll('.pa-lt, main h1, h1')].find(el => el.getClientRects().length > 0);

  // Разделы квартиры и дома в приложении — строки, которые раскрываются по касанию (data-pa-row: «Описание», «Планировка», …).
  // Ссылка на раздел (#mort из «В ипотеку от …») раскрывает его и прокручивает к нему.
  const rowOpen = (sec, on) => { sec.classList.toggle('pa-open', on); const h = sec.querySelector(':scope > h2'); h && h.setAttribute('aria-expanded', on); };
  document.querySelectorAll('[data-pa-row] > h2').forEach(h => {
    h.setAttribute('role', 'button'); h.tabIndex = 0; h.setAttribute('aria-expanded', 'false');
    const go = () => { rowOpen(h.parentElement, !h.parentElement.classList.contains('pa-open')); PNApp.buzz(); };
    h.addEventListener('click', go);
    h.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
  });
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href^="#"]'), sec = a && a.getAttribute('href').length > 1 && document.getElementById(a.getAttribute('href').slice(1));
    if (!sec || !sec.hasAttribute('data-pa-row')) return;
    e.preventDefault(); rowOpen(sec, true);
    scrollTo({top: sec.getBoundingClientRect().top + scrollY - barH() - 8, behavior: 'smooth'});
  });
  if (h1 && 'IntersectionObserver' in window)
    new IntersectionObserver(([en]) => html.classList.toggle('pa-t', !en.isIntersecting && en.boundingClientRect.top < barH()),
      {rootMargin: `-${barH()}px 0px 0px 0px`}).observe(h1);

  // «Избранное» гостя: сразу со списком с этого телефона (pn_fav), новые — первыми.
  const favTab = $('[data-pa-local]', pa);
  const favHref = () => {
    if (!favTab) return;
    let ids = [];
    try { const v = JSON.parse(localStorage.getItem('pn_fav') || '[]'); if (Array.isArray(v)) ids = v.map(Number).filter(n => n > 0).reverse().slice(0, 100); } catch (e) {}
    let hs = [];                                                                   // проекты домов (pn_hfav — адреса проектов)
    try { const v = JSON.parse(localStorage.getItem('pn_hfav') || '[]'); if (Array.isArray(v)) hs = v.filter(s => typeof s === 'string' && /^[a-z0-9-]{1,60}$/.test(s)).reverse().slice(0, 30); } catch (e) {}
    const q = [ids.length ? 'ids=' + ids.join(',') : '', hs.length ? 'h=' + hs.join(',') : ''].filter(Boolean).join('&');
    favTab.href = '/kabinet/izbrannoe/' + (q ? '?' + q : '');
  };
  favHref();
  addEventListener('storage', e => { if (e.key === 'pn_fav' || e.key === 'pn_hfav') favHref(); });
  document.addEventListener('click', e => { if (e.target.closest('[data-fav], [data-hfav]')) setTimeout(favHref, 0); });

  // Предзагрузка следующего экрана: правила браузера (Chrome, Android) или касание ссылки (iPhone).
  // Не трогаем то, что меняет данные при открытии: уведомления (открытие = прочитано), выход, файлы, API.
  const SKIP = ['/api/', '/admin', '/kabinet/fajl/', '/kabinet/uvedomleniya/', '/kabinet/vhod/', '/tg/'];
  if (window.HTMLScriptElement && HTMLScriptElement.supports && HTMLScriptElement.supports('speculationrules')) {
    // правила — уже в <head> страницы (pn_spec_tag в app/security.php): встроенный скрипт отсюда CSP не пустила бы
  } else {
    const done = new Set();
    document.addEventListener('touchstart', e => {
      const a = e.target.closest && e.target.closest('a[href]');
      if (!a || a.target || a.hasAttribute('download') || a.hasAttribute('data-lead')) return;
      const u = new URL(a.href, location.href);
      if (u.origin !== location.origin || SKIP.some(p => u.pathname.startsWith(p)) || (u.pathname === location.pathname && u.search === location.search)) return;
      const k = u.pathname + u.search;
      if (done.has(k)) return;
      done.add(k);
      const l = document.createElement('link'); l.rel = 'prefetch'; l.href = k; document.head.append(l);
    }, {passive: true});
  }

  // Кабинет не хранится в кэше браузера (no-store) — место на экране запоминаем сами и возвращаем при «назад».
  if (location.pathname.startsWith('/kabinet/')) {
    const key = 'pn_sc:' + location.pathname + location.search;
    addEventListener('pagehide', () => store(key, String(Math.round(scrollY))));
    const nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    const y = +(store(key) || 0);
    if (nav && nav.type === 'back_forward' && y > 0) requestAnimationFrame(() => scrollTo(0, y));
  }

  PNApp.root = pa.dataset.root === '1';

  // Число непрочитанных уведомлений — на значке приложения (Android, ПК; iPhone — с разрешёнными уведомлениями). Колокольчик со
  // счётчиком есть на экранах вкладок клиента; гость (вышел, вход) — значок без числа. При push число ставит сервис-воркер.
  if ('setAppBadge' in navigator) {
    const bell = $('.pa-bell', pa), n = bell ? parseInt((bell.querySelector('b') || {}).textContent, 10) || 0 : 0;
    const guest = document.body.classList.contains('kb') && !document.body.classList.contains('kb-in');
    if (bell || guest) (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});
  }

  // Копии экранов без сети воркер делает только там, где открыто приложение (в обычном браузере сайт прежний).
  if ('serviceWorker' in navigator)
    navigator.serviceWorker.ready.then(r => { if (r.active) r.active.postMessage({pn: 'app'}); }).catch(() => {});

  // Лёгкая вибрация на действиях: iPhone-приложение — плагин Haptics, Android — navigator.vibrate.
  PNApp.buzz = () => {
    try {
      const H = window.Capacitor && Capacitor.Plugins && Capacitor.Plugins.Haptics;
      if (H && H.impact) H.impact({style: 'LIGHT'});
      else if (navigator.vibrate) navigator.vibrate(10);
    } catch (e) { /* нет вибрации — не страшно */ }
  };
  document.addEventListener('click', e => {
    if (e.target.closest('[data-fav], [data-kb-unfav], [data-kb-unfav-local], .ob-bar .pg-btn, [data-lead], .pa-tab')) PNApp.buzz();
  });

  // «Потяни — обновить» — на корневых экранах вкладок, когда страница вверху. Не там, где палец листает своё:
  // галерея, карта, горизонтальные ленты, поля ввода, открытые окна.
  const ptr = $('.pa-ptr', pa), GO = 70, MAX = 110;
  let y0 = null, x0 = 0, pull = 0, armed = false;
  const blocked = t => {
    if (!t || !t.closest) return true;
    if (t.closest('.ob-gal, .leaflet-container, .ct-map, .ob-map, [data-ptr-off], [data-pa-sheet], dialog[open], input, textarea, select, [contenteditable], .pa-tabs')) return true;
    // открытое окно: меню, чат, заявка, фото крупно (у position:fixed нет offsetParent — смотрим, отрисован ли)
    if ([...document.querySelectorAll('[aria-modal="true"], [role="dialog"], dialog[open]')].some(d => !d.hidden && d.getClientRects().length > 0)) return true;
    for (let el = t; el && el !== document.body; el = el.parentElement)
      if (el.scrollWidth > el.clientWidth + 1 && /auto|scroll/.test(getComputedStyle(el).overflowX)) return true;
    return false;
  };
  const ptrReset = () => {
    pull = 0; armed = false;
    if (!ptr) return;
    ptr.classList.add('back'); ptr.style.setProperty('--pa-pull', '0px'); ptr.style.setProperty('--pa-pv', '0');
  };
  if (ptr && pa.dataset.root === '1') {
    addEventListener('touchstart', e => {
      y0 = null;
      if (e.touches.length !== 1 || scrollY > 0 || blocked(e.target)) return;
      y0 = e.touches[0].clientY; x0 = e.touches[0].clientX; pull = 0; armed = false;
    }, {passive: true});
    addEventListener('touchmove', e => {
      if (y0 === null) return;
      const dy = e.touches[0].clientY - y0, dx = Math.abs(e.touches[0].clientX - x0);
      if (dy <= 0 || dx > dy || scrollY > 0) { y0 = null; ptrReset(); return; }   // вверх, вбок или страница поехала — не наш жест
      pull = Math.min(MAX, dy * .5);
      ptr.classList.remove('back');
      ptr.style.setProperty('--pa-pull', pull + 'px');
      ptr.style.setProperty('--pa-pv', String(Math.min(1, pull / 40)));
      ptr.style.setProperty('--pa-ps', String(.4 + .6 * Math.min(1, pull / GO)));
      if (pull >= GO && !armed) { armed = true; PNApp.buzz(); }
      else if (pull < GO) armed = false;
    }, {passive: true});
    addEventListener('touchend', () => {
      if (y0 === null) return;
      y0 = null;
      if (armed) { ptr.classList.add('go'); location.reload(); } else ptrReset();
    });
    addEventListener('touchcancel', () => { y0 = null; ptrReset(); });
  }

  // Листы снизу (фильтры каталога, окно заявки — [data-pa-sheet]): смахнуть вниз — закрыть, как в приложениях. Тянуть можно за шапку
  // листа ([data-pa-grip]) или за любое место, кроме полей и кнопок, когда лист прокручен к началу. Закрывает сам лист — по событию
  // pa:close (catalog.js, lead.js). Короткий рывок вниз тоже закрывает; не дотянули — лист возвращается.
  let sh = null;
  addEventListener('touchstart', e => {
    sh = null;
    const t = e.target, s = e.touches.length === 1 && t.closest ? t.closest('[data-pa-sheet]') : null;
    if (!s || !s.getClientRects().length) return;
    if (!t.closest('[data-pa-grip]') && (s.scrollTop > 0 || t.closest('input, select, textarea, button, a, label, [role=radio]'))) return;
    sh = {s, y0: e.touches[0].clientY, x0: e.touches[0].clientX, t0: performance.now(), dy: 0, on: false};
  }, {passive: true});
  addEventListener('touchmove', e => {
    if (!sh) return;
    const dy = e.touches[0].clientY - sh.y0, dx = Math.abs(e.touches[0].clientX - sh.x0);
    if (!sh.on) {
      if (dy < 8 && dx < 8) return;
      if (dy <= 0 || dx > dy) { sh = null; return; }                         // вверх или вбок — лист листается как обычно
      sh.on = true; sh.s.style.transition = 'none';
    }
    if (e.cancelable) e.preventDefault();
    sh.dy = Math.max(0, dy);
    sh.s.style.transform = 'translateY(' + sh.dy + 'px)';
  }, {passive: false});
  const shEnd = cancel => {
    if (!sh) return;
    const {s, dy, t0, on} = sh; sh = null;
    if (!on) return;
    const clear = () => { s.style.transition = ''; s.style.transform = ''; };
    if (!cancel && (dy > 110 || (dy > 40 && dy / Math.max(1, performance.now() - t0) > .5))) {
      s.style.transition = 'transform .2s ease-in'; s.style.transform = 'translateY(100%)';
      setTimeout(() => { s.dispatchEvent(new CustomEvent('pa:close')); clear(); }, 200);
      PNApp.buzz();
    } else {
      s.style.transition = 'transform .22s cubic-bezier(.2,.8,.2,1)'; s.style.transform = '';
      setTimeout(clear, 240);
    }
  };
  addEventListener('touchend', () => shEnd(false));
  addEventListener('touchcancel', () => shEnd(true));

  // «Нет сети»: открыли сохранённую копию без сети — так и пишем; сеть пропала на открытом экране — просто «Нет сети».
  const off = $('.pa-off', pa);
  if (off) {
    const nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    const copy = !!(nav && nav.serverTiming && nav.serverTiming.some(t => t.name === 'pn-copy'));   // сервис-воркер отдал копию: сервер недоступен
    let t = 0;
    const show = () => { off.hidden = false; clearTimeout(t); t = setTimeout(() => { off.hidden = true; }, 6000); };   // не закрывает экран надолго
    if (navigator.onLine === false || copy) show();
    addEventListener('offline', () => { off.textContent = 'Нет сети'; show(); });
    addEventListener('online', () => { clearTimeout(t); off.hidden = true; });
  }
})();
