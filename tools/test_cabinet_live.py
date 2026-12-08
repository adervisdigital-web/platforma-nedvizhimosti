"""Сквозная проверка личного кабинета и PWA в Chrome, ширина 390 (телефон). ЗАПУСКАТЬ ТОЛЬКО НА КОПИИ БАЗЫ.

  1) копия базы и обёртка роутера: $GLOBALS['PN_DSN'] = 'sqlite:<копия>'; $GLOBALS['PN_PRIVATE_DIR'] = '<папка>'; require site/router.php
     php -S 127.0.0.1:8091 -t site/public <обёртка>
  плитки карты (/tiles/…) в обёртке — заглушкой 1×1 PNG: однопоточный php -S, качая их у OSM, не отвечает на остальное (проверка «падает»);
  2) py -3 -X utf8 tools/test_cabinet_live.py <папка отчёта> --db <копия.sqlite> [--url http://127.0.0.1:8091/] [--php C:/tools/php/php.exe]

Перед проверкой на копии выключаются каналы доставки (Telegram, почта, CRM, бот входа) — ничего не уходит наружу,
и заводится менеджер qa-kabinet с новым паролем; заявки прошлых запусков сдвигаются на 2 часа назад (лимит 5 заявок в час с адреса). Сценарий: менеджер выдаёт код по номеру → клиент входит → избранное →
запись на просмотр → менеджер подтверждает время → уведомление в ленте → менеджер создаёт сделку и загружает акт →
клиент подтверждает акт → режим приложения (панель и вкладки вместо шапки сайта, «‹» с возвратом на место, ссылка сразу
на экран, «потяни — обновить», копии экранов без сети) → выход (копии кабинета стёрты) → гость в приложении (главная, ♡ →
«Избранное») → вход через бота: «Поделиться номером» (имитация вебхука) → код из бота на сайте → выход. PWA: манифест без ошибок, приложение устанавливается, сервис-воркер работает,
без сети — экран «Нет сети». На каждой странице: нет ошибок JS и горизонтальной прокрутки.
Итог — строка errors=[…]: пусто — всё в порядке (код выхода 0)."""
import argparse, datetime, json, os, random, subprocess, sys, time, urllib.parse, urllib.request
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from cdp import Browser, WS

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ap = argparse.ArgumentParser()
ap.add_argument('out'); ap.add_argument('--db', required=True)
ap.add_argument('--url', default='http://127.0.0.1:8091/'); ap.add_argument('--php', default='C:/tools/php/php.exe')
A = ap.parse_args()
OUT, B = A.out, A.url.rstrip('/') + '/'
os.makedirs(OUT, exist_ok=True)
if os.path.abspath(A.db) == os.path.abspath(os.path.join(ROOT, 'site', 'data', 'site.sqlite')):
    sys.exit('Это рабочая база. Проверка создаёт клиентов, заявки и сделки — запускайте только на копии.')

# ---- подготовка копии: без внешних отправок, менеджер для проверки ----
setup = os.path.join(OUT, '_setup.php')
open(setup, 'w', encoding='utf-8').write(r"""<?php
$GLOBALS['PN_DSN'] = 'sqlite:' . $argv[1]; $GLOBALS['PN_PRIVATE_DIR'] = $argv[3];
require $argv[2] . '/site/app/bootstrap.php';
pn_migrate(pn_db());
foreach (['tg_token', 'tg_bot_name', 'smtp_host', 'mail_to', 'crm_enabled', 'crm_url'] as $k) pn_setting_set($k, '');
// прошлые запуски проверки: их заявки — на 2 часа раньше, иначе лимит «5 заявок в час с адреса» не даст записаться снова
pn_db()->exec("update leads set created_at = datetime(created_at, '-2 hours') where name = 'Проверка кабинета'");
$pass = bin2hex(random_bytes(8)); $h = password_hash($pass, PASSWORD_DEFAULT);
$st = pn_db()->prepare('select id from users where login = ?'); $st->execute(['qa-kabinet']);
if ($id = $st->fetchColumn()) pn_db()->prepare("update users set password_hash = ?, role = 'manager' where id = ?")->execute([$h, $id]);
else pn_db()->prepare("insert into users(login, password_hash, role) values ('qa-kabinet', ?, 'manager')")->execute([$h]);
echo json_encode(['pass' => $pass]);
""")
priv = os.path.join(OUT, 'private')
r = subprocess.run([A.php, setup, os.path.abspath(A.db), ROOT, priv], capture_output=True, text=True, encoding='utf-8')
if r.returncode != 0:
    sys.exit('Подготовка копии не удалась: ' + r.stdout[-500:] + r.stderr[-500:])
