// Личный кабинет: запросы к /api/me с CSRF, выход, вход (Telegram-бот или код). Без сборщика; встроенных скриптов нет (CSP).
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const csrf = () => document.body.dataset.csrf || '';

  // Запрос к API кабинета. Ответ — JSON + status; без сети — понятная ошибка.
  const api = async (path, opts = {}) => {
    const o = {method: opts.method || 'GET', credentials: 'same-origin', headers: {Accept: 'application/json'}};
    if (opts.body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(opts.body); }
    if (o.method !== 'GET') o.headers['X-CSRF'] = csrf();
    try {
      const r = await fetch('/api/me/' + path, o);
      const j = await r.json().catch(() => ({}));
      return Object.assign({status: r.status}, j);
    } catch (e) {
      return {ok: false, error: 'network', message: 'Нет связи. Проверьте интернет и попробуйте ещё раз'};
    }
  };
  window.kb = {api, $};

  // Приложение для iPhone (Capacitor): сайт открыт внутри приложения, мост window.Capacitor внедрён в страницу.
  // Плагины зовём напрямую через мост (@capacitor/core на сайте не подключён): nativePromise и addListener.
  const cap = window.Capacitor;
  const native = !!(cap && typeof cap.isNativePlatform === 'function' && cap.isNativePlatform());
  const plugin = name => native && (cap.PluginHeaders || []).some(h => h.name === name);
  const call = (p, m, o) => cap.nativePromise(p, m, o || {});
  const APNS = 'pn_apns';

  // Push этого браузера (и токен APNs этого iPhone) снимается при выходе — уведомления не придут на чужой телефон.
  // tellServer = false — после удаления аккаунта (сервер подписки уже удалил).
  const dropPush = async (tellServer = true) => {
    try {
      if (native) {
        let t = null;
        try { t = localStorage.getItem(APNS); localStorage.removeItem(APNS); } catch (x) {}
        if (t && tellServer) await api('devices/remove', {method: 'POST', body: {token: t}});
      }
      const reg = 'serviceWorker' in navigator && await navigator.serviceWorker.getRegistration();
      const sub = reg && reg.pushManager && await reg.pushManager.getSubscription();
      if (!sub) return;
      if (tellServer) await api('push/unsubscribe', {method: 'POST', body: {endpoint: sub.endpoint}});
      await sub.unsubscribe();
    } catch (x) {}
  };

  // Копии экранов для работы без сети (сервис-воркер, pn-pages) — личные: при выходе и удалении аккаунта стираем.
  const dropPages = async () => { try { if (window.caches) await caches.delete('pn-pages'); } catch (x) {} };
  // Экран входа: сессия кончилась или выход был на другом устройстве — личные копии кабинета на этом телефоне больше не нужны.
  if (location.pathname === '/kabinet/vhod/' && window.caches) caches.open('pn-pages').then(c => c.keys().then(ks =>
    Promise.all(ks.filter(r => new URL(r.url).pathname.startsWith('/kabinet/')).map(r => c.delete(r))))).catch(() => {});
  // Выход (во всех разделах кабинета).
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-logout]');
    if (!b) return;
    b.disabled = true;
    await dropPush();
    await api('logout', {method: 'POST', body: {all: b.dataset.kbLogout === 'all' ? 1 : 0}});
    try { localStorage.removeItem('pn_fav'); localStorage.removeItem('pn_fav_merged'); localStorage.removeItem('pn_hfav'); localStorage.removeItem('pn_hfav_merged'); } catch (x) {}   // общий телефон: избранное не перейдёт следующему
    await dropPages();
    location.href = '/kabinet/vhod/';
  });

  // Избранное: «Убрать» — на сервере и в списке сайта на этом устройстве.
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-unfav]');
    if (!b) return;
    b.disabled = true;
    const id = +b.dataset.kbUnfav, r = await api('favorites', {method: 'POST', body: {id, on: 0}});
    if (!r.ok) { b.disabled = false; return; }
    try { localStorage.setItem('pn_fav', JSON.stringify(r.ids)); } catch (x) {}
    const card = b.closest('[data-kb-fav]');
    if (card) card.remove();
    if (!document.querySelector('[data-kb-fav]')) location.reload();          // список опустел — показать подсказку
  });
  // Чат с менеджером (/kabinet/chat/, app/chat.php): отправка; ответы — опросом раз в 8 с, пока страница на экране (и сразу при возвращении).
  const chat = $('[data-kb-chat]');
  if (chat) {
    const list = $('[data-kb-chat-l]', chat), form = $('[data-kb-chat-f]', chat), er = $('.kb-err', form), empty = $('[data-kb-chat-empty]', chat);
    const seen = new Set([...list.children].map(li => +li.dataset.id));
    let last = +(chat.dataset.last || 0), busy = false;
    const add = m => {
      if (seen.has(m.id)) return;
      seen.add(m.id); last = Math.max(last, m.id);
      const li = document.createElement('li');
      li.className = 'kb-msg' + (m.author === 'client' ? ' kb-msg-me' : ''); li.dataset.id = m.id;
      if (m.author !== 'client') { const w = document.createElement('b'); w.textContent = m.who; li.append(w); }
      const p = document.createElement('p'); p.textContent = m.text;
      const t = document.createElement('small'); t.textContent = m.time;
      li.append(p, t); list.append(li);
      if (empty) empty.hidden = true;
    };
    const down = () => { const l = list.lastElementChild; if (l) l.scrollIntoView({block: 'nearest'}); };
    const poll = async () => {
      if (busy || document.hidden) return;
      busy = true;
      const r = await api('chat?after=' + last);
      busy = false;
      if (r.ok && r.items.length) { r.items.forEach(add); down(); }
    };
    setInterval(poll, 8000);
    document.addEventListener('visibilitychange', poll);
    if (list.lastElementChild) list.lastElementChild.scrollIntoView({block: 'end'});
    const ta = form.elements.text, go = $('button[type=submit]', form);
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const v = ta.value.trim();
      if (!v || go.disabled) return;
      go.disabled = true; er.hidden = true;
      const r = await api('chat', {method: 'POST', body: {text: v}});
      go.disabled = false;
      if (r.ok) { add(r.item); ta.value = ''; down(); }
      else { er.textContent = r.message || 'Не получилось — попробуйте ещё раз'; er.hidden = false; }
    });
    // На компьютере Enter — отправить, Shift+Enter — новая строка; на телефоне Enter — новая строка.
    ta.addEventListener('keydown', e => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer: fine)').matches) { e.preventDefault(); form.requestSubmit(); }
    });
  }
  // Поиск с оповещениями (app/searches.php). Гость нажал в каталоге «Следить за новыми» → вошёл → сохраняем поиск (если нажал не позже часа назад).
  if (document.body.classList.contains('kb-in')) {
    let p = null;
    try { p = JSON.parse(localStorage.getItem('pn_watch_pending') || 'null'); localStorage.removeItem('pn_watch_pending'); } catch (x) {}
    if (p && Date.now() - (+p.t || 0) < 3600e3)
      api('searches', {method: 'POST', body: {path: String(p.path || ''), query: String(p.query || '')}}).then(r => {
        if (r.ok && document.querySelector('[data-kb-srch-box]')) location.reload();   // в «Избранном» — показать в списке
      });
  }
  // «Не следить» — удалить поиск; список опустел — показать подсказку.
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-unwatch]');
    if (!b) return;
    b.disabled = true;
    const r = await api('searches/' + b.dataset.kbUnwatch + '/delete', {method: 'POST', body: {}});
    if (!r.ok) { b.disabled = false; return; }
    const li = b.closest('[data-kb-srch]');
    if (li) li.remove();
    if (!document.querySelector('[data-kb-srch]')) location.reload();
  });
  // Гость (приложение до входа): избранное живёт на телефоне (pn_fav), страница получает его в ?ids= (новые — первыми).
  const favRead = () => { try { const v = JSON.parse(localStorage.getItem('pn_fav') || '[]'); return Array.isArray(v) ? v.map(Number).filter(n => n > 0) : []; } catch (x) { return []; } };
  // проекты домов — pn_hfav (адреса проектов), в ссылке — h=
  const hfavRead = () => { try { const v = JSON.parse(localStorage.getItem('pn_hfav') || '[]'); return Array.isArray(v) ? v.filter(s => typeof s === 'string' && /^[a-z0-9-]{1,60}$/.test(s)) : []; } catch (x) { return []; } };
  const favUrl = (ids, hs = hfavRead().reverse()) => {
    const q = [ids.length ? 'ids=' + ids.slice(0, 100).join(',') : '', hs.length ? 'h=' + hs.slice(0, 30).join(',') : ''].filter(Boolean).join('&');
    return '/kabinet/izbrannoe/' + (q ? '?' + q : '');
  };
  // Клиент впервые открыл «Избранное» с этого устройства: отмеченное до входа — в аккаунт (на страницах сайта это делает kbsync.js).
  if (document.body.classList.contains('kb-in') && location.pathname === '/kabinet/izbrannoe/' && (favRead().length || hfavRead().length)) (async () => {
    const me = await api('me'); if (!me.ok) return;
    const body = {}, id = String(me.id);
    if (favRead().length && localStorage.getItem('pn_fav_merged') !== id) body.ids = favRead();
    if (hfavRead().length && localStorage.getItem('pn_hfav_merged') !== id) body.houses = hfavRead();
    if (!body.ids && !body.houses) return;
    const r = await api('favorites/merge', {method: 'POST', body}); if (!r.ok) return;
    try {
      if (body.ids) { localStorage.setItem('pn_fav_merged', id); localStorage.setItem('pn_fav', JSON.stringify(r.ids)); }
      if (body.houses) { localStorage.setItem('pn_hfav_merged', id); localStorage.setItem('pn_hfav', JSON.stringify((r.houses || []).slice().reverse())); }
    } catch (x) {}
    location.reload();
  })();
  if (!document.body.classList.contains('kb-in') && location.pathname === '/kabinet/izbrannoe/') {
    const want = favUrl(favRead().reverse());
    if (want !== location.pathname + location.search) location.replace(want);
  }
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-kb-unfav-local]');
    if (!b) return;
    const id = +b.dataset.kbUnfavLocal, left = favRead().filter(x => x !== id);
    try { localStorage.setItem('pn_fav', JSON.stringify(left)); } catch (x) {}
    b.closest('[data-kb-fav]')?.remove();
    if (!document.querySelector('[data-kb-fav]')) location.replace(favUrl(left.reverse()));   // блок опустел — заново (заголовки, подсказка)
    else history.replaceState(null, '', favUrl(left.reverse()));
  });
  // Проект дома: «убрать» — у гостя только на телефоне (pn_hfav), у клиента — на сервере и на этом устройстве.
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-unhfav-local], [data-kb-unhfav]');
    if (!b) return;
    const local = b.hasAttribute('data-kb-unhfav-local'), slug = local ? b.dataset.kbUnhfavLocal : b.dataset.kbUnhfav;
    let left = hfavRead().filter(x => x !== slug);
    if (!local) {
      b.disabled = true;
      const r = await api('favorites', {method: 'POST', body: {house: slug, on: 0}});
      if (!r.ok) { b.disabled = false; return; }
      left = (r.houses || []).slice().reverse();                                  // сервер — новые первыми, на устройстве — по порядку добавления
    }
    try { localStorage.setItem('pn_hfav', JSON.stringify(left)); } catch (x) {}
    b.closest('[data-kb-hfav]')?.remove();
    const url = local ? favUrl(favRead().reverse(), left.slice().reverse()) : location.pathname;
    if (!document.querySelector('[data-kb-hfav]')) location.replace(url);
    else if (local) history.replaceState(null, '', url);
  });
  // «Избранное»: карточка «Сравнение», если на этом телефоне есть квартиры в сравнении (pn_cmp — shell.js).
  const cmpCard = document.querySelector('[data-kb-cmp]');
  if (cmpCard) {
    let n = 0; try { const v = JSON.parse(localStorage.getItem('pn_cmp') || '[]'); n = Array.isArray(v) ? v.length : 0; } catch (x) {}
    const w = n % 10 === 1 && n % 100 !== 11 ? 'квартира' : n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 10 || n % 100 >= 20) ? 'квартиры' : 'квартир';
    if (n) { cmpCard.querySelector('[data-kb-cmp-n]').textContent = ` · ${n} ${w}`; cmpCard.hidden = false; }
  }
  // Гостевая Главная: в каталог — без пустых полей (?t=&r=&pmax=); после «назад» поля снова доступны.
  const gs = $('[data-kb-gsearch]');
  if (gs) {
    gs.addEventListener('submit', () => { for (const el of gs.elements) if (el.name && el.value.trim() === '') el.disabled = true; });
    addEventListener('pageshow', () => { for (const el of gs.elements) el.disabled = false; });
  }
  // Сделка: подтверждение акта (время записывается на сервере).
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-act]');
    if (!b || !confirm('Подтвердить акт? Подтверждение записывается с датой и временем.')) return;
    b.disabled = true;
    const r = await api('acts/' + b.dataset.kbAct + '/confirm', {method: 'POST', body: {}});
    if (r.ok || r.error === 'already') location.reload();
    else { b.disabled = false; alert(r.message || 'Не получилось — попробуйте ещё раз'); }
  });
  // Отзыв по завершённой сделке (/kabinet/sdelka/<id>/otzyv/, app/reviews.php).
  document.addEventListener('submit', async e => {
    const f = e.target.closest('[data-kb-review]'); if (!f) return;
    e.preventDefault();
    const er = f.querySelector('.kb-err'), b = f.querySelector('button[type=submit]');
    b.disabled = true; er.hidden = true;
    const r = await api('deals/' + f.dataset.kbReview + '/review', {method: 'POST', body: {
      rating: +((f.querySelector('[name=rating]:checked') || {}).value || 0), text: f.elements.text.value, name: f.elements.name.value, publish: f.elements.publish.checked ? 1 : 0}});
    if (r.ok || r.error === 'already') { location.reload(); return; }
    b.disabled = false; er.textContent = r.message || 'Не получилось — попробуйте ещё раз'; er.hidden = false;
  });
  // Записи: отмена будущей записи.
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-cancel]');
    if (!b || !confirm('Отменить запись на просмотр? Менеджер получит сообщение.')) return;
    b.disabled = true;
    const r = await api('viewings/' + b.dataset.kbCancel + '/cancel', {method: 'POST', body: {}});
    if (r.ok) location.reload(); else b.disabled = false;
  });
  // «Главная» приложения: «Вы смотрели» — квартиры, открытые на этом устройстве (pn_seen пишет page.js), карточки — с сервера (pn_kb_seen_part).
  const seenSec = $('[data-kb-seen]');
  if (seenSec) {
    let ids = [];
    try { ids = (JSON.parse(localStorage.getItem('pn_seen') || '[]') || []).map(Number).filter(i => i > 0).slice(0, 8); } catch (x) { /* без хранилища — без ленты */ }
    if (ids.length) fetch('/kabinet/smotreli/?ids=' + ids.join(','), {credentials: 'same-origin'}).then(r => (r.ok ? r.text() : '')).then(h => {
      if (!h.trim()) return;
      $('[data-kb-seen-l]', seenSec).innerHTML = h; seenSec.hidden = false;                // разметка — с сервера, уже экранирована
    }).catch(() => {});
  }
  // Записи: «Перенести» — день и время суток словами; точное время менеджер подтверждает заново.
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-kb-move]');
    if (b) {
      const f = $('[data-kb-move-f="' + b.dataset.kbMove + '"]'); if (!f) return;
      f.hidden = !f.hidden; b.setAttribute('aria-expanded', String(!f.hidden));
      if (!f.hidden) { const c = $('[role=radio]', f); if (c) c.focus(); }
      return;
    }
    const x = e.target.closest('[data-kb-move-x]');
    if (x) { const f = x.closest('[data-kb-move-f]'); f.hidden = true; const t = $('[data-kb-move="' + f.dataset.kbMoveF + '"]'); if (t) { t.setAttribute('aria-expanded', 'false'); t.focus(); } return; }
    const r = e.target.closest('[data-kb-move-f] [role=radio]');
    if (r) {
      const g = r.parentElement, f = r.closest('[data-kb-move-f]');
      g.querySelectorAll('[role=radio]').forEach(o => o.setAttribute('aria-checked', String(o === r)));
      if (r.hasAttribute('data-day')) { const d = $('.kb-move-date', f); d.hidden = r.textContent !== 'Другой день'; if (!d.hidden) { d.min = new Date().toISOString().slice(0, 10); d.focus(); } }
    }
  });
  document.addEventListener('submit', async e => {
    const f = e.target.closest('[data-kb-move-f]'); if (!f) return;
    e.preventDefault();
    const er = $('.kb-err', f), go = $('button[type=submit]', f);
    const day = ($('[data-day][aria-checked="true"]', f) || {}).textContent || '', part = ($('[data-part][aria-checked="true"]', f) || {}).textContent || '';
    const dv = $('.kb-move-date', f).value;
    const d = day === 'Другой день' ? (dv ? dv.split('-').reverse().slice(0, 2).join('.') : '') : day;
    if (!d) { er.textContent = 'Выберите день'; er.hidden = false; $('[data-day]', f).focus(); return; }
    go.disabled = true; er.hidden = true;
    const r = await api('viewings/' + f.dataset.kbMoveF + '/move', {method: 'POST', body: {slot: d + (part ? ', ' + part.toLowerCase() : '')}});
    if (r.ok) { location.reload(); return; }
    go.disabled = false; er.textContent = r.message || 'Не получилось — позвоните менеджеру'; er.hidden = false;
  });

  // ---- Приложение на телефон: установка (Android — системное окно, iPhone — подсказка) и push на этом устройстве ----
  const app = $('[data-kb-app]');
  if (app) {
    const P = window.PNPWA || {}, vapid = document.body.dataset.vapid || '';
    const inst = $('[data-kb-install]', app), ios = $('[data-kb-ios]', app), push = $('[data-kb-push]', app), msg = $('[data-kb-push-msg]', app);
    const standalone = () => native || document.documentElement.classList.contains('pn-app') || matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;   // в приложении (PWA, TWA, iPhone) — уже установлено
    const sync = () => { app.hidden = [inst, ios, push, msg].every(el => el.hidden); };    // нечего предложить — карточки нет
    const say = t => { msg.textContent = t; msg.hidden = false; sync(); };
    const installable = () => { inst.hidden = standalone() || !(window.PNPWA && window.PNPWA.prompt); sync(); };
    document.addEventListener('pn:installable', installable);
    document.addEventListener('pn:installed', () => { inst.hidden = true; ios.hidden = true; sync(); });
    inst.addEventListener('click', async () => {
      const p = window.PNPWA && window.PNPWA.prompt;
      if (!p) return;
      window.PNPWA.prompt = null; inst.hidden = true; sync();                             // окно установки показывается один раз
      p.prompt();
      try { await p.userChoice; } catch (x) {}
    });
    ios.hidden = !(P.ios && !standalone());
    installable();
    // Ключ VAPID (base64url) → байты для applicationServerKey.
    const key = s => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), c => c.charCodeAt(0));
    if (plugin('PushNotifications')) {                                       // приложение для iPhone: разрешение iOS и APNs
      call('PushNotifications', 'checkPermissions').then(p => {
        if (p && p.receive !== 'granted' && p.receive !== 'denied') { push.hidden = false; sync(); }
      }).catch(() => {});
      push.addEventListener('click', async () => {
        push.disabled = true;
        try {
          const p = await call('PushNotifications', 'requestPermissions');
          push.hidden = true;
          if (!p || p.receive !== 'granted') { say('Уведомления не разрешены. Включить их можно в настройках iPhone: «Платформа» → «Уведомления».'); return; }
          await call('PushNotifications', 'register');                       // токен придёт в слушатель registration ниже
          say('Готово: уведомления будут приходить на этот телефон.');
        } catch (x) { push.disabled = false; say('Не получилось включить уведомления — попробуйте ещё раз.'); }
      });
    } else if (vapid && 'PushManager' in window && 'Notification' in window && 'serviceWorker' in navigator) {   // iPhone — только в установленном приложении
      navigator.serviceWorker.ready.then(reg => reg.pushManager.getSubscription()).then(sub => {
        if (sub) api('push/subscribe', {method: 'POST', body: {endpoint: sub.endpoint}});            // уже включено — сервер помнит, чей это телефон
        else if (Notification.permission !== 'denied') { push.hidden = false; sync(); }
      }).catch(() => {});
      push.addEventListener('click', async () => {
        push.disabled = true;
        try {
          if (await Notification.requestPermission() !== 'granted') {
            push.hidden = true; say('Уведомления не разрешены. Включить их можно в настройках браузера для этого сайта.'); return;
          }
          const reg = await navigator.serviceWorker.ready;
          const sub = await reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: key(vapid)});
          const r = await api('push/subscribe', {method: 'POST', body: {endpoint: sub.endpoint}});
          push.hidden = true;
          if (!r.ok) { await sub.unsubscribe().catch(() => {}); say(r.message || 'Не получилось включить уведомления.'); return; }
          say('Готово: уведомления будут приходить на этот телефон.');
        } catch (x) { push.disabled = false; say('Не получилось включить уведомления — попробуйте ещё раз.'); }
      });
    }
  }

  // ---- Приложение для iPhone: токен APNs, переход по уведомлению, вход по Face ID ----
  if (native && csrf()) {                                                    // только в кабинете после входа
    if (plugin('PushNotifications')) {
      cap.addListener('PushNotifications', 'registration', async t => {        // токен этого iPhone → на сервер
        if (!t || !t.value) return;
        const r = await api('devices', {method: 'POST', body: {platform: 'ios', token: t.value}});
        if (r.ok) { try { localStorage.setItem(APNS, t.value); } catch (x) {} }
      });
      cap.addListener('PushNotifications', 'pushNotificationActionPerformed', a => {   // нажали на уведомление — открыть его ссылку
        const link = a && a.notification && a.notification.data && a.notification.data.link;
        if (typeof link === 'string' && link.startsWith('/') && !link.startsWith('//')) location.href = link;
      });
      call('PushNotifications', 'checkPermissions').then(p => { if (p && p.receive === 'granted') call('PushNotifications', 'register'); }).catch(() => {});
    }
    // Face ID: при первом открытии и после 5 минут в фоне. В профиле выключается (хранится на этом телефоне).
    if (plugin('NativeBiometric')) {
      const FACE = 'pn_faceid', BG = 'pn_bg_at', OK = 'pn_unlocked', AFTER = 5 * 60 * 1000;
      const get = (st, k) => { try { return st.getItem(k); } catch (x) { return null; } };
      const put = (st, k, v) => { try { v === null ? st.removeItem(k) : st.setItem(k, v); } catch (x) {} };
      const faceOn = () => get(localStorage, FACE) !== '0';
      const unlock = async () => {
        try {
          await call('NativeBiometric', 'verifyIdentity', {reason: 'Вход в личный кабинет', title: 'Платформа недвижимости'});
          put(sessionStorage, OK, '1');
          const el = $('.kb-lock'); if (el) el.hidden = true;
        } catch (x) { /* замок остаётся: «Войти по Face ID» ещё раз или «Выйти» */ }
      };
      const lock = () => {
        let el = $('.kb-lock');
        if (!el) {
          el = document.createElement('div');
          el.className = 'kb-lock';
          el.innerHTML = '<div class="kb-lock-in" role="dialog" aria-modal="true" aria-labelledby="kb-lock-h">'
            + '<svg viewBox="0 0 76 72" aria-hidden="true"><use href="#mark"/></svg><h2 id="kb-lock-h">Личный кабинет</h2>'
            + '<p>Подтвердите вход по Face ID.</p><button class="kb-btn" type="button" data-kb-unlock>Войти по Face ID</button>'
            + '<button class="kb-link" type="button" data-kb-logout>Выйти</button></div>';
          document.body.append(el);
          el.querySelector('[data-kb-unlock]').addEventListener('click', unlock);
        }
        el.hidden = false;
        unlock();
      };
      call('NativeBiometric', 'isAvailable').then(r => {
        if (!r || !r.isAvailable) return;
        const tg = $('[data-kb-faceid]');
        if (tg) {
          tg.closest('[data-kb-faceid-row]').hidden = false;
          tg.checked = faceOn();
          tg.addEventListener('change', () => { put(localStorage, FACE, tg.checked ? '1' : '0'); if (tg.checked) put(sessionStorage, OK, '1'); });
        }
        if (faceOn() && !get(sessionStorage, OK)) lock();
        document.addEventListener('visibilitychange', () => {
          if (document.hidden) { put(localStorage, BG, String(Date.now())); return; }
          const t = +get(localStorage, BG) || 0;
          if (faceOn() && t && Date.now() - t > AFTER) { put(sessionStorage, OK, null); lock(); }
        });
      }).catch(() => {});
    }
  }

  // ---- Профиль: имя, каналы уведомлений, подключение Telegram, удаление аккаунта ----
  const prof = $('[data-kb-profile]');
  if (prof) prof.addEventListener('submit', async e => {
    e.preventDefault();
    const btn = $('button[type=submit]', prof), out = $('[data-kb-saved]', prof);
    btn.disabled = true; out.textContent = '';
    const r = await api('profile', {method: 'POST', body: {name: prof.elements.name.value}});
    btn.disabled = false;
    if (r.ok) { prof.elements.name.value = r.name; out.textContent = 'Сохранено'; }
    else out.textContent = r.message || 'Не получилось — попробуйте ещё раз';
  });
  document.addEventListener('change', async e => {
    const t = e.target.closest('[data-kb-pref]');
    if (!t) return;
    t.disabled = true;
    const r = await api('profile', {method: 'POST', body: {[t.dataset.kbPref]: t.checked ? 1 : 0}});
    t.disabled = false;
    if (!r.ok) {
      t.checked = !t.checked;
      const m = $('[data-kb-pref-msg]');
      if (m) m.textContent = r.message || 'Не сохранилось — попробуйте ещё раз';
    }
  });
  // Подключить Telegram: ссылка на бота, как при входе; вернулись из Telegram — обновить страницу.
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-kb-tgconnect]');                        // не data-kb-tglink: так называется ссылка «Открыть Telegram» на странице входа
    if (!b) return;
    b.disabled = true;
    const r = await api('tg/link', {method: 'POST', body: {}});
    b.disabled = false;
    if (!r.ok) { alert(r.message || 'Не получилось — попробуйте позже'); return; }
    const back = () => { if (!document.hidden) { document.removeEventListener('visibilitychange', back); location.reload(); } };
    document.addEventListener('visibilitychange', back);
    location.href = r.link;
  });
  // Удаление: два шага. Действующая сделка — сервер не удаляет, а передаёт просьбу менеджеру (показываем объяснение).
  const delBox = $('[data-kb-delbox]');
  if (delBox) {
    const msg = $('[data-kb-del-msg]', delBox);
    const step = n => delBox.querySelectorAll('[data-kb-del-step]').forEach(el => { el.hidden = el.dataset.kbDelStep !== String(n); });
    delBox.addEventListener('click', async e => {
      if (e.target.closest('[data-kb-del]')) { msg.hidden = true; step(2); return; }
      if (e.target.closest('[data-kb-del-no]')) { step(1); return; }
      const yes = e.target.closest('[data-kb-del-yes]');
      if (!yes) return;
      yes.disabled = true;
      const r = await api('account/delete', {method: 'POST', body: {}});
      yes.disabled = false;
      if (r.ok && r.result === 'deleted') {
        try { localStorage.removeItem('pn_fav'); localStorage.removeItem('pn_fav_merged'); localStorage.removeItem('pn_hfav'); localStorage.removeItem('pn_hfav_merged'); } catch (x) {}
        await dropPush(false);
        await dropPages();
        location.href = '/kabinet/vhod/?deleted=1';
        return;
      }
      step(r.ok ? 0 : 1);                                                       // просьба отправлена — кнопок больше не нужно
      msg.textContent = r.message || 'Не получилось — попробуйте ещё раз';
      msg.hidden = false;
    });
  }

  // ---- Страница входа ----
  const login = $('[data-kb-login]');
  if (!login) return;
  const wait = $('[data-kb-wait]'), codeF = $('[data-kb-code]'), help = $('[data-kb-help]');
  const phoneI = login.elements.phone, consentI = login.elements.consent;
  const next = login.dataset.next || '/kabinet/';
  const POLL = 2000, LIFE = 10 * 60 * 1000, HELP_AFTER = 6000;
  let token = '', timer = 0, started = 0, helpTimer = 0;

  // Маска +7 (XXX) XXX-XX-XX; при стирании не мешаем.
  const mask = v => {
    let d = v.replace(/\D/g, '');
    if (!d) return '';
    if (d[0] === '8') d = '7' + d.slice(1); else if (d[0] !== '7') d = '7' + d;
    const p = d.slice(1, 11);
    if (!p) return '';
    let s = '+7 (' + p.slice(0, 3);
    if (p.length > 3) s += ') ' + p.slice(3, 6);
    if (p.length > 6) s += '-' + p.slice(6, 8);
    if (p.length > 8) s += '-' + p.slice(8, 10);
    return s;
  };
  phoneI.addEventListener('input', e => { if (!(e.inputType || '').startsWith('delete')) phoneI.value = mask(phoneI.value); });
  phoneI.addEventListener('blur', () => { phoneI.value = mask(phoneI.value); });

  // Ошибка: текст (role=alert) + поле помечено aria-invalid и описано этим текстом, фокус — на поле. Без поля фокус остаётся на кнопке:
  // кнопку на время запроса выключали, и фокус уходил в начало страницы (диктор терял место).
  const err = (form, msg, field) => {
    const p = $('.kb-err', form); p.textContent = msg || ''; p.hidden = !msg; if (!p.id) p.id = 'kbErr' + Math.random().toString(36).slice(2, 8);
    form.querySelectorAll('[aria-invalid]').forEach(x => { x.removeAttribute('aria-invalid'); x.removeAttribute('aria-describedby'); });
    if (msg && field) { field.setAttribute('aria-invalid', 'true'); field.setAttribute('aria-describedby', p.id); field.focus(); }
  };
  const status = (text, done) => {
    const s = $('[data-kb-status]');
    s.lastChild.nodeValue = text;
    s.classList.toggle('is-stop', !!done);
  };
  const stop = () => { clearInterval(timer); timer = 0; clearTimeout(helpTimer); };
  const go = () => location.replace(next);
  const showCode = hint => {
    if (hint) $('[data-kb-codehint]').textContent = hint;
    codeF.hidden = false;
    codeF.elements.code.focus();
  };

  const poll = async () => {
    if (!token) return;
    if (Date.now() - started > LIFE) { stop(); status('Ссылка устарела — нажмите «Изменить номер» и начните заново', true); return; }
    const r = await api('login/status?t=' + encodeURIComponent(token));
    if (r.state === 'ok') { stop(); status('Готово, входим…', true); go(); }
    else if (r.state === 'code') {                                              // номер подтверждён — бот прислал код
      stop(); status('Номер подтверждён — код в Telegram', true);
      $('.kb-steps', wait).hidden = $('[data-kb-tglink]').hidden = true;     // шаги пройдены — главное теперь поле кода
      $('[data-kb-sendcode]').hidden = false;
      showCode('Бот прислал код в Telegram — введите его здесь.');
    }
    else if (r.state === 'expired' || r.state === 'unknown') { stop(); status('Ссылка устарела — нажмите «Изменить номер» и начните заново', true); }
  };
  // Вернулись из Telegram (особенно на iPhone, где страница «засыпает») — сразу проверить.
  document.addEventListener('visibilitychange', () => { if (!document.hidden && timer) poll(); });

  login.addEventListener('submit', async e => {
    e.preventDefault();
    err(login, '');
    const btn = $('button[type=submit]', login);
    btn.disabled = true;
    const r = await api('login/start', {method: 'POST', body: {phone: phoneI.value, consent: consentI.checked ? 1 : 0}});
    btn.disabled = false;
    if (!r.ok) {
      const fld = r.error === 'phone' ? phoneI : r.error === 'consent' ? consentI : null;
      err(login, r.message || 'Не получилось — попробуйте ещё раз', fld); if (!fld) btn.focus();
      if (r.error === 'bot' || r.error === 'rate' || r.error === 'network') help.hidden = false;
      return;
    }
    token = r.token; started = Date.now();
    $('[data-kb-tglink]').href = r.link;
    login.hidden = true; wait.hidden = false;
    status('Ждём подтверждения…');
    $('[data-kb-sendcode]').hidden = false;                                    // сервер не говорит, знает ли бот номер: кнопка — всем
    timer = setInterval(poll, POLL);
    helpTimer = setTimeout(() => {                                             // Telegram не открывается — позвонить менеджеру и ввести его код здесь же
      help.hidden = false;
      if (codeF.hidden) showCode('Менеджер продиктовал код? Введите его здесь.');
    }, HELP_AFTER);
  });

  $('[data-kb-restart]').addEventListener('click', () => {
    stop(); token = '';
    wait.hidden = true; codeF.hidden = true; login.hidden = false;
    $('.kb-steps', wait).hidden = $('[data-kb-tglink]').hidden = false;
    phoneI.focus();
  });
  login.querySelector('[data-kb-havecode]').addEventListener('click', () => {
    err(login, '');
    if (!phoneI.value) { err(login, 'Сначала введите номер телефона', phoneI); return; }
    showCode('Введите код, который продиктовал менеджер.');
  });
  $('[data-kb-sendcode]').addEventListener('click', async e => {
    e.target.disabled = true;
    const r = await api('login/send-code', {method: 'POST', body: {phone: phoneI.value}});
    e.target.disabled = false;
    if (r.ok) showCode('Код отправлен в Telegram — введите его здесь.');
    else err(codeF, r.message);
  });
  codeF.elements.code.addEventListener('input', () => { codeF.elements.code.value = codeF.elements.code.value.replace(/\D/g, '').slice(0, 6); });
  codeF.addEventListener('submit', async e => {
    e.preventDefault();
    err(codeF, '');
    const btn = $('button[type=submit]', codeF);
    btn.disabled = true;
    const r = await api('login/code', {method: 'POST', body: {phone: phoneI.value, code: codeF.elements.code.value, consent: consentI.checked ? 1 : 0}});
    btn.disabled = false;
    if (r.ok) { stop(); go(); }
    else err(codeF, r.message || 'Не получилось — попробуйте ещё раз', codeF.elements.code);
  });
})();
