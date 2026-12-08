/* Сервис-воркер «Платформы недвижимости», область — весь сайт. Отдаёт PHP по адресу /sw.js (app/pwa.php подставляет значения в {{…}}).
   HTML — всегда из сети. Там, где открыто приложение (метка в pn-meta ставится сообщением из appshell.js), копия открытой
   страницы сайта (и Главной с Избранным кабинета) — в pn-pages, последние 40: без сети открывается копия, нет копии — экран
   «Нет сети». В обычном браузере копий нет, как раньше. Личные копии кабинета живут сутки; ответ кабинета гостю (сессия
   кончилась, «выйти везде») их стирает, выход из кабинета стирает весь pn-pages (kabinet.js).
   Стили, скрипты, иконки и шрифты — из кэша, копия обновляется в фоне. Личное (/api/, файлы сделок, админка) не кэшируется. Push приходит без содержимого: текст берём из /api/me/notifications. */
'use strict';
var VERSION = '{{VERSION}}';
var SHELL = {{SHELL}};
var NO_CACHE = {{NO_CACHE}};
var CACHE = 'pn-' + VERSION;
var PAGES = 'pn-pages', PAGES_MAX = 40;                      // копии страниц — своё имя, обновление оболочки их не стирает
var PAGES_KB = {{PAGES_KB}};                                  // из кабинета копируем только эти экраны, остальное — только сеть
var IMG = 'pn-img', IMG_MAX = 150;                            // фото просмотренных страниц — чтобы копии открывались с картинками
var IMG_RE = /^\/(assets\/img|uploads)\//;
var META = 'pn-meta', APP_KEY = '/__pn_app';                 // метка «на этом устройстве открыто приложение»
var KB_TTL = 24 * 3600 * 1000;                                // личная копия кабинета старше суток не показывается
var FONTS = ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'];
var STATIC = /^\/(assets\/(css|js|icons)\/|favicon\.ico$|manifest\.webmanifest$)/;

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(SHELL); }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {               // старые версии кэша удаляются, открытые страницы переходят на новый воркер
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf('pn-') === 0 && k !== CACHE && k !== PAGES && k !== IMG && k !== META; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('message', function (e) {                // appshell.js в режиме приложения
  if (e.data && e.data.pn === 'app') e.waitUntil(caches.open(META).then(function (c) { return c.put(APP_KEY, new Response('1')); }));
});
function isApp() { return caches.open(META).then(function (c) { return c.match(APP_KEY); }).then(function (m) { return !!m; }); }
function dropKb() {                                           // стереть личные копии кабинета (/kabinet/*)
  return caches.open(PAGES).then(function (c) {
    return c.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return new URL(k.url).pathname.indexOf('/kabinet/') === 0; }).map(function (k) { return c.delete(k); }));
    });
  });
}
function stale(hit) {                                         // личная копия старше суток
  return hit.headers.get('X-PN-Who') === 'client' && !(Date.now() - (+hit.headers.get('X-PN-Saved') || 0) < KB_TTL);
}
function pageKey(u) {                                         // ?src=pwa|twa|ios — метка запуска приложения, в ключ не входит
  var k = new URL(u.href); k.searchParams.delete('src'); k.hash = ''; return k.href;
}
function page(e, u) {
  var key = pageKey(u);
  return fetch(e.request).then(function (res) {
    var guest = res && res.headers.get('X-PN-Who') === 'guest';
    var copy = res && res.ok && res.type === 'basic' && !res.redirected ? res.clone() : null;
    e.waitUntil((guest ? dropKb() : Promise.resolve()).then(function () {   // кабинет ответил гостю — личные копии больше не нужны
      if (!copy) return;
      return isApp().then(function (app) {
        if (!app) return;                                     // обычный браузер: копий нет
        return copy.blob().then(function (b) {
          var h = new Headers(copy.headers); h.set('X-PN-Saved', String(Date.now()));
          return caches.open(PAGES).then(function (c) {
            return c.delete(key).then(function () { return c.put(key, new Response(b, {status: copy.status, statusText: copy.statusText, headers: h})); })   // заново — в конец списка
              .then(function () { return trim(c, PAGES_MAX); });
          });
        });
      });
    }).catch(function () {}));
    return res;
  }).catch(function () {
    return caches.open(PAGES).then(function (c) {
      return c.match(key).then(function (hit) {
        if (hit && stale(hit)) { c.delete(key); return null; }
        return hit;
      });
    }).then(function (hit) {
      if (!hit) return caches.match('/offline.html');
      var h = new Headers(hit.headers); h.set('Server-Timing', 'pn-copy');         // страница узнает, что она — сохранённая копия (appshell.js)
      return hit.blob().then(function (b) { return new Response(b, {status: hit.status, statusText: hit.statusText, headers: h}); });
    });
  });
}
function trim(c, max) {                                       // кэш — в порядке добавления: лишние старые удаляем
  return c.keys().then(function (keys) { return Promise.all(keys.slice(0, Math.max(0, keys.length - max)).map(function (k) { return c.delete(k); })); });
}
function image(e) {                                           // из сети (свежая копия в кэш), без сети — из кэша
  var req = e.request;
  return fetch(req).then(function (res) {
    if (res && res.ok && res.type === 'basic') {
      var copy = res.clone();
      e.waitUntil(isApp().then(function (app) {              // фото для копий — тоже только в приложении
        if (app) return caches.open(IMG).then(function (c) { return c.put(req, copy).then(function () { return trim(c, IMG_MAX); }); });
      }).catch(function () {}));
    }
    return res;
  }).catch(function () { return caches.open(IMG).then(function (c) { return c.match(req); }).then(function (hit) { return hit || Response.error(); }); });
}
function fromCache(req) {                                     // сразу из кэша, в фоне — свежая копия; в кэше нет — из сети
  return caches.open(CACHE).then(function (c) {
    return c.match(req).then(function (hit) {
      var net = fetch(req).then(function (res) {
        if (res && (res.ok || res.type === 'opaque')) c.put(req, res.clone());
        return res;
      });
      if (hit) { net.catch(function () {}); return hit; }
      return net;
    });
  });
}
self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var u = new URL(req.url);
  if (u.origin === self.location.origin) {
    if (NO_CACHE.some(function (p) { return u.pathname.indexOf(p) === 0; })) return;
    if (req.mode === 'navigate') {
      if (u.pathname.indexOf('/kabinet/') === 0 && PAGES_KB.indexOf(u.pathname) < 0) {   // записи, сделки, профиль — только из сети
        e.respondWith(fetch(req).then(function (res) {
          if (res.headers.get('X-PN-Who') === 'guest') e.waitUntil(dropKb().catch(function () {}));   // сессии нет (вход по ссылке) — копии стираем
          return res;
        }).catch(function () { return caches.match('/offline.html'); }));
        return;
      }
      e.respondWith(page(e, u));
      return;
    }
    if (STATIC.test(u.pathname)) e.respondWith(fromCache(req));
    else if (IMG_RE.test(u.pathname)) e.respondWith(image(e));
    return;
  }
  if (FONTS.indexOf(u.origin) >= 0) e.respondWith(fromCache(req));
});

