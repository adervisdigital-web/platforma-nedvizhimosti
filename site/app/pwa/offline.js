(() => {                                     // последние сохранённые экраны (новые — первыми), подпись — из <title> копии
  if (!window.caches) return;
  const kind = p => p === '/kabinet/' ? 'Кабинет' : p.startsWith('/kabinet/izbrannoe/') ? 'Избранное' : p.startsWith('/kvartiry/') ? 'Квартиры'
    : p.startsWith('/doma/') ? 'Дома' : p.startsWith('/zhk/') ? 'ЖК' : p === '/' ? 'Главная' : 'Сайт';
  const old = r => r.headers.get('X-PN-Who') === 'client' && !(Date.now() - (+r.headers.get('X-PN-Saved') || 0) < 864e5);   // как KB_TTL в sw.js
  caches.open('pn-pages').then(c => c.keys().then(keys => Promise.all(keys.reverse().slice(0, 10).map(q => c.match(q).then(r => {
    if (!r) return null;                                       // запись успели удалить — просто пропускаем
    if (old(r)) return null;
    return r.text().then(t => {
      const m = /<title>([^<]*)<\/title>/.exec(t), d = document.createElement('textarea');
      d.innerHTML = m ? m[1] : '';
      return {u: new URL(q.url), t: d.value.replace(/\s+[·—|-]\s+Платформа недвижимости.*$/, '').trim()};
    });
  }).catch(() => null))))).then(list => {
    const ul = document.querySelector('#saved ul');
    list.filter(Boolean).forEach(({u, t}) => {
      if (u.origin !== location.origin) return;
      const a = document.createElement('a'), s = document.createElement('span'), k = document.createElement('small');
      a.href = u.pathname + u.search; s.textContent = t || u.pathname; k.textContent = kind(u.pathname);
      a.append(s, k); const li = document.createElement('li'); li.append(a); ul.append(li);
    });
    if (ul.children.length) document.getElementById('saved').hidden = false;
  }).catch(() => {});
})();
