// сравнение и избранное
const dlg = $('#dlg');
function openDlg(t, html) { $('#dlgT').textContent = t; $('#dlgB').innerHTML = html; if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', ''); }
$('#dlgX').addEventListener('click', () => dlg.close());
dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-dlg-close]')) dlg.close(); });   // [data-dlg-close] вместо onclick (CSP)
function cmpHTML() {
  const L = [...cmp].map(itemById).filter(Boolean), minP = Math.min(...L.map(i => i.ppm)), minPay = Math.min(...L.map(i => payOf(i)));
  const row = (h, f) => `<tr><th>${h}</th>${L.map(it => `<td>${f(it)}</td>`).join('')}</tr>`;
  const sq = v => (v ? `${(+v).toLocaleString('ru-RU')} м²` : '—'), fl = it => (it.fl ? (it.fls ? `${it.fl} из ${it.fls}` : String(it.fl)) : '—');
  // на телефоне подпись строки — над значениями, две квартиры на экран, остальные — прокруткой вбок (site.css, «Сравнение на телефоне»)
  return `<div class="ctab-w"><table class="ctab" style="--n:${L.length}"><tbody>${row('', it => `<img src="${esc(PN.img(it.img))}" alt=""><b>${esc(title(it))}</b><br><span style="color:var(--mut)">${esc(it.zk)} · ${esc(it.d)}</span>`)}
    ${row('Цена', it => `<b>${it.p.toLocaleString('ru-RU')} ₽</b>`)}${row('За м²', it => `<span class="${it.ppm === minP ? 'best' : ''}">${it.ppm.toLocaleString('ru-RU')} ₽${it.ppm === minP ? ' · дешевле всех' : ''}</span>`)}
    ${row('Платёж в ипотеку', it => { const p = payOf(it); return `<span class="${p === minPay ? 'best' : ''}">от ${Math.round(p).toLocaleString('ru-RU')} ₽/мес</span><br><small style="color:var(--mut)">${rateOf(it)} %, взнос 20 %</small>`; })}
    ${row('Площадь', it => sq(it.s))}${L.some(i => i.k) ? row('Кухня', it => sq(it.k)) : ''}${row('Этаж', fl)}${row('Район', it => esc(it.d || '—'))}
    ${row('Сдача', it => esc(it.st || '—'))}${row('Отделка', it => esc(it.fin))}${row('Проверка', it => it.t === 'sec' ? 'Юрист: сделка чистая' : 'Застройщик проверен')}
    ${row('', it => `<button class="rm" data-rm="${it.id}">Убрать из сравнения</button>`)}</tbody></table></div>`;
}
function showCmp() {
  if (!cmp.size) { toast('Добавьте квартиры к сравнению — кнопка на фото в карточке'); return; }
  itemsEnsure(cmp, () => { openDlg(`Сравнение · ${cmp.size}`, cmpHTML());
  $$('#dlgB [data-rm]').forEach(b => b.addEventListener('click', () => { toggle(cmp, 'pn_cmp', +b.dataset.rm, 'cmp'); cmp.size ? showCmp() : dlg.close(); })); });
}
$('#cmpBtn').addEventListener('click', showCmp);
$('#favBtn').addEventListener('click', () => {
  if (!fav.size) { toast('Пока пусто — нажмите сердечко на карточке квартиры'); return; }
  itemsEnsure(fav, () => openDlg(`Избранное · ${fav.size}`, `<div class="flist">${[...fav].map(itemById).filter(Boolean).map(it => `<div class="fi"><img src="${esc(PN.img(it.img))}" alt=""><div><b>${it.p.toLocaleString('ru-RU')} ₽</b>${esc(title(it))}<br><span style="color:var(--mut)">${esc(it.zk)} · ${esc(it.d)}</span></div></div>`).join('')}</div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px"><a class="btn red" href="#lead" data-dlg-close data-lead="viewing" data-title="Записаться на просмотр" data-want="Просмотр: квартиры из избранного — ${esc([...fav].map(itemById).filter(Boolean).map(it => it.zk + ', ' + (it.r ? it.r + '-комн.' : 'студия') + ' ' + it.s + ' м²').join('; '))}" data-ref="#fav">Записаться на просмотр</a><a class="btn white" href="tel:+79655002918">+7 965 500-29-18</a></div>`));
});
counts(); render();
// с подстраниц «Избранное» и «Сравнить» ведут сюда: ./?open=fav|cmp — открываем список и убираем параметр из адреса
(() => { const op = new URLSearchParams(location.search).get('open'); if (op !== 'fav' && op !== 'cmp') return;
  history.replaceState(null, '', location.pathname + location.hash); setTimeout(() => $(op === 'cmp' ? '#cmpBtn' : '#favBtn').click(), 400);
  // в приложении окно — продолжение экрана «Избранное»: закрыли — вернулись туда (если пришли с этого сайта)
  if (document.documentElement.classList.contains('pn-app') && document.referrer.startsWith(location.origin)) dlg.addEventListener('close', () => history.back(), {once: true}); })();
function single(sel) { $$(sel).forEach(b => b.addEventListener('click', () => { $$(sel).forEach(x => x.setAttribute('aria-pressed', x === b)); })); }
single('.form .ch button');

