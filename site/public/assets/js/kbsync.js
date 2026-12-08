// Избранное сайта ↔ личный кабинет. Если посетитель вошёл в кабинет, списки на устройстве общие для всех его устройств:
// pn_fav — квартиры (номера — id в базе), pn_hfav — проекты домов (адреса проектов). При первом входе с устройства
// список сливается с аккаунтом, дальше главный — сервер. Не вошёл — ничего не делаем. Только на рабочем сайте (в витрине API нет).
(() => {
  'use strict';
  const L = {
    apt: {key: 'pn_fav', merged: 'pn_fav_merged', field: 'ids', ok: v => v.map(Number).filter(n => n > 0), body: (x, on) => ({id: x, on})},
    house: {key: 'pn_hfav', merged: 'pn_hfav_merged', field: 'houses', ok: v => v.filter(s => typeof s === 'string' && /^[a-z0-9-]{1,60}$/.test(s)), body: (x, on) => ({house: x, on})},
  };
  const read = l => { try { const v = JSON.parse(localStorage.getItem(l.key) || '[]'); return Array.isArray(v) ? l.ok(v) : []; } catch (e) { return []; } };
  const opt = {credentials: 'same-origin', headers: {Accept: 'application/json'}};
  let me = null;
  const last = {apt: read(L.apt), house: read(L.house)};
  const post = (path, body) => fetch('api/me/' + path, {method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF': me.csrf}, body: JSON.stringify(body)})
    .then(r => r.json()).catch(() => null);
  // Обновить список и сообщить сценариям сайта (счётчики и сердечки слушают событие storage).
  // Сервер отдаёт новые первыми, на устройстве — по порядку добавления (как пишут сердечки).
  const apply = (k, list) => {
    const l = L[k], v = k === 'house' ? list.slice().reverse() : list.slice();
    last[k] = v; try { localStorage.setItem(l.key, JSON.stringify(v)); } catch (e) {}
    try { window.dispatchEvent(new StorageEvent('storage', {key: l.key})); } catch (e) {}
  };
  // Гость (нет метки входа pn_in, её ставит сервер) — кабинет не спрашиваем: ни лишнего запроса, ни 401 в консоли.
  if (!/(?:^|;\s*)pn_in=1/.test(document.cookie)) return;
  fetch('api/me/me', opt).then(r => r.ok ? r.json() : null).then(async j => {
    if (!j || !j.ok) return;
    me = j;
    const merge = {};
    for (const k of ['apt', 'house']) {
      const l = L[k], local = read(l);
      if (local.length && localStorage.getItem(l.merged) !== String(j.id)) merge[l.field] = local;
    }
    const r = Object.keys(merge).length ? await post('favorites/merge', merge) : await fetch('api/me/favorites', opt).then(x => x.json()).catch(() => null);
    if (!r || !r.ok) return;
    for (const k of ['apt', 'house']) {
      const l = L[k];
      if (merge[l.field]) try { localStorage.setItem(l.merged, String(j.id)); } catch (e) {}
      if (Array.isArray(r[l.field])) apply(k, r[l.field]);
    }
  }).catch(() => {});
  // Сердечко на сайте меняет список — после клика сверить и отправить разницу.
  document.addEventListener('click', () => setTimeout(() => {
    for (const k of ['apt', 'house']) {
      const l = L[k], now = read(l);
      if (me) {
        now.filter(x => !last[k].includes(x)).forEach(x => post('favorites', l.body(x, 1)));
        last[k].filter(x => !now.includes(x)).forEach(x => post('favorites', l.body(x, 0)));
      }
      last[k] = now;
    }
  }, 0), true);
})();