PASS = json.loads(r.stdout.strip().splitlines()[-1])['pass']
# бот входа для шага 9б: on — «настроить» на время старта, sim — /start и «Поделиться номером» (печатает код из ответа бота), off — выключить
botphp = os.path.join(OUT, '_bot.php')
open(botphp, 'w', encoding='utf-8').write(r"""<?php
$GLOBALS['PN_DSN'] = 'sqlite:' . $argv[1]; $GLOBALS['PN_PRIVATE_DIR'] = $argv[3];
require $argv[2] . '/site/app/bootstrap.php';
[$mode, $phone] = [$argv[4], phone_norm($argv[5])];
if ($mode === 'on') { pn_setting_set('tg_token', 'qa-fake'); pn_setting_set('tg_bot_name', 'qa_platforma_bot'); exit; }
if ($mode === 'off') { pn_setting_set('tg_token', ''); pn_setting_set('tg_bot_name', ''); exit; }
$GLOBALS['PN_HTTP_LOG'] = [];
$GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b, $o = []) { $GLOBALS['PN_HTTP_LOG'][] = $b; return [200, '{"ok":true}']; };
pn_setting_set('tg_webhook_secret', 'qa-sim');
$st = pn_db()->prepare("select token from login_tokens where phone = ? and channel = 'tg' and state = 'pending' order by id desc limit 1");
$st->execute([$phone]);
$token = (string) $st->fetchColumn();
if ($token === '') exit('нет ссылки на бота для номера');
$msg = fn(array $x) => ['message' => ['from' => ['id' => 4242], 'chat' => ['id' => 4242, 'type' => 'private']] + $x];
tg_webhook($msg(['text' => '/start ' . $token]), 'qa-sim', time());
tg_webhook($msg(['contact' => ['user_id' => 4242, 'phone_number' => ltrim($phone, '+')]]), 'qa-sim', time());
$text = (string) (json_decode((string) end($GLOBALS['PN_HTTP_LOG']), true)['text'] ?? '');
echo preg_match('~<code>(\d{6})</code>~', $text, $m) ? $m[1] : 'ответ бота: ' . $text;
""")
PHONE10 = '999' + ''.join(random.choice('0123456789') for _ in range(7))      # новый клиент на каждый запуск
PHONE = '+7' + PHONE10

RES = []
def ok(name, cond, info=''):
    RES.append(('OK  ' if cond else 'FAIL') + ' ' + name + (f' — {info}' if info else '')); print(RES[-1], flush=True)

b = Browser(profile=os.path.join(os.environ.get('TEMP', OUT), 'pnl' + str(int(time.time()) % 100000)))   # короткий путь: см. урок про 260 знаков
b.call('Network.enable'); b.call('ServiceWorker.enable')
# «Transition was aborted because of invalid state…» не считаем ошибкой сайта: Chrome сам создаёт объект перехода между страницами,
# странице его не отдаёт (pagereveal без viewTransition) и сам отклоняет его обещание — перехватить нечем. Бывает ~1 раз из 10 переходов
# в безголовом Chrome, и на коде до 07.12 тоже (проверено 07.12 повтором «каталог → квартира» 16 раз).
b.call('Page.addScriptToEvaluateOnNewDocument', source="window.__errs=[];addEventListener('error',e=>__errs.push(e.message+' @'+(e.filename||'').split('/').pop()+':'+e.lineno));addEventListener('unhandledrejection',e=>{if(!/Transition was aborted because of invalid state/.test(String(e.reason)))__errs.push(String(e.reason))});window.confirm=()=>true;window.alert=m=>__errs.push('alert: '+m)")
# заставка «П.»: была ли видна на этой странице (класс pn-splash у <html> ставит appmode.js в <head>; ловим до первой отрисовки).
# Следим за document: на старте страницы <html> ещё нет — observe(document.documentElement) падает
b.call('Page.addScriptToEvaluateOnNewDocument', source="window.__splash=false;new MutationObserver(()=>{if(document.documentElement.classList.contains('pn-splash'))window.__splash=true;}).observe(document,{subtree:true,attributes:true,attributeFilter:['class']});")
E = b.ev
def go(path, wait=1.5):
    b.open(B + path.lstrip('/'), wait=wait)
    for _ in range(40):                       # нажимать только после загрузки скриптов: раньше клик уходит в пустоту (гонка)
        if E('document.readyState') == 'complete': break
        time.sleep(.25)
def page_ok(name):
    e = E("JSON.stringify(window.__errs || [])")
    ok(f'{name}: нет ошибок JS', e == '[]', e if e != '[]' else '')
    sw, iw = E('document.documentElement.scrollWidth'), E('innerWidth')
    ok(f'{name}: нет горизонтальной прокрутки', sw <= iw + 1, f'{sw} > {iw}' if sw > iw + 1 else '')
