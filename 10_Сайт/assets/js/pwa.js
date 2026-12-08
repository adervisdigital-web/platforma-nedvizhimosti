/* PWA: регистрация сервис-воркера (/sw.js, область — весь сайт) и перехват предложения установки.
   Подключается на рабочем сайте и в кабинете; в витрине (DEMO) — нет. Карточка «Приложение на телефон» и «Включить уведомления» — в kabinet.js.
   Кнопки «Установить приложение» на сайте ([data-pn-install]: подвал, меню телефона, блок «Кабинет» на главной) — здесь.
   window.PNPWA: prompt — отложенное системное окно установки (Android: Chrome, Яндекс; ПК: Chrome, Edge, Яндекс), ios — iPhone/iPad,
   standalone — открыто как приложение. */
(function () {
  'use strict';
  var nav = window.navigator, doc = document;
  var P = window.PNPWA = {
    prompt: null,
    installed: false,
    ios: /iphone|ipad|ipod/i.test(nav.userAgent) || (nav.platform === 'MacIntel' && nav.maxTouchPoints > 1),
    standalone: !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || nav.standalone === true
  };
  var android = /android/i.test(nav.userAgent);
  if (P.standalone) doc.documentElement.classList.add('pn-app');
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();                                   // своё окно не показываем сразу — только по кнопке «Установить»
    P.prompt = e;
    doc.dispatchEvent(new Event('pn:installable'));
  });
  window.addEventListener('appinstalled', function () {
    P.prompt = null; P.installed = true;
    doc.dispatchEvent(new Event('pn:installed'));
  });

  // ---- кнопки «Установить приложение»: видны, если установка возможна (окно браузера, iPhone, Android); уже в приложении — нет
  var inApp = function () { return P.standalone || doc.documentElement.classList.contains('pn-app'); };
  var show = function () {
    var on = !inApp() && !P.installed && !!(P.prompt || P.ios || android), b = doc.querySelectorAll('[data-pn-install]');
    for (var i = 0; i < b.length; i++) b[i].hidden = !on;
  };
  // ---- подсказка, когда системного окна установки нет. iPhone: Apple даёт «На экран «Домой»» только в своём меню Safari
  // «Поделиться» — кнопкой с сайта его не вызвать (окно navigator.share — другое, без этого пункта), поэтому шаги нарисованы
  // как в Safari, а в iOS 26 «Поделиться» спрятана за «•••». Встроенные браузеры (Telegram, Instagram, VK…) ставить не дают —
  // «Откройте в Safari» и ссылка. Оформление — assets/css/install.css.
  var ua = nav.userAgent, ipad = /iPad/.test(ua) || (nav.platform === 'MacIntel' && nav.maxTouchPoints > 1);
  var inapp = /Instagram|FBAN|FBAV|FB_IAB|Line\/|VKClient|vkclient|WhatsApp|Telegram|MicroMessenger|OKApp|GSA\//.test(ua)
    || (android && /; wv\)/.test(ua)) || (P.ios && !ipad && !/Safari\//.test(ua));   // на iPhone без «Safari/» — страница внутри чужого приложения
  var variant = function () {
    if (inapp) return 'inapp';
    if (P.ios) return /CriOS|FxiOS|EdgiOS|YaBrowser|OPiOS|OPT\//.test(ua) ? 'ios-browser' : 'ios-safari';
    return 'android';
  };
  var ico = function (d) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + d + '</svg>'; };
  var ST = ' fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"';
  var SHARE = ico('<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 13v6h14v-6"' + ST + '/>');
  var ADD = ico('<rect x="4" y="4" width="16" height="16" rx="4"' + ST + '/><path d="M12 8.5v7M8.5 12h7"' + ST + '/>');
  var COMPASS = ico('<circle cx="12" cy="12" r="8.5"' + ST + '/><path d="m15 9-4.2 1.8L9 15l4.2-1.8z"' + ST + '/>');
  var key = function (inner) { return '<span class="pi-key">' + inner + '</span>'; };
  var row = function (text, right) { return '<span class="pi-row"><span>' + text + '</span>' + right + '</span>'; };
  var body = function (v) {
    if (v === 'ios-safari') return '<ol class="pi-s">' +
      '<li><span>Нажмите «Поделиться» ' + key(SHARE) + (ipad ? ' вверху справа.' : ' на панели Safari внизу экрана.') +
        '<small class="pi-tip">Нет такой кнопки (iOS 26) — нажмите ' + key('<b>•••</b>') + ', затем «Поделиться».</small></span></li>' +
      '<li><span>Пролистайте список вниз и выберите' + row('На экран «Домой»', ADD) + '</span></li>' +
      '<li><span>Оставьте включённым «Открыть как веб-приложение» и нажмите «Добавить».' + row('Открыть как веб-приложение', '<i class="pi-tog"></i>') + '</span></li></ol>' +
      '<p class="pi-done"><img src="/assets/icons/icon-192.png" alt="" width="44" height="44"><span>На экране появится значок <b>«Платформа»</b> — открывайте приложение с него.</span></p>' +
      '<p class="pi-n">Нет пункта «На экран «Домой»»? Сайт открыт во встроенном браузере — откройте его в Safari.</p>' +
      (ipad ? '' : '<div class="pi-arrow" aria-hidden="true"><span>Кнопки Safari — внизу экрана</span><i></i></div>');
    if (v === 'ios-browser') return '<ol class="pi-s">' +
      '<li><span>Нажмите «Поделиться» ' + key(SHARE) + ' — в Chrome справа в адресной строке, в других браузерах — в меню.</span></li>' +
      '<li><span>Выберите' + row('На экран «Домой»', ADD) + '</span></li>' +
      '<li><span>Нажмите «Добавить» — значок «Платформы» появится на экране.</span></li></ol>' +
      '<p class="pi-n">Нет такого пункта — откройте сайт в Safari: там он есть всегда.</p>';
    if (v === 'inapp') return '<p class="pi-lead">Сайт открыт внутри приложения (Telegram, Instagram, VK…). Отсюда приложение не установить — откройте сайт в браузере.</p>' +
      '<ol class="pi-s"><li><span>Нажмите ' + key('<b>•••</b>') + ' или значок браузера ' + key(COMPASS) + ' — вверху или внизу экрана.</span></li>' +
      '<li><span>Выберите ' + (P.ios ? '«Открыть в Safari»' : '«Открыть в Chrome» или «Открыть в браузере»') + '.</span></li>' +
      '<li><span>В браузере снова нажмите «Установить приложение».</span></li></ol>' +
      '<div class="pi-copy"><button type="button" data-pi-copy>Скопировать ссылку</button><span role="status" data-pi-copied hidden>Скопировано — вставьте в адресную строку ' + (P.ios ? 'Safari' : 'браузера') + '</span></div>' +
      '<p class="pi-n">Или откройте браузер сами и наберите адрес сайта.</p>';
    return '<ol class="pi-s"><li><span>Откройте меню браузера — «⋮» справа вверху.</span></li>' +
      '<li><span>Выберите «Установить приложение» или «Добавить на главный экран».</span></li><li><span>Подтвердите — значок «Платформы» появится на экране.</span></li></ol>' +
      '<p class="pi-n">Нет такого пункта — меню «⋮» → «Открыть в Chrome», там установка есть.</p>';
  };
  var copy = function (d) {                              // ссылка на сайт — для встроенного браузера: вставить в Safari / Chrome
    var url = location.origin + '/', st = d.querySelector('[data-pi-copied]');
    var done = function () { st.hidden = false; };
    var manual = function () {                           // буфер недоступен — поле со ссылкой, выделенной для «Скопировать»
      var f = d.querySelector('.pi-copy input');
      if (!f) { f = doc.createElement('input'); f.readOnly = true; f.value = url; f.setAttribute('aria-label', 'Ссылка на сайт'); d.querySelector('.pi-copy').appendChild(f); }
      f.focus(); f.select();
      try { if (doc.execCommand('copy')) done(); } catch (x) { /* остаётся выделенной */ }
    };
    if (nav.clipboard && nav.clipboard.writeText) nav.clipboard.writeText(url).then(done, manual); else manual();
  };
  var help = function () {                              // браузер не даёт окно установки: как добавить на экран вручную
    var d = doc.getElementById('pnInstall');
    if (!d) {
      var v = variant();
      d = doc.createElement('dialog'); d.id = 'pnInstall'; d.className = 'pi'; d.setAttribute('aria-labelledby', 'piT'); d.setAttribute('data-variant', v);
      d.innerHTML = '<div class="pi-h"><h3 id="piT">' + (v === 'inapp' ? 'Откройте в браузере' : 'Установить приложение') + '</h3>' +
        '<button type="button" class="pi-x" aria-label="Закрыть">×</button></div>' + body(v);
      doc.body.appendChild(d);
      d.querySelector('.pi-x').addEventListener('click', function () { d.close(); });
      d.addEventListener('click', function (e) { if (e.target === d) d.close(); if (e.target.closest && e.target.closest('[data-pi-copy]')) copy(d); });
    }
    if (d.showModal) d.showModal(); else d.setAttribute('open', '');
  };
  doc.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-pn-install]');
    if (!b) return;
    e.preventDefault();
    var p = P.prompt;
    if (!p) { help(); return; }
    P.prompt = null;                                      // системное окно показывается один раз; браузер может предложить снова позже
    p.prompt();
    Promise.resolve(p.userChoice).then(function (r) { if (r && r.outcome === 'accepted') P.installed = true; show(); }, show);
  });
  doc.addEventListener('pn:installable', show);
  doc.addEventListener('pn:installed', show);
  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', show); else show();

  if (!('serviceWorker' in nav) || !window.isSecureContext) return;
  var reg = function () { nav.serviceWorker.register('/sw.js').catch(function () {}); };
  if (doc.readyState === 'complete') reg(); else window.addEventListener('load', reg);
})();
