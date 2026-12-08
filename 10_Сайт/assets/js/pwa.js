/* PWA: регистрация сервис-воркера (/sw.js, область — весь сайт) и перехват предложения установки.
   Подключается на рабочем сайте и в кабинете; в витрине (DEMO) — нет. Кнопки «Установить» и «Включить уведомления» — в kabinet.js.
   window.PNPWA: prompt — отложенное системное окно установки (Android: Chrome, Яндекс), ios — iPhone/iPad, standalone — открыто как приложение. */
(function () {
  'use strict';
  var nav = window.navigator;
  var P = window.PNPWA = {
    prompt: null,
    ios: /iphone|ipad|ipod/i.test(nav.userAgent) || (nav.platform === 'MacIntel' && nav.maxTouchPoints > 1),
    standalone: !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || nav.standalone === true
  };
  if (P.standalone) document.documentElement.classList.add('pn-app');
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();                                   // своё окно не показываем сразу — только по кнопке в кабинете
    P.prompt = e;
    document.dispatchEvent(new Event('pn:installable'));
  });
  window.addEventListener('appinstalled', function () {
    P.prompt = null;
    document.dispatchEvent(new Event('pn:installed'));
  });
  if (!('serviceWorker' in nav) || !window.isSecureContext) return;
  var reg = function () { nav.serviceWorker.register('/sw.js').catch(function () {}); };
  if (document.readyState === 'complete') reg(); else window.addEventListener('load', reg);
})();
