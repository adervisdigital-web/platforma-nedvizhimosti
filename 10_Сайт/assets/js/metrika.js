// Яндекс Метрика — только на страницах сайта и только когда в админке указан номер счётчика (head.php → data-ym; без него файл не подключается).
// Свой файл вместо встроенного кода Метрики: CSP сайта не пускает встроенные скрипты. Вебвизор выключен — он записывает ввод в формы,
// а там телефоны. Цели — создать в Метрике как «JavaScript-событие» с такими идентификаторами (docs/МЕТРИКА.md):
// lead — заявка ушла (любая), lead_quiz / lead_viewing / lead_callback / lead_chat — по виду; phone — нажали номер; messenger — Telegram или MAX.
(() => {
  const me = document.currentScript, id = +(me && me.dataset.ym);
  if (!id) return;
  window.ym = window.ym || function () { (window.ym.a = window.ym.a || []).push(arguments); };
  window.ym.l = +new Date();
  const s = document.createElement('script'); s.async = true; s.src = 'https://mc.yandex.ru/metrika/tag.js'; document.head.append(s);
  ym(id, 'init', {clickmap: true, trackLinks: true, accurateTrackBounce: true, webvisor: false});

  const goal = g => { try { ym(id, 'reachGoal', g); } catch (e) { /* Метрика не загрузилась — сайт работает дальше */ } };
  document.addEventListener('pn:goal', e => { const k = (e.detail || {}).kind; goal('lead'); if (k) goal('lead_' + k); });   // PN.send в data.js
  document.addEventListener('click', e => {
    const a = e.target.closest && e.target.closest('a[href]'); if (!a) return;
    if (a.matches('a[href^="tel:"]')) goal('phone');
    else if (/^https?:\/\/(t\.me|telegram\.me|max\.ru)\//.test(a.href)) goal('messenger');
  }, true);

  // Уведомление о cookies — внизу экрана, пока не нажали «Хорошо» (запоминается на этом устройстве). В приложении (html.pn-app) — тоже.
  try { if (localStorage.getItem('pn_cookie_ok')) return; } catch (e) { return; }
  const show = () => {
    const n = document.createElement('div'); n.className = 'pn-ck'; n.setAttribute('role', 'region'); n.setAttribute('aria-label', 'Файлы cookie');
    n.innerHTML = '<p>Сайт использует cookies и Яндекс Метрику — обезличенную статистику посещений. <a href="privacy/">Подробнее</a></p>'
      + '<button type="button">Хорошо</button>';
    n.querySelector('button').addEventListener('click', () => { try { localStorage.setItem('pn_cookie_ok', '1'); } catch (e) {} n.remove(); });
    document.body.append(n);
  };
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', show) : show();
})();