def wait(js, t=8):
    v = None
    for _ in range(int(t / .25)):
        v = E(js)
        if v and not (isinstance(v, str) and v.startswith('EXC')): return v
        time.sleep(.25)
    return v
def fill(sel, val):
    E(f"(()=>{{const i=document.querySelector({json.dumps(sel)}); i.value={json.dumps(val)}; i.dispatchEvent(new Event('input', {{bubbles: true}})); i.dispatchEvent(new Event('change', {{bubbles: true}}));}})()")
def vis(sel):                                                  # отрисован и не скрыт (у position:fixed нет offsetParent)
    return E(f"(()=>{{const e=document.querySelector({json.dumps(sel)}); return !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden'}})()") is True
def tabs():                                                   # вкладки приложения: ключ, у активной — «*»
    return json.loads(E("JSON.stringify([...document.querySelectorAll('#pa .pa-tab')].map(a => a.dataset.tab + (a.getAttribute('aria-current') ? '*' : '')))") or '[]')
HIT = """JSON.stringify([...document.querySelectorAll('#pa .pa-bar a, #pa .pa-bar button, #pa .pa-tab')].filter(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden')
  .filter(e => { const r = e.getBoundingClientRect(), t = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return !(t && e.contains(t)); })
  .map(e => e.className + (e.dataset.tab ? ':' + e.dataset.tab : '')))"""   # кнопки панели и вкладки, куда палец не попадает (перекрыты или pointer-events:none)
def tap(sel):                                                 # настоящее касание по центру элемента (JS .click() не видит pointer-events)
    xy = E(f"(()=>{{const r=document.querySelector({json.dumps(sel)}).getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]}})()")
    b.call('Input.dispatchTouchEvent', type='touchStart', touchPoints=[{'x': xy[0], 'y': xy[1]}]); time.sleep(.05)
    b.call('Input.dispatchTouchEvent', type='touchEnd', touchPoints=[])
def drag(x, y1, y2):                                          # палец вниз по экрану
    b.call('Input.dispatchTouchEvent', type='touchStart', touchPoints=[{'x': x, 'y': y1}])
    for i in range(1, 13):
        b.call('Input.dispatchTouchEvent', type='touchMove', touchPoints=[{'x': x, 'y': y1 + (y2 - y1) * i / 12}]); time.sleep(.02)
    b.call('Input.dispatchTouchEvent', type='touchEnd', touchPoints=[]); time.sleep(2)
_bw, _n, _sess = [None], [0], {}
def bc(method, sid=None, **p):                                # команды браузеру и другим целям (сервис-воркер)
    if _bw[0] is None:
        _bw[0] = WS(json.load(urllib.request.urlopen(f'http://127.0.0.1:{b.port}/json/version'))['webSocketDebuggerUrl'])
    _n[0] += 1; msg = {'id': _n[0], 'method': method, 'params': p}
    if sid: msg['sessionId'] = sid
    _bw[0].send(json.dumps(msg))
    while True:
        rr = json.loads(_bw[0].recv())
        if rr.get('id') == _n[0]: return rr.get('result', {})
def offline(on):
    """Без сети и на странице, и в сервис-воркере (эмуляция одной страницы воркер не останавливает). Возвращает цели."""
    if on:
        E("fetch('/assets/icons/icon-192.png', {cache: 'no-store'}).then(r => r.status)")   # разбудить воркер
        for t in bc('Target.getTargets')['targetInfos']:
            if t['type'] in ('service_worker', 'page') and t['url'].startswith(B[:-1]):
                sid = bc('Target.attachToTarget', targetId=t['targetId'], flatten=True).get('sessionId')
                if sid: bc('Network.enable', sid); _sess[sid] = t['type']
    names = list(_sess.values())
    for sid in list(_sess):
        bc('Network.emulateNetworkConditions', sid, offline=on, latency=0, downloadThroughput=-1, uploadThroughput=-1)
        if not on: bc('Target.detachFromTarget', sessionId=sid); _sess.pop(sid)   # события сети не копятся в сокете
    return names

