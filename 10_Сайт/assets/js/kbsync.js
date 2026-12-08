// Избранное сайта ↔ личный кабинет. Если посетитель вошёл в кабинет, список pn_fav (localStorage, номера — id квартир в базе)
// общий для всех его устройств: при первом входе с устройства его список сливается с аккаунтом, дальше главный — сервер.
// Не вошёл (API отвечает 401) — ничего не делаем. Подключается только на рабочем сайте (в витрине API нет).
(() => {
  'use strict';
  const KEY = 'pn_fav', MERGED = 'pn_fav_merged';
  const read = () => { try { return JSON.parse(localStorage.getItem(KEY) || '[]').map(Number).filter(n => n > 0); } catch (e) { return []; } };
  const write = v => { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {} };
  const opt = {credentials: 'same-origin', headers: {Accept: 'application/json'}};
  let me = null, last = read();
  const post = (path, body) => fetch('api/me/' + path, {method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF': me.csrf}, body: JSON.stringify(body)})
    .then(r => r.json()).catch(() => null);
  // Обновить список и сообщить сценариям сайта (счётчики и сердечки слушают событие storage).
  const apply = ids => {
    last = ids.slice(); write(ids);
    try { window.dispatchEvent(new StorageEvent('storage', {key: KEY})); } catch (e) {}
  };
  // Гость (нет метки входа pn_in, её ставит сервер) — кабинет не спрашиваем: ни лишнего запроса, ни 401 в консоли.
  if (!/(?:^|;\s*)pn_in=1/.test(document.cookie)) return;
  fetch('api/me/me', opt).then(r => r.ok ? r.json() : null).then(async j => {
    if (!j || !j.ok) return;
    me = j;
    const local = read();
    let r;
    if (local.length && localStorage.getItem(MERGED) !== String(j.id)) {
      r = await post('favorites/merge', {ids: local});
      try { localStorage.setItem(MERGED, String(j.id)); } catch (e) {}
    } else r = await fetch('api/me/favorites', opt).then(x => x.json()).catch(() => null);
    if (r && r.ok) apply(r.ids);
  }).catch(() => {});
  // Сердечко на сайте меняет pn_fav — после клика сверить список и отправить разницу.
  document.addEventListener('click', () => setTimeout(() => {
    const now = read();
    if (me) {
      now.filter(x => !last.includes(x)).forEach(id => post('favorites', {id, on: 1}));
      last.filter(x => !now.includes(x)).forEach(id => post('favorites', {id, on: 0}));
    }
    last = now;
  }, 0), true);
})();
