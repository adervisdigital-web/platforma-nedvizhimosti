// Режим приложения: ставит html.pn-app до первой отрисовки, если страница открыта в PWA, Android TWA или iOS-приложении.
// Блокирующий, в <head> раньше стилей — иначе мелькнут шапка и подвал сайта. Признак — не cookie: TWA и PWA делят
// cookie с Chrome, и режим «протёк» бы в обычный браузер. ?src=pwa|twa|ios (start_url приложений) запоминается на вкладку.
// Здесь же — направление перехода между страницами (pagereveal нужно слушать до первой отрисовки).
(() => {
  const h = document.documentElement;
  h.classList.add('js');                                                     // «скрипты работают» (был встроенный скрипт — CSP сайта его не пустит)
  let m = '';
  try {
    const src = new URLSearchParams(location.search).get('src');
    if (src === 'pwa' || src === 'twa' || src === 'ios') sessionStorage.setItem('pn_app', src);
    m = sessionStorage.getItem('pn_app') || '';
  } catch (e) { /* хранилище недоступно — остаются признаки ниже */ }
  if (/PlatformaApp-iOS/.test(navigator.userAgent)) m = 'ios';
  else if (!m && (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true)) m = 'standalone';
  window.PN_APP = m;
  // Главная сайта — длинная страница для браузера; у приложения своя «Главная» (/kabinet/). Оставляем только окна сравнения и избранного (?open=).
  if (m && location.pathname === '/' && !/[?&]open=/.test(location.search)) { location.replace('/kabinet/' + location.hash); return; }

  // Переходы (assets/css/appshell.css): вперёд — новый экран справа, назад — обратно, между вкладками — растворение.
  // Вне приложения переходов нет, как и раньше. Корни вкладок — как в app/appshell.php (pn_app_tabs).
  const ROOTS = ['/kabinet/', '/kvartiry/', '/kabinet/izbrannoe/', '/ipoteka/', '/kabinet/vhod/', '/kabinet/sdelka/', '/kabinet/zapisi/', '/kabinet/profil/'];
  addEventListener('pagereveal', e => {
    const vt = e.viewTransition;
    if (!vt) return;
    if (!m) { vt.skipTransition(); return; }
    let t = 'fwd', hint = '';
    try { hint = sessionStorage.getItem('pn_vt') || ''; sessionStorage.removeItem('pn_vt'); } catch (x) {}
    const a = window.navigation && navigation.activation;
    if (a && a.navigationType === 'reload') { vt.skipTransition(); return; }
    if (a && a.from && a.from.url === location.href) { vt.skipTransition(); return; }   // тот же адрес — без анимации (наслоение переходов, 05.12)
    if (hint === 'tab' || hint === 'back') t = hint;
    else if (a && a.navigationType === 'traverse' && a.from && a.entry && a.entry.index < a.from.index) t = 'back';
    else if (a && a.from && a.from.url && ROOTS.includes(new URL(a.from.url).pathname) && ROOTS.includes(location.pathname)) t = 'tab';
    try { vt.types.add(t); } catch (x) { /* без типов — обычное растворение */ }
  });

  // Касания ссылок (05.12: десять касаний логотипа подряд роняли приложение — каждое запускало новую загрузку того же экрана поверх
  // незаконченной). Ссылка на этот же экран (логотип на главной, активная вкладка) — прокрутка наверх, без перезагрузки, как в
  // приложениях; пока страница уже уходит на новый адрес — повторные касания ссылок не запускают новые переходы (до 4 с или до
  // возврата на страницу). Слушаем на window и после загрузки скриптов: окна заявки, «назад» и т. п. к этому моменту уже отменили
  // переход сами (defaultPrevented). На сайте в браузере — то же самое.
  let leaving = 0;
  addEventListener('pageshow', () => { leaving = 0; });
  addEventListener('DOMContentLoaded', () => addEventListener('click', e => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target || a.hasAttribute('download')) return;
    let u;
    try { u = new URL(a.href, location.href); } catch (x) { return; }
    if (u.origin !== location.origin) return;                                  // tel:, mailto:, другие сайты — как обычно
    if (u.pathname === location.pathname && u.search === location.search) {
      if (!u.hash) { e.preventDefault(); scrollTo({top: 0, behavior: 'smooth'}); }   // этот же экран — наверх; якорь — как было
      return;
    }
    if (leaving && Date.now() - leaving < 4000) { e.preventDefault(); return; }
    leaving = Date.now();
  }));

  if (!m) return;
  h.classList.add('pn-app');
  // Заставка «П.» при запуске приложения — один раз за сеанс окна: переходы между экранами, «потяни — обновить» и возврат
  // из фона — без неё. Класс ставим здесь, до первой отрисовки; ведёт заставку assets/js/splash.js (разметка — templates/splash.php).
  try {
    if (!/[?&]shot(&|$)/.test(location.search) && !sessionStorage.getItem('pn_app_splash')) {
      sessionStorage.setItem('pn_app_splash', '1'); h.classList.add('pn-splash');
      // уже открывали приложение на этом телефоне — заставка короче (~1 с вместо 1,8–2,5): первый запуск — полностью
      try { if (localStorage.getItem('pn_app_seen')) h.classList.add('pn-splash-q'); else localStorage.setItem('pn_app_seen', '1'); } catch (x) {}
      // строка состояния — тёмная, как заставка (первая meta theme-color важнее остальных); splash.js уберёт её, когда заставка уйдёт
      const tc = document.createElement('meta'); tc.name = 'theme-color'; tc.content = '#0E0E0F'; tc.id = 'pnTc'; document.head.prepend(tc);
    }
  } catch (e) { /* хранилище недоступно — без заставки */ }
  if (m === 'ios') h.classList.add('pn-ios');
  // Экран под вырезом и полоской «домой» (iPhone): без viewport-fit=cover env(safe-area-inset-*) = 0 и панель уходит под часы.
  // Только в приложении — в обычном Safari сайт прежний (в горизонтальном положении не залезает под вырез).
  const vp = document.querySelector('meta[name="viewport"]');
  if (vp && !/viewport-fit/.test(vp.content)) vp.content += ',viewport-fit=cover';
})();