try:
    b.viewport(390, 844, True)
    # 1. менеджер: вход в админку, код по номеру нового клиента
    go('admin/login')
    fill('[name=login]', 'qa-kabinet'); fill('[name=password]', PASS)
    E("document.querySelector('[name=password]').form.requestSubmit()"); time.sleep(1.5)
    ok('менеджер: вход в админку', E("location.pathname").startswith('/admin') and E("!location.pathname.includes('login')"), E('location.pathname'))
    go('admin/clients')
    fill('form [name=phone]', PHONE); E("document.querySelector('form [name=phone]').form.requestSubmit()"); time.sleep(1.5)
    code = E("(document.querySelector('.cp-code') || {}).textContent || ''")
    cid = E("((document.querySelector('.cp-flash a[href^=\"/admin/clients/\"]') || {}).getAttribute ? document.querySelector('.cp-flash a[href^=\"/admin/clients/\"]').getAttribute('href') : '').split('/').pop()")
    ok('менеджер: код входа по номеру (клиента ещё не было)', len(code) == 6 and code.isdigit() and str(cid).isdigit(), f'код {code}, карточка {cid}')
    page_ok('админка, клиенты')

    # 2. клиент: вход по коду от менеджера
    go('kabinet/vhod/')
    fill('[data-kb-login] [name=phone]', PHONE10); E("document.querySelector('[data-kb-login] [name=consent]').checked = true")
    E("document.querySelector('[data-kb-havecode]').click()")
    ok('клиент: «У меня есть код от менеджера» открывает поле кода', E("document.querySelector('[data-kb-code]').hidden") is False)
    fill('[data-kb-code] [name=code]', code); E("document.querySelector('[data-kb-code]').requestSubmit()")
    ok('клиент: вход по коду', wait("location.pathname === '/kabinet/' && location.pathname") == '/kabinet/',
       f"{E('location.pathname')}; на странице: {E('[...document.querySelectorAll(\'.kb-err, [role=alert]\')].map(e => e.textContent.trim()).filter(Boolean).join(\' | \')')}")
    page_ok('кабинет, главная')

    # 3. избранное: сердечко в каталоге → в кабинете
    go('kvartiry/', 2); wait("document.readyState === 'complete'"); time.sleep(.5)   # раньше загрузки JS клик по сердечку ничего не делает
    E("document.querySelector('[data-fav]').click()")
    loc = wait("JSON.parse(localStorage.getItem('pn_fav') || '[]').length > 0 && localStorage.getItem('pn_fav')")
    srv = wait("fetch('/api/me/favorites', {credentials: 'same-origin'}).then(r => r.json()).then(j => (j.ids || []).length > 0 && JSON.stringify(j.ids))")
    ok('избранное: сердечко в каталоге — на устройстве и на сервере', bool(loc) and bool(srv), f'устройство {loc}, сервер {srv}')
    go('kabinet/izbrannoe/')
    ok('избранное: квартира из каталога в кабинете', E("document.querySelectorAll('[data-kb-fav]').length") >= 1, f"карточек {E('document.querySelectorAll(\"[data-kb-fav]\").length')}")
    page_ok('кабинет, избранное')

    # 4. запись на просмотр со страницы квартиры
    go('kvartiry/', 2)
    href = E("(document.querySelector('.ct-card a[href*=\\\"kvartiry/\\\"]') || {}).href || ''")   # карточка квартиры, а не подборка «1-комнатные»
    b.open(href, wait=2)
    E("document.querySelector('[data-lead=\"viewing\"]').click()"); time.sleep(.8)
    pre = E("(()=>{const f=document.querySelector('dialog.lq form'); return f ? f.elements.phone.value : ''})()")
    ok('запись: окно открыто, телефон подставлен из кабинета', bool(pre) and pre.replace(' ', '').replace('(', '').replace(')', '').replace('-', '').endswith(PHONE10[-7:]), pre)
    E("(()=>{const d=document.querySelector('dialog.lq'); [...d.querySelectorAll('.lq-day button')].find(x=>x.textContent==='Завтра').click(); })()"); time.sleep(.3)
    E("(()=>{const d=document.querySelector('dialog.lq'); [...d.querySelectorAll('.lq-part button')].find(x=>x.textContent==='Вечер').click(); const f=d.querySelector('form'); if(!f.elements.name.value) f.elements.name.value='Проверка кабинета'; f.elements.cc.checked=true; })()")
    time.sleep(3.5)                                                          # заявка не раньше чем через 3 секунды после открытия
    E("document.querySelector('dialog.lq form').requestSubmit()")
    ok('запись: заявка отправлена', wait("!document.querySelector('dialog.lq .lq-ok').hidden") is True, E("(document.querySelector('#lqN') || {}).textContent || ''"))
    page_ok('страница квартиры')
    go('kabinet/zapisi/')
    ok('запись: в кабинете «Завтра, вечер»', 'Завтра, вечер' in (E("document.body.innerText") or ''))
    page_ok('кабинет, записи')

    # 5. менеджер подтверждает время просмотра
    go('admin/leads')
    when = (datetime.date.today() + datetime.timedelta(days=1)).strftime('%Y-%m-%d') + 'T18:30'
    found = E(f"(()=>{{const f=[...document.querySelectorAll('form.cp-vw')].find(f=>(f.closest('tr')||f.parentElement).textContent.replace(/\\D/g,'').includes('{PHONE10}')); if(!f) return false; f.elements.viewing_at.value='{when}'; f.requestSubmit(); return true;}})()")
    time.sleep(1.5)
    ok('менеджер: время просмотра подтверждено', found is True)

    # 6. уведомление
    go('kabinet/')
    ok('уведомление: колокольчик со счётчиком', int(E("(document.querySelector('.kb-bell') || {dataset: {}}).dataset.kbUnread || 0") or 0) >= 1)
    go('kabinet/uvedomleniya/')
    ok('уведомление: «Просмотр подтверждён» в ленте', 'Просмотр подтверждён' in (E("document.body.innerText") or ''))
    page_ok('кабинет, уведомления')

    # 7. менеджер: сделка и акт
    go(f'admin/clients/{cid}')
    fill('form[action="/admin/deals"] [name=title]', 'Ремонт квартиры (проверка)')
    E("(()=>{const f=document.querySelector('form[action=\"/admin/deals\"]'); f.elements.kind.value='remont'; f.requestSubmit();})()"); time.sleep(1.5)
    did = E("location.pathname.split('/').filter(Boolean).pop()")
    ok('менеджер: сделка создана', str(did).isdigit(), E('location.pathname'))
    pdf = os.path.join(OUT, 'akt.pdf')
    open(pdf, 'wb').write(b"%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n")
    doc = b.call('DOM.getDocument')['root']['nodeId']
    node = b.call('DOM.querySelector', nodeId=doc, selector='input[name=file]')['nodeId']
    b.call('DOM.setFileInputFiles', files=[os.path.abspath(pdf)], nodeId=node)
    E("(()=>{const f=document.querySelector('input[name=file]').form; f.elements.title.value='Акт по демонтажу (проверка)'; f.elements.kind.value='act'; f.elements.is_act.checked=true; f.requestSubmit();})()")
    time.sleep(2)
    ok('менеджер: акт загружен', 'Акт по демонтажу (проверка)' in (E("document.body.innerText") or ''))

    # 8. клиент подтверждает акт
    go(f'kabinet/sdelka/{did}/')
    ok('сделка: акт ждёт подтверждения', E("!!document.querySelector('[data-kb-act]')") is True)
    page_ok('кабинет, сделка')
    E("document.querySelector('[data-kb-act]').click()")
    ok('сделка: акт подтверждён', wait("!document.querySelector('[data-kb-act]') && document.readyState === 'complete'") is True)

    # 8б. Режим приложения (установленное PWA, TWA, iPhone): своя панель и вкладки вместо шапки и меню сайта
    go('kvartiry/?src=pwa', 0)
    sp0 = E('window.__splash') is True                         # первый экран сеанса приложения — заставка «П.» при запуске
    sp_gone = wait("document.readyState === 'complete' && document.getElementById('ldr').classList.contains('gone') && !document.documentElement.classList.contains('pn-splash')", 6)
    ok('приложение: при запуске — заставка «П.», уходит сама (≤ 2,5 с на экране + уход)', sp0 and sp_gone is True, f'видна={sp0}, ушла={sp_gone}')
    go('kvartiry/novostroyki/?src=pwa', 0)
    ok('приложение: на следующем экране заставки нет (раз за запуск)', E('window.__splash') is False and not vis('#ldr'))
    go('kvartiry/?src=pwa', 1)
    shown = E("JSON.stringify(['body>header', 'body>footer', '#ldr', '#tabbar'].filter(s => { const e = document.querySelector(s); return e && e.getClientRects().length > 0; }))")
    ok('приложение: каталог без шапки, подвала, заставки и нижнего меню сайта', E("document.documentElement.classList.contains('pn-app')") is True and shown == '[]', f'видны: {shown}')
    tb = tabs()
    ok('приложение: панель и 5 вкладок, активна «Каталог»', vis('#pa .pa-bar') and vis('#pa .pa-tabs') and len(tb) == 5 and 'cat*' in tb, ' '.join(tb))
    t1 = E("document.querySelector('#pa .pa-title').textContent")
    h1 = E("(() => { const l = [...document.querySelectorAll('.pa-lt, main h1, h1')].find(e => e.getClientRects().length > 0); return l ? l.textContent : ''; })()")
    ok('приложение: заголовок панели — как крупный заголовок экрана («Каталог»)', ' '.join(str(t1).split()) == ' '.join(str(h1).split()) == 'Каталог', f'{t1!r} / {h1!r}')
    miss = E(HIT); ok('приложение: каталог — палец попадает во все кнопки панели и вкладки', miss == '[]', miss)
    vp = E("document.querySelector('meta[name=viewport]').content")
    ok('приложение: экран под вырезом iPhone (viewport-fit=cover)', 'viewport-fit=cover' in str(vp), vp)
    page_ok('приложение, каталог')
    E("sessionStorage.clear()")                               # новая вкладка: своя sessionStorage, cookie и localStorage — общие
    go('kvartiry/', 2)
    ok('сайт: новая вкладка без ?src — обычный сайт, режим приложения не протёк',
       E("document.documentElement.classList.contains('pn-app')") is False and not vis('#pa') and vis('body>header')
       and 'viewport-fit' not in str(E("document.querySelector('meta[name=viewport]').content")))
    go('kvartiry/?src=pwa', 2)
    E("scrollTo(0, 1500)"); time.sleep(.8)
    y0 = E("Math.round(scrollY)")
    apt = E("(document.querySelector('.ct-card a[href*=\"kvartiry/\"]') || {}).href || ''")
    apt_path = urllib.parse.urlsplit(apt).path.lstrip('/')
    E("document.querySelector('.ct-card a[href*=\"kvartiry/\"]').click()")
    wait("!!document.querySelector('.ob-gal') && document.readyState === 'complete'"); time.sleep(.5)
    ob = E("(() => { const o = document.querySelector('.ob-bar'), t = document.querySelector('#pa .pa-tabs'); if (!o) return 'нет .ob-bar'; if (t && t.getClientRects().length) return 'вкладки видны'; const a = o.getBoundingClientRect(); return Math.abs(a.bottom - innerHeight) <= 1 ? true : a.bottom + ' / ' + innerHeight; })()")
    ok('приложение: квартира — «‹» на панели, внизу плашка с ценой, вкладок нет (экран «вглубь»)', vis('#pa .pa-back') and ob is True, str(ob))
    miss = E(HIT); ok('приложение: квартира — палец попадает в «‹», «Поделиться», ♡ и вкладки', miss == '[]', miss)
    page_ok('приложение, квартира')
    tap('#pa .pa-back')
    back = wait("location.pathname === '/kvartiry/' && document.readyState === 'complete' && location.pathname")
    time.sleep(.8); y1 = E("Math.round(scrollY)")
    ok('приложение: «‹» — назад в каталог на то же место', back == '/kvartiry/' and isinstance(y1, (int, float)) and abs(y1 - y0) <= 40, f'{back}: {y0} → {y1}')
    go(f'kabinet/sdelka/{did}/?src=pwa')                      # ссылка сразу на экран (push, ярлык): истории и referrer нет
    ok('приложение: ссылка сразу на сделку — это экран вкладки «Сделка» (сделка одна)',
       E("document.getElementById('pa').dataset.root") == '1' and 'deal*' in tabs(), ' '.join(tabs()))
    page_ok('приложение, сделка')
    go('kabinet/uvedomleniya/?src=pwa')
    miss = E(HIT); ok('приложение: кабинет — палец попадает во все кнопки панели и вкладки', miss == '[]', miss)
    tap('#pa .pa-back')
    p = wait("location.pathname === '/kabinet/profil/' && document.readyState === 'complete' && location.pathname")
    ok('приложение: экран открыт по ссылке — «‹» ведёт на экран его вкладки («Профиль»)', p == '/kabinet/profil/', E('location.href'))
    page_ok('приложение, профиль')
    def nav_from(path, ref):                                   # переход на экран с заданным referrer (как после входа или по ссылке)
        b.call('Page.navigate', url=B + path, referrer=B + ref)
        return wait(f"location.pathname === '/{path.split('?')[0]}' && document.readyState === 'complete' && location.pathname")
    go('kvartiry/'); nav_from('kabinet/uvedomleniya/?src=pwa', 'kabinet/vhod/')   # push → вход → экран: назад по истории — это вход или чужой сайт
    tap('#pa .pa-back')
    p = wait("location.pathname !== '/kabinet/uvedomleniya/' && document.readyState === 'complete' && location.pathname")
    ok('приложение: пришли со входа — «‹» на экран вкладки, а не назад на вход/каталог', p == '/kabinet/profil/', E('location.href'))
    go('kvartiry/'); nav_from('kabinet/uvedomleniya/?src=pwa', 'kvartiry/')
    E('history.back = () => {}')                               # назад не срабатывает (первая запись окна приложения)
    tap('#pa .pa-back')
    p = wait("location.pathname !== '/kabinet/uvedomleniya/' && document.readyState === 'complete' && location.pathname", 4)
    ok('приложение: назад не сработал — «‹» всё равно уводит на экран вкладки', p == '/kabinet/profil/', E('location.href'))
    go('kabinet/?src=pwa'); E('scrollTo(0, 0)'); E('window.__ptr = 1')
    drag(200, 120, 320)
    ok('приложение: «потяни — обновить» на главной кабинета обновляет экран', wait("document.readyState === 'complete' && window.__ptr !== 1") is True)
    page_ok('приложение, главная кабинета')
    go(apt_path); E('window.__ptr = 1')
    gy = E("(() => { const g = document.querySelector('.ob-gal'); if (!g) return -1; const r = g.getBoundingClientRect(); return Math.round(Math.min(r.bottom - 20, r.top + r.height / 2)); })()")
    if isinstance(gy, (int, float)) and gy > 0: drag(200, gy, gy + 200)
    ok('приложение: «потяни» по галерее квартиры страницу не обновляет', isinstance(gy, (int, float)) and gy > 0 and E('window.__ptr === 1') is True, f'y={gy}')
    n = E("caches.open('pn-pages').then(c => c.keys()).then(k => k.length)")
    tg = offline(True)
    try:
        go(apt_path, 2)
        ok('без сети: открытая раньше квартира — из копии, с плашкой «Нет сети»',
           E("!!document.querySelector('.ob-gal') && !document.title.startsWith('Нет сети')") is True and vis('#pa .pa-off'), f"{E('document.title')}; копий {n}; цели {tg}")
        page_ok('без сети, квартира')
        go('kabinet/', 2)
        ok('без сети: главная кабинета — из копии', E("!!document.querySelector('#pa') && !document.title.startsWith('Нет сети')") is True, E('document.title'))
        go(f'kabinet/sdelka/{did}/', 2)
        ok('без сети: сделка не хранится на телефоне — экран «Нет сети»', str(E('document.title')).startswith('Нет сети'), E('document.title'))
    finally:
        offline(False)
    E("sessionStorage.clear()"); go(f'kabinet/sdelka/{did}/')   # дальше — обычный сайт, как раньше

    # 9. выход
    E("document.querySelector('.kb-who [data-kb-logout]').click()")
    ok('выход: страница входа', wait("location.pathname === '/kabinet/vhod/' && location.pathname") == '/kabinet/vhod/')
    ok('выход: API кабинета закрыт', E("fetch('/api/me/me', {credentials: 'same-origin'}).then(r => r.status)") == 401)
    keys = E("caches.open('pn-pages').then(c => c.keys()).then(k => JSON.stringify(k.map(r => new URL(r.url).pathname).filter(p => p.startsWith('/kabinet/'))))")
    ok('выход: копии экранов кабинета стёрты с телефона', keys == '[]', keys)
    offline(True)
    try:
        go('kabinet/', 2)
        ok('выход, без сети: кабинета на телефоне нет — экран «Нет сети»', str(E('document.title')).startswith('Нет сети'), E('document.title'))
    finally:
        offline(False)

    # 9а. Гость в приложении: главная с поиском, вкладки, ♡ → «Избранное» с этого телефона
    go('kabinet/?src=pwa', 2)
    ok('гость: «Главная» приложения — поиск квартир', E('location.pathname') == '/kabinet/' and vis('.ap .ap-search') and not vis('[data-kb-gsearch]'), E('location.href'))
    tb = [t.rstrip('*') for t in tabs()]
    ok('гость: вкладки Главная · Каталог · Избранное · Ипотека · Войти', tb == ['home', 'cat', 'fav', 'ipo', 'in'], ' '.join(tb))
    page_ok('гость, главная')
    b.viewport(390, 1200, True); time.sleep(.5)               # лента «Выгодные предложения» — ниже первого экрана 844: на высоком телефоне она под пальцем
    gy = E("(() => { const s = [...document.querySelectorAll('.ap .ap-rail')].find(x => x.getClientRects().length && x.scrollWidth > x.clientWidth); if (!s) return -1; return Math.round(s.getBoundingClientRect().top + 30); })()")
    E('scrollTo(0, 0)'); E('window.__ptr = 1')
    fits = isinstance(gy, (int, float)) and 0 < gy < 950
    if fits: drag(200, gy, gy + 200)
    ok('гость: «потяни» по ленте квартир страницу не обновляет', fits and E('window.__ptr === 1') is True, f'y={gy}')
    b.viewport(390, 844, True); time.sleep(.3)
    go('kvartiry/', 2)
    fid = E("(document.querySelector('.ct-card [data-fav]') || {dataset: {}}).dataset.fav || ''")
    E("document.querySelector('.ct-card [data-fav]').click()"); time.sleep(.4)
    E("document.querySelector('#pa .pa-tab[data-tab=fav]').click()")
    wait("location.pathname === '/kabinet/izbrannoe/' && document.readyState === 'complete'"); time.sleep(.5)
    ids = E("JSON.stringify([...document.querySelectorAll('[data-kb-fav]')].map(c => c.dataset.kbFav))")
    ok('гость: ♡ в каталоге → вкладка «Избранное» → эта квартира', bool(fid) and ids == json.dumps([str(fid)]), f"♡ {fid}, в избранном {ids}, {E('location.search')}")
    page_ok('гость, избранное')
    E("document.querySelector('[data-kb-unfav-local]').click()")
    ok('гость: «Убрать» → «Пока пусто»', wait("document.body.innerText.includes('Пока пусто')") is True)
    E("sessionStorage.clear()")                               # вход через бота — в обычном сайте, как раньше

    # 9б. вход через бота (по умолчанию — код из бота вводится на сайте). Бот «настроен» только на время старта входа;
    # Telegram — имитация вебхука в отдельном PHP с подменой HTTP: наружу ничего не уходит.
    def bot(mode):
        r = subprocess.run([A.php, botphp, os.path.abspath(A.db), ROOT, priv, mode, PHONE], capture_output=True, text=True, encoding='utf-8')
        return r.stdout.strip()
    code2 = ''
    try:
        bot('on')
        go('kabinet/vhod/'); wait("document.readyState === 'complete'"); time.sleep(.5)
        fill('[data-kb-login] [name=phone]', PHONE10); E("document.querySelector('[data-kb-login] [name=consent]').checked = true")
        E("document.querySelector('[data-kb-login] button[type=submit]').click()")
        ok('бот: страница ждёт подтверждения в Telegram', wait("!document.querySelector('[data-kb-wait]').hidden") is True)
        code2 = bot('sim')
    finally:
        bot('off')
    ok('бот: после «Поделиться номером» пришёл код', len(code2) == 6 and code2.isdigit(), code2[:200])
    ok('бот: страница сама перешла к вводу кода, без кода не вошла',
       wait("!document.querySelector('[data-kb-code]').hidden && document.querySelector('.kb-steps').hidden && location.pathname === '/kabinet/vhod/'") is True)
    fill('[data-kb-code] [name=code]', code2); E("document.querySelector('[data-kb-code] button[type=submit]').click()")
    ok('бот: вход по коду из бота', wait("location.pathname === '/kabinet/' && location.pathname") == '/kabinet/', E('location.pathname'))
    page_ok('кабинет после входа через бота')
    E("document.querySelector('.kb-who [data-kb-logout]').click()")
    ok('бот: выход', wait("location.pathname === '/kabinet/vhod/' && location.pathname") == '/kabinet/vhod/')

    # 10. PWA: манифест, установка, сервис-воркер, без сети
    m = b.call('Page.getAppManifest')
    ok('PWA: манифест без ошибок', not m.get('errors'), json.dumps(m.get('errors'), ensure_ascii=False))
    inst = b.call('Page.getInstallabilityErrors').get('installabilityErrors', [])
    ok('PWA: приложение можно установить', not inst, json.dumps(inst, ensure_ascii=False))
    swu = E("Promise.race([navigator.serviceWorker.ready.then(r => r.active && r.active.scriptURL), new Promise(r => setTimeout(() => r('нет'), 15000))])")
    regs = E("navigator.serviceWorker.getRegistrations().then(r => r.map(x => x.scope + (x.active ? ' active' : x.installing ? ' installing' : ' -')).join())")
    swerr = [ev['params']['errorMessage']['errorMessage'] for ev in getattr(b, 'events', []) if ev['method'] == 'ServiceWorker.workerErrorReported']
    ok('PWA: сервис-воркер работает', str(swu).endswith('/sw.js'), '' if str(swu).endswith('/sw.js') else f'{swu}; регистрации: {regs}; ошибки: {swerr[-2:]}')
    tg = offline(True)
    try:
        go('kabinet/', 2)
        ok('PWA: без сети — экран «Нет сети»', str(E('document.title')).startswith('Нет сети'), f"{E('document.title')}; цели: {tg}")
    finally:
        offline(False)
    b.shot(os.path.join(OUT, 'offline.png'))
except Exception as ex:
    ok('сценарий дошёл до конца', False, repr(ex)[:300])
finally:
    b.close()
fails = [x[5:] for x in RES if x.startswith('FAIL')]
open(os.path.join(OUT, 'cabinet_live.txt'), 'w', encoding='utf-8').write('\n'.join(RES) + f'\nerrors={fails}\n')
print(f'\nпунктов: {len(RES)}, ошибок: {len(fails)}\nerrors={fails}')
sys.exit(1 if fails else 0)
