// Подборка от менеджера (/podborka/<токен>/, app/selections.php): «Нравится» уходит на сервер — менеджер видит в админке и в Telegram.
(() => {
  'use strict';
  const tok = (location.pathname.match(/^\/podborka\/([A-Za-z0-9_-]{16,40})\//) || [])[1];
  if (!tok) return;
  const say = t => { if (typeof window.toast === 'function') window.toast(t); };
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-sel-like]');
    if (!b || b.disabled) return;
    const on = b.getAttribute('aria-pressed') !== 'true';
    b.disabled = true;
    try {
      const r = await fetch('api/podborka/' + tok + '/like', {method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', Accept: 'application/json'}, body: JSON.stringify({id: +b.dataset.selLike, on: on ? 1 : 0})});
      const j = await r.json();
      if (j.ok) {
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.querySelector('span').textContent = on ? 'Нравится' : 'Нравится?';
        if (on) say('Отметили — менеджер увидит');
      } else say('Не получилось — обновите страницу');
    } catch (x) { say('Нет связи — попробуйте ещё раз'); }
    b.disabled = false;
  });
})();
