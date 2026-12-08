<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Режим приложения: оболочка (панель + вкладки), включение, гостевые экраны (план docs/superpowers/plans/2026-12-02-app-mode.md).
function pn_as_fixture(bool $login = false): ?int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; unset($_SERVER['HTTP_X_CSRF']);
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    if (!$login) return null;
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    $_COOKIE[ClientAuth::MARK] = '1';
    return $id;
}
$pn_on = fn(array $t) => array_values(array_column(array_filter($t, fn($x) => $x['on']), 'key'));

pn_t('вкладки гостя', function () use ($pn_on) {
    $t = pn_app_tabs('/kvartiry/', null, false);
    pn_eq(array_column($t, 'label'), ['Главная', 'Каталог', 'Избранное', 'Ипотека', 'Войти']);
    pn_eq(array_column($t, 'href'), ['/kabinet/', '/kvartiry/', '/kabinet/izbrannoe/', '/ipoteka/', '/kabinet/vhod/']);
    pn_eq($pn_on($t), ['cat']);
    pn_eq($pn_on(pn_app_tabs('/zastroyshchikam/', null, false)), [], 'страница для застройщиков — не каталог');
});
pn_t('вкладки клиента: со сделкой и без', function () use ($pn_on) {
    $c = ['id' => 1, 'phone' => '+79123456789'];
    pn_eq(array_column(pn_app_tabs('/kabinet/', $c, true), 'label'), ['Главная', 'Каталог', 'Избранное', 'Сделка', 'Профиль']);
    pn_eq(array_column(pn_app_tabs('/kabinet/', $c, false), 'label'), ['Главная', 'Каталог', 'Избранное', 'Записи', 'Профиль']);
    pn_eq($pn_on(pn_app_tabs('/kabinet/sdelka/7/', $c, true)), ['deal']);
    pn_eq($pn_on(pn_app_tabs('/kabinet/uvedomleniya/', $c, true)), ['prof']);
    pn_eq($pn_on(pn_app_tabs('/doma/severnyy-ural-235/', $c, true)), ['cat']);
});
pn_t('корневой экран и вложенный', function () {
    $t = pn_app_tabs('/kvartiry/', null, false);
    pn_ok(pn_app_is_root('/kvartiry/', $t)); pn_ok(!pn_app_is_root('/kvartiry/1-zhk-lipovyy-skver/', $t)); pn_ok(!pn_app_is_root('/remont/', $t));
});
pn_t('оболочка есть на главной, подстраницах и в кабинете; без h1; заголовок из h1 страницы', function () {
    pn_as_fixture(false);
    foreach (['/', '/kvartiry/', '/ipoteka/', '/remont/', '/privacy/', '/kabinet/vhod/', '/kvartiry/1-zhk-lipovyy-skver/'] as $p) {
        [$code, , $h] = pn_route('GET', $p);
        pn_eq($code, 200, $p);
        pn_eq(substr_count($h, 'id="pa"'), 1, "оболочка $p");
        pn_eq(preg_match_all('~<h1[\s>]~', $h), 1, "один h1 $p");
    }
    pn_ok(str_contains(pn_route('GET', '/ipoteka/')[2], 'class="pa-title">Ипотека на квартиру в Екатеринбурге</'), 'заголовок панели = h1');
    $apt = pn_route('GET', '/kvartiry/1-zhk-lipovyy-skver/')[2];
    pn_ok(str_contains($apt, 'id="pa" data-root="0" data-home="kvartiry/"'), 'квартира: вложенный экран, «‹» без истории — в каталог');
    pn_ok(str_contains($apt, 'class="pa-share" data-share') && str_contains($apt, 'class="pa-fav" data-fav="1"'), 'квартира: поделиться и ♡ с номером квартиры');
    $cat = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($cat, 'data-root="1"') && !str_contains($cat, 'class="pa-fav"') && !str_contains($cat, 'class="pa-bell"'), 'каталог гостя: корень, без ♡ и колокольчика');
    pn_ok(str_contains(pn_route('GET', '/kabinet/vhod/')[2], 'data-tab="in" href="/kabinet/vhod/" aria-current="page"'), 'вход — вкладка «Войти»');
});
pn_t('клиент: колокольчик с числом на корневом экране, вкладки после входа', function () {
    $id = pn_as_fixture(true);
    notify($id, 'deal', 'Тест', 'Текст', '/kabinet/', 1_000_000);
    $h = pn_route('GET', '/kabinet/')[2];
    pn_ok(preg_match('~class="pa-bell"[^>]*>.*?<b>1</b>~s', $h), 'колокольчик и 1 непрочитанное');
    pn_ok(str_contains($h, 'data-tab="zap"') && str_contains($h, 'data-tab="prof"') && !str_contains($h, 'data-tab="in"'), 'вкладки клиента без сделки');
    $cat = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($cat, 'data-tab="prof"') && str_contains($cat, 'class="pa-bell"'), 'на сайте тоже вкладки клиента и колокольчик');
});
pn_t('одна сделка: экран сделки — корень вкладки', function () {
    $id = pn_as_fixture(true);
    $d = deal_create($id, 'kvartira', 'Квартира', 'kvartiry/1-zhk-lipovyy-skver/', 'Екатеринбург', null);
    $h = pn_route('GET', "/kabinet/sdelka/$d/")[2];
    pn_ok(str_contains($h, 'id="pa" data-root="1" data-home="/kabinet/sdelka/"'), 'корень вкладки «Сделка»');
    deal_create($id, 'kvartira', 'Квартира 2', 'kvartiry/1-zhk-lipovyy-skver/', 'Екатеринбург', null);
    pn_ok(str_contains(pn_route('GET', "/kabinet/sdelka/$d/")[2], 'id="pa" data-root="0"'), 'сделок две — вложенный экран');
});
pn_t('витрина — без оболочки', function () {
    pn_as_fixture(false); $GLOBALS['PN_DEMO'] = true; $GLOBALS['PN_CONFIG_RESET'] = true;
    try { pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'id="pa"')); pn_ok(!str_contains(pn_route('GET', '/')[2], 'id="pa"')); }
    finally { $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }
});
pn_t('appmode.js в head до стилей — на главной, подстраницах и в кабинете; в кабинете без встроенных скриптов', function () {
    pn_as_fixture(false);
    foreach (['/', '/kvartiry/', '/kabinet/vhod/'] as $p) {
        $h = pn_route('GET', $p)[2]; $head = substr($h, 0, (int) strpos($h, '</head>'));
        $js = strpos($head, 'assets/js/appmode.js'); $css = strpos($head, 'rel="stylesheet"');
        pn_ok($js !== false && $css !== false && $js < $css, "appmode.js раньше стилей: $p");
        pn_ok(!preg_match('~<script[^>]+appmode\.js[^>]*\b(defer|async)\b~', $head), "appmode.js блокирующий: $p");
        pn_ok(str_contains($head, 'assets/css/appshell.css') && str_contains($h, 'assets/js/appshell.js'), "стили и скрипт оболочки: $p");
    }
    pn_eq(preg_match_all('~<script(?![^>]*\bsrc=)(?![^>]*type="speculationrules")[^>]*>~', pn_route('GET', '/kabinet/vhod/')[2]), 0, 'в кабинете нет встроенных скриптов (кроме правил предзагрузки — по хешу)');
    $GLOBALS['PN_DEMO'] = true; $GLOBALS['PN_CONFIG_RESET'] = true;
    try { pn_ok(!preg_match('~<script[^>]+appmode\.js~', pn_route('GET', '/kvartiry/')[2]), 'витрина — без режима приложения'); }
    finally { $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }
});
pn_t('appmode.js: признаки приложения — не cookie', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/appmode.js');
    foreach (["display-mode: standalone", 'navigator.standalone', 'PlatformaApp-iOS', 'sessionStorage', "'pn-app'"] as $s) pn_ok(str_contains($js, $s), $s);
    pn_ok(!str_contains($js, 'document.cookie'), 'без cookie');
});
pn_t('оформление: безопасные зоны, на квартире вместо вкладок — плашка действия', function () {
    $css = str_replace(' ', '', file_get_contents(pn_config()['root'] . '/public/assets/css/appshell.css'));
    foreach (['env(safe-area-inset-top', 'env(safe-area-inset-bottom', '.pn-appbody:has(.ob-bar).pa-tabs{display:none}', 'overscroll-behavior-y', '#pa{display:none}', '.pn-appbody>header'] as $s)
        pn_ok(str_contains($css, $s), "в appshell.css: $s");
    pn_ok(str_contains(str_replace(' ', '', file_get_contents(pn_config()['root'] . '/public/assets/css/appscreens.css')), '.pn-app.ob-bar{'), 'плашка в appscreens.css');
});
pn_t('заставка: правило главной сайта (раз в 30 минут) в приложении не действует — там своя, при запуске', function () {
    pn_as_fixture(false);
    pn_ok(str_contains(pn_route('GET', '/')[2], "!html.classList.contains('pn-app')"), 'splash.js: правило главной — только вне приложения');
});
pn_t('сервис-воркер кэширует файлы оболочки', function () {
    $s = implode(' ', pn_pwa_shell());
    foreach (['/assets/js/appmode.js', '/assets/js/appshell.js', '/assets/css/appshell.css'] as $f) pn_ok(str_contains($s, $f), $f);
});
pn_t('мобильное меню главной = меню подстраниц; «Войти» гостя ведёт на вход', function () {
    pn_as_fixture(false);
    $tabs = fn($h) => preg_match('~<nav class="wt" id="tabbar".*?</nav>~s', $h, $m) ? preg_replace('~ aria-current="page"~', '', $m[0]) : '';   // одно меню телефона (2026-12-03)
    pn_eq($tabs(pn_route('GET', '/')[2]), $tabs(pn_route('GET', '/remont/')[2]));
    pn_ok(str_contains($tabs(pn_route('GET', '/')[2]), '<span>Каталог</span>') && str_contains($tabs(pn_route('GET', '/')[2]), 'href="kabinet/vhod/"'), 'на главной — «Каталог» и «Войти»');
    pn_ok(preg_match('~class="hb-cab[^"]*" href="kabinet/vhod/"~', pn_route('GET', '/kvartiry/')[2]), 'гость: шапка → вход');
    $_COOKIE[ClientAuth::MARK] = '1';
    pn_ok(preg_match('~class="hb-cab[^"]*" href="kabinet/"~', pn_route('GET', '/kvartiry/')[2]), 'вошедший: шапка → кабинет');
});
pn_t('гость: /kabinet/ — Главная с поиском, подборками и входом', function () {
    pn_as_fixture(false);
    [$c, , $h] = pn_route('GET', '/kabinet/');
    pn_eq($c, 200);
    pn_ok(preg_match('~<form[^>]+action="/kvartiry/"[^>]+method="get"~i', $h), 'поиск в каталог');
    foreach (['name="t"', 'name="r"', 'name="pmax"'] as $f) pn_ok(str_contains($h, $f), "поле $f");
    pn_ok(str_contains($h, 'в продаже <b>' . count(Repo::apartments()) . ' '), 'сколько квартир в продаже');
    foreach (['/kvartiry/skidki/', '/kvartiry/s-otdelkoy/', '/kvartiry/vtorichka/', '/doma/', '/remont/', '/ipoteka/', '/kabinet/vhod/'] as $u) pn_ok(str_contains($h, 'href="' . $u . '"'), $u);
    pn_eq(preg_match_all('~<h1[\s>]~', $h), 1, 'один h1');
    pn_eq(preg_match('~<script(?![^>]*\bsrc=)(?![^>]*type="speculationrules")~i', $h), 0, 'без встроенных скриптов');
    pn_ok(str_contains($h, 'id="pa" data-root="1"') && str_contains($h, 'data-tab="home" href="/kabinet/" aria-current="page"'), 'вкладка «Главная»');
    pn_ok(str_contains(pn_route('GET', '/kabinet/')[1]['X-Robots-Tag'] ?? '', 'noindex') || str_contains($h, 'noindex'), 'noindex');
});
pn_t('гость: избранное по ?ids= — мусор отброшен', function () {
    pn_as_fixture(false);
    pn_eq(pn_kb_guest_ids('ids=3,abc,-3,3,0,7,99999'), [3, 7, 99999]);
    pn_eq(pn_kb_guest_ids('ids[]=1&x=2'), []);
    pn_eq(count(pn_kb_guest_ids('ids=' . implode(',', range(1, 500)))), 100);
    $ids = array_slice(array_column(Repo::apartments(), 'id'), 0, 2);
    $h = pn_route('GET', '/kabinet/izbrannoe/?ids=' . implode(',', array_reverse($ids)) . ',99999,abc')[2];
    pn_eq(preg_match_all('~data-kb-fav="(\d+)"~', $h, $m), 2); pn_eq(array_map('intval', $m[1]), array_reverse($ids), 'порядок как в списке на телефоне');
    pn_ok(str_contains($h, 'data-kb-unfav-local') && !str_contains($h, 'data-kb-unfav="'), 'убрать — на телефоне, без запроса к серверу');
    pn_ok(str_contains($h, '/kabinet/vhod/?next=%2Fkabinet%2Fizbrannoe%2F'), 'войти, чтобы избранное было везде');
    $empty = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(str_contains($empty, 'Пока пусто') && str_contains($empty, '/kabinet/vhod/?next=%2Fkabinet%2Fizbrannoe%2F'), 'без ids — пусто и вход');
    pn_db()->exec('update apartments set published=0 where id=' . (int) $ids[0]);
    pn_eq(preg_match_all('~data-kb-fav="~', pn_route('GET', '/kabinet/izbrannoe/?ids=' . implode(',', $ids))[2]), 1, 'снятая с продажи — не показана');
});
pn_t('гость: остальные разделы кабинета — по-прежнему на вход', function () {
    pn_as_fixture(false);
    foreach (['/kabinet/zapisi/', '/kabinet/profil/', '/kabinet/sdelka/', '/kabinet/uvedomleniya/'] as $p) pn_eq(pn_route('GET', $p)[0], 302, $p);
    pn_eq(pn_route('GET', '/kabinet/zapisi/')[1]['Location'], '/kabinet/vhod/?next=%2Fkabinet%2Fzapisi%2F');
});
pn_t('клиент: /kabinet/ и избранное — как раньше, ?ids= не мешает', function () {
    pn_as_fixture(true);
    $h = pn_route('GET', '/kabinet/')[2];
    pn_ok(str_contains($h, 'Здравствуйте') && !str_contains($h, 'kb-gsearch') && !str_contains($h, 'class="ap-inv"'), 'личная главная (без формы и приглашения гостя)');
    pn_ok(!str_contains(pn_route('GET', '/kabinet/izbrannoe/?ids=1,2')[2], 'data-kb-unfav-local'), 'избранное клиента — с сервера');
});
pn_t('каталог (все квартиры на странице): комнаты, тип и поиск из ссылки применяются', function () {
    pn_as_fixture(false);
    $apts = Repo::apartments();
    pn_ok(count($apts) <= PN_CT_SERVER_MIN, 'режим «всё в странице»');
    $cards = fn(string $u) => preg_match_all('~<article class="ct-card~', pn_route('GET', $u)[2]);
    $two = count(array_filter($apts, fn($a) => (int) $a['rooms'] === 2));
    $new = count(array_filter($apts, fn($a) => $a['market'] === 'new'));
    pn_ok($two > 0 && $two < count($apts), 'в базе есть двушки и не только');
    pn_eq($cards('/kvartiry/?r=2'), $two, 'r=2');
    pn_eq($cards('/kvartiry/?t=new'), $new, 't=new');
    pn_eq($cards('/kvartiry/'), count($apts), 'без фильтра — все');
    pn_ok(preg_match('~name="r" value="2" data-ct-(extra|rooms)~', pn_route('GET', '/kvartiry/?r=2')[2]) === 1, 'фильтр виден форме (сброс его уберёт): скрытым полем или в выборе комнат');
});
pn_t('CSP кабинета: разрешены только встроенные правила предзагрузки', function () {
    $h = pn_security_headers('/kabinet/', true)['Content-Security-Policy'];
    pn_ok(preg_match("~script-src 'self' 'inline-speculation-rules' 'sha256-[A-Za-z0-9+/=]+';~", $h) === 1, $h);
    pn_ok(!preg_match("~script-src[^;]*unsafe-inline~", $h), 'скрипты без unsafe-inline (встроенные стили — можно)');
});
pn_t('appshell.js и appmode.js: «назад», переходы, предзагрузка без побочных действий', function () {
    $root = pn_config()['root'] . '/public/assets/js/';
    $js = file_get_contents($root . 'appshell.js'); $mode = file_get_contents($root . 'appmode.js');
    foreach (['pagereveal', 'skipTransition', "types.add"] as $s) pn_ok(str_contains($mode, $s), "appmode.js: $s");
    foreach (['pageswap', 'skipTransition', 'speculationrules', 'history.back()', 'data-pa-back', 'pa-sc', 'pa-t', 'data-pa-local', "rel = 'prefetch'"] as $s) pn_ok(str_contains($js, $s), "appshell.js: $s");
    pn_ok(str_contains($js, '/kabinet/uvedomleniya/'), 'уведомления не предзагружать: открытие отмечает их прочитанными');
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/appshell.css');
    foreach (['@view-transition', 'view-transition-name:pa-bar', 'view-transition-name:pa-tabs', 'active-view-transition-type(back)', 'prefers-reduced-motion'] as $s) pn_ok(str_contains($css, $s), "appshell.css: $s");
});
pn_t('appshell.js: «потяни — обновить» с исключениями, вибрация, «Нет сети»', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/appshell.js');
    foreach (['touchstart', 'touchmove', 'location.reload()', 'navigator.vibrate', 'Haptics', "'offline'", "'online'", '.ob-gal', 'leaflet-container', 'dialog[open]', 'aria-modal', 'overflowX', 'scrollY > 0'] as $s)
        pn_ok(str_contains($js, $s), $s);
    pn_ok(preg_match("~dataset\.root === '1'[^\n]*ptr|ptr[^\n]*dataset\.root === '1'~", $js), '«потяни» — только на корневых экранах вкладок');
});
pn_t('сервис-воркер: копии страниц без сети, личное — нет; выход их стирает', function () {
    pn_as_fixture(false);
    $js = pn_sw_js();
    foreach (['{{VERSION}}', '{{SHELL}}', '{{NO_CACHE}}', '{{PAGES_KB}}'] as $ph) pn_ok(!str_contains($js, $ph), "подставлено $ph");
    pn_ok(str_contains($js, "'pn-pages'") && str_contains($js, '["/kabinet/","/kabinet/izbrannoe/"]'), 'кэш копий и разрешённые страницы кабинета');
    pn_ok(str_contains($js, 'PAGES_MAX = 40'), 'не больше 40 копий');
    pn_ok(str_contains($js, "IMG = 'pn-img', IMG_MAX = 150") && str_contains($js, 'k !== IMG'), 'фото для копий — свой кэш с пределом, переживает обновление');
    pn_ok(str_contains($js, 'k !== CACHE && k !== PAGES'), 'обновление оболочки не стирает копии');
    pn_ok(str_contains($js, 'redirected') && str_contains($js, "searchParams.delete('src')"), 'переадресации не копируем, ?src= в ключ не входит');
    pn_ok(str_contains($js, "'Server-Timing', 'pn-copy'") && str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/appshell.js'), "t.name === 'pn-copy'"), 'копия помечена — плашка «показана сохранённая версия»');
    $kb = file_get_contents(pn_config()['root'] . '/public/assets/js/kabinet.js');
    pn_ok(str_contains($kb, "caches.delete('pn-pages')") && substr_count($kb, 'await dropPages()') >= 2, 'выход и удаление аккаунта стирают копии');
    $off = pn_route('GET', '/offline.html')[2];
    pn_ok(str_contains($off, "caches.open('pn-pages')") && str_contains($off, 'id="saved"'), 'экран «Нет сети» показывает сохранённые экраны');
    pn_ok(!str_contains(pn_route('GET', '/offline.html')[1]['Content-Security-Policy'] ?? '', 'script-src'), 'на экране «Нет сети» скрипт разрешён');
});
pn_t('экран входа стирает личные копии кабинета (сессия кончилась, выход на другом устройстве)', function () {
    $kb = file_get_contents(pn_config()['root'] . '/public/assets/js/kabinet.js');
    pn_ok(preg_match("~location\.pathname === '/kabinet/vhod/'.*caches\.open\('pn-pages'\).*startsWith\('/kabinet/'\)~s", $kb), 'на /kabinet/vhod/ копии /kabinet/* удаляются');
});
pn_t('в приложении карточка «Приложение на телефон» не предлагает установку', function () {
    $kb = file_get_contents(pn_config()['root'] . '/public/assets/js/kabinet.js');
    pn_ok(preg_match("~const standalone = \(\) => [^;]*classList\.contains\('pn-app'\)~", $kb) === 1, 'режим приложения = уже установлено (TWA, iPhone, ?src=pwa)');
    $card = file_get_contents(pn_config()['root'] . '/app/templates/kabinet/_app.php');
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/appshell.css');
    pn_ok(str_contains($card, 'kb-app-in') && str_contains($card, 'kb-app-web') && str_contains($css, '.pn-app .kb-app-web'), 'в приложении — заголовок и текст про уведомления, не про установку');
});
pn_t('кнопка кабинета с длинным текстом переносится внутри рамки', function () {
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/kabinet.css');
    pn_ok(preg_match('~\.kb-btn \{[^}]*text-align: center[^}]*\}~', $css) === 1, 'текст по центру');
    pn_ok(preg_match('~\.kb-btn \{[^}]*padding: 0 24px~', $css) === 0, 'есть отступ сверху и снизу — вторая строка не вылезает');
});
// ---- итоговая проверка ветки: исправления ----
pn_t('панель приложения нажимается (на сайте у всех header — pointer-events:none)', function () {
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/appshell.css');
    pn_ok(preg_match('~#pa \.pa-bar\{[^}]*pointer-events:auto~', $css) === 1, '«‹», ♡, «Поделиться», колокольчик принимают касание');
});
pn_t('iPhone: в приложении страница сайта уходит под вырез (viewport-fit=cover)', function () {
    $head = file_get_contents(pn_config()['root'] . '/app/templates/head.php');
    pn_ok(strpos($head, 'name="viewport"') !== false && strpos($head, 'name="viewport"') < strpos($head, 'appmode.js'), 'viewport объявлен до appmode.js');
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/appmode.js'), 'viewport-fit=cover'), 'appmode.js добавляет viewport-fit=cover только в приложении');
});
pn_t('ответы кабинета помечены: клиент или гость', function () {
    pn_as_fixture(false);
    pn_eq(pn_route('GET', '/kabinet/')[1]['X-PN-Who'] ?? '', 'guest', 'гость');
    pn_as_fixture(true);
    pn_eq(pn_route('GET', '/kabinet/')[1]['X-PN-Who'] ?? '', 'client', 'клиент');
    pn_eq(pn_route('GET', '/kabinet/izbrannoe/')[1]['X-PN-Who'] ?? '', 'client', 'избранное клиента');
});
pn_t('копии без сети — только в приложении; личные — до ответа «гость» и не дольше суток', function () {
    pn_as_fixture(false);
    $js = pn_sw_js();
    pn_ok(str_contains($js, "META = 'pn-meta'") && str_contains($js, 'k !== META'), 'метка приложения — свой кэш, переживает обновление');
    pn_ok(str_contains($js, "e.data.pn === 'app'"), 'метку ставит само приложение');
    pn_ok(substr_count($js, 'isApp()') >= 2, 'страницы и фото копируются только там, где открыто приложение');
    pn_ok(str_contains($js, "=== 'guest'") && substr_count($js, 'dropKb(') >= 2, 'ответ кабинета гостю стирает личные копии');
    pn_ok(str_contains($js, 'KB_TTL = 24 * 3600 * 1000') && str_contains($js, "'X-PN-Saved'"), 'личную копию старше суток не показываем');
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/appshell.js'), "postMessage({pn: 'app'})"), 'приложение сообщает воркеру о себе');
    $off = pn_route('GET', '/offline.html')[2];
    pn_ok(str_contains($off, 'X-PN-Saved') && str_contains($off, 'if (!r)'), 'список «Нет сети»: без просроченных личных копий, пропавшая запись не ломает список');
});
// ---- отложенные мелочи итоговой проверки (2026-12-03) ----
pn_t('«‹»: назад по истории — только если есть куда и не на экран входа; не сработал — на экран вкладки', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/appshell.js');
    pn_ok(str_contains($js, 'canGoBack'), 'Navigation API: есть ли запись «назад» в этом окне');
    pn_ok(str_contains($js, "'/kabinet/vhod/'"), 'пришли со входа (push → вход → экран) — не возвращаемся на вход');
    pn_ok(preg_match('~setTimeout\(\(\) => \{?\s*location\.href = back\.href~', $js) === 1, 'history.back() ничего не сделал — переход на экран вкладки');
});
pn_t('ЖК с фильтром из ссылки: фильтр виден, его можно сбросить, сортировка его не теряет', function () {
    pn_test_db();
    $h = pn_route('GET', '/zhk/lipovyy-skver/?r=2')[2];
    pn_ok(preg_match('~<form[^>]*data-ct-form[^>]*>.*?<input type="hidden" name="r" value="2" data-ct-extra>~s', $h) === 1, 'r — скрытое поле формы каталога (catalog.js кладёт его в адрес и в запросы)');
    pn_ok(str_contains($h, 'data-ct-reset') && str_contains($h, '2-комн.'), 'видно, что показаны 2-комнатные, и кнопка «показать все»');
    $h = pn_route('GET', '/zhk/lipovyy-skver/')[2];
    pn_ok(!str_contains($h, 'data-ct-extra'), 'без фильтра — без лишнего');
});
pn_t('подсказка «в избранном»: в приложении — про вкладку, на сайте — про шапку', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/shell.js');
    pn_ok(str_contains($js, 'во вкладке «Избранное»'), 'в приложении шапки нет — есть вкладка');
    pn_ok(str_contains($js, 'смотрите в шапке'), 'на сайте — по-прежнему шапка');
});
pn_t('«7/12 эт.» не разрывается в карточках', function () {
    pn_test_db();
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(preg_match('~\d+/\d+\x{00A0}эт\.~u', $h) === 1 && !preg_match('~\d+/\d+ эт\.~u', $h), 'каталог сайта');
    $tpl = file_get_contents(pn_config()['root'] . '/app/templates/kabinet/izbrannoe.php');
    pn_ok(!str_contains($tpl, "' эт.'"), 'избранное кабинета');
});
pn_t('сравнение в приложении: вход — на экране «Избранное» (шапки с «Сравнить» в приложении нет)', function () {
    pn_as_fixture(false);
    $h = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(preg_match('~<section[^>]*data-kb-cmp[^>]*hidden~', $h) === 1 && str_contains($h, 'href="/?open=cmp"'), 'гость: карточка «Сравнение» (видна, если в сравнении что-то есть) ведёт к таблице сравнения');
    pn_as_fixture(true);
    pn_ok(str_contains(pn_route('GET', '/kabinet/izbrannoe/')[2], 'data-kb-cmp'), 'клиент — тоже');
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/kabinet.js'), "localStorage.getItem('pn_cmp')"), 'число квартир в сравнении — с этого телефона');
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/shell.js'), 'Сравнить — во вкладке «Избранное»'), 'подсказка в приложении — туда же');
});
pn_t('сравнение в приложении: закрыли таблицу — обратно в «Избранное»', function () {
    $js = file_get_contents(pn_config()['root'] . '/src/js/04-sravnenie-i-izbrannoe.js');   // app.js собирается из src/js (cli.php bundle)
    pn_ok(preg_match("~classList\.contains\('pn-app'\)[^\n]*dlg\.addEventListener\('close', \(\) => history\.back\(\)~", $js) === 1, 'окно, открытое из «Избранного» (?open=), закрывается возвратом');
});
pn_t('избранное гостя: «на этом устройстве» (на ПК — не телефон)', function () {
    pn_as_fixture(false);
    $h = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(str_contains($h, 'сердечком на этом устройстве') && !str_contains($h, 'сердечком на этом телефоне'), 'текст под заголовком');
});
