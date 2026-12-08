// Заставка «П.»: знак рисуется линией, точка падает, полоска загрузки (разметка — app/templates/splash.php, стили — assets/css/splash.css).
// Видна, только пока у <html> класс pn-splash. В приложении его ставит appmode.js в <head> при запуске (раз за сеанс окна);
// на главной сайта — этот скрипт (раз в 30 минут и не при переходе по сайту). На страницах сайта скрипт встроен в страницу,
// в кабинете — подключён файлом: там строгая CSP без встроенных скриптов.
(() => {
  const L = document.getElementById('ldr'), html = document.documentElement;
  if (!L) return;
  const ready = () => html.classList.add('ready');
  if (/[?&]shot(&|$)/.test(location.search)) { html.classList.remove('pn-splash'); L.classList.add('gone'); html.classList.add('shot'); ready(); return; }
  if (L.dataset.site === '1' && !html.classList.contains('pn-app')) {
    // Главная сайта — один раз за визит: показывали меньше 30 минут назад или пришли с другой страницы сайта — сразу страница.
    let last = 0; try { last = +localStorage.getItem('pn_ldr_t') || 0; localStorage.setItem('pn_ldr_t', String(Date.now())); } catch (e) {}
    let fromSite = false; try { fromSite = !!document.referrer && new URL(document.referrer).origin === location.origin; } catch (e) {}
    if (!(Date.now() - last < 30 * 60 * 1000 || fromSite)) html.classList.add('pn-splash');
  }
  if (!html.classList.contains('pn-splash')) { L.classList.add('gone'); ready(); return; }
  // На экране — не дольше 2,5 с (было до 4 с + уход, на 3G выходило ~6 с): страница догружается уже под глазами.
  // Время — с появления заставки (старт анимации знака), а не с начала загрузки: при первом запуске приложения стили приходят позже,
  // и счёт от начала загрузки обрывал знак на середине (точка не успевала упасть).
  const bar = document.getElementById('ldrBar'), pc = document.getElementById('ldrPc'), arch = L.querySelector('.ldr-arch');
  // MIN 1,8 с — точка приземляется на 1,75 с от появления (ldr-dot: задержка 1,05 + 0,7 с): заставка уезжает, когда точка уже стоит.
  // Повторный запуск приложения (pn-splash-q, ставит appmode.js) — та же заставка быстрее: точка встаёт на 1,05 с (splash.css).
  const quick = html.classList.contains('pn-splash-q');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches, MIN = reduce ? 500 : 1800, MAX = 2500, QMIN = 1100, QMAX = 1600;
  const lo = quick && !reduce ? QMIN : MIN, hi = quick ? QMAX : MAX;
  const shownAt = () => { const a = arch && arch.getAnimations ? arch.getAnimations()[0] : null; return a && a.startTime !== null ? a.startTime : null; };
  let p = 0, loaded = document.readyState === 'complete', done = false, t0 = shownAt();
  const set = v => { p = v; bar.style.width = v + '%'; pc.textContent = Math.round(v) + ' %'; };
  const tick = setInterval(() => {
    if (t0 === null) t0 = shownAt() ?? performance.now();   // анимация ещё не стартовала (ждёт кадра) — считаем с этой минуты
    const el = performance.now() - t0, target = loaded ? 100 : Math.min(92, 92 * (1 - Math.exp(-el / 900)));
    set(p + (target - p) * .25);
    if ((loaded && el > lo && p > 99) || el > hi) finish();
  }, 40);
  function finish() {
    if (done) return;
    done = true; clearInterval(tick); set(100);
    setTimeout(() => { ready(); L.classList.add('out'); const tc = document.getElementById('pnTc'); if (tc) tc.remove();   // строка состояния — снова цвета экрана
      setTimeout(() => { L.classList.add('gone'); html.classList.remove('pn-splash', 'pn-splash-q'); }, quick ? 550 : 900); }, 120);
  }
  addEventListener('load', () => { loaded = true; });
})();