// Push: пробуждение без текста — берём последнее непрочитанное уведомление клиента (cookie кабинета уходят сами).
self.addEventListener('push', function (e) {
  e.waitUntil(fetch('/api/me/notifications?unread=1&limit=1', {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}})
    .then(function (r) { return r.ok ? r.json() : null; })
    .catch(function () { return null; })
    .then(function (d) {
      var n = d && d.items && d.items[0];
      if (d && typeof d.unread === 'number' && self.navigator && self.navigator.setAppBadge)   // число непрочитанных — на значок приложения
        (d.unread ? self.navigator.setAppBadge(d.unread) : self.navigator.clearAppBadge()).catch(function () {});
      return self.registration.showNotification(n ? n.title : 'Платформа недвижимости', {
        body: n ? n.body : 'Новое в личном кабинете',
        tag: n ? 'pn-' + n.id : 'pn',                         // повтор того же уведомления заменяет, а не дублирует
        icon: '/assets/icons/icon-192.png',
        badge: '/assets/icons/badge-96.png',
        lang: 'ru',
        data: {link: n && n.link ? n.link : '/kabinet/uvedomleniya/'}
      });
    }));
});
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var url = new URL((e.notification.data && e.notification.data.link) || '/kabinet/', self.location.origin);
  if (url.origin !== self.location.origin) url = new URL('/kabinet/', self.location.origin);
  e.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(function (list) {
    for (var i = 0; i < list.length; i++) if (list[i].url === url.href && 'focus' in list[i]) return list[i].focus();
    return self.clients.openWindow(url.href);
  }));
});
