<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Экраны приложения в своём виде (макет docs/app_mockup/, 2026-12-03): «Главная» с поиском и лентами, каталог с шапкой и шторкой
// фильтров, квартира со строками разделов. Только в приложении (.pa-only); сайт в браузере — прежний (.pa-web).
function pn_as2_fixture(bool $login = false): ?int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; unset($_SERVER['HTTP_X_CSRF']);
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    if (!$login) return null;
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    $_COOKIE[ClientAuth::MARK] = '1';
    return $id;
}
function pn_as2_block(string $html, string $cls): string {               // первый блок <div class="$cls"> … до парного </div>
    $at = strpos($html, '<div class="' . $cls . '"');
    if ($at === false) return '';
    $depth = 0;
    preg_match_all('~<(/?)div\b[^>]*>~', $html, $m, PREG_OFFSET_CAPTURE, $at);
    foreach ($m[0] as $k => [$tag, $pos]) { $depth += $m[1][$k][0] === '/' ? -1 : 1; if ($depth === 0) return substr($html, $at, $pos + 6 - $at); }
    return '';
}

pn_t('стили экранов приложения подключены везде, где есть оболочка; вне приложения — скрыты', function () {
    pn_as2_fixture();
    foreach (['/kvartiry/', '/kabinet/', '/kabinet/vhod/', '/ipoteka/'] as $p) pn_ok(str_contains(pn_route('GET', $p)[2], 'assets/css/appscreens.css'), "appscreens.css на $p");
    $css = str_replace(' ', '', file_get_contents(pn_config()['root'] . '/public/assets/css/appscreens.css'));
    pn_ok(str_contains($css, 'html:not(.pn-app).pa-only{display:none!important}'), 'только для приложения — вне его скрыто');
    pn_ok(str_contains($css, '.pn-app.pa-web{display:none!important}'), 'только для сайта — в приложении скрыто');
    pn_ok(in_array(pn_asset_v('/assets/css/appscreens.css'), pn_pwa_shell(), true), 'сервис-воркер берёт стили при установке');
});

pn_t('витрина (DEMO): стили экранов подключены — разметка приложения в ней скрыта', function () {
    pn_as2_fixture();
    $GLOBALS['PN_DEMO'] = true; $GLOBALS['PN_CONFIG_RESET'] = true;
    $h = pn_route('GET', '/kvartiry/')[2];
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    pn_ok(str_contains($h, 'class="ap-stk pa-only"') && str_contains($h, 'assets/css/appscreens.css'), 'разметка есть — стили, которые её прячут, тоже');
    pn_ok(!str_contains($h, 'assets/css/appshell.css'), 'оболочки приложения в витрине по-прежнему нет');
});

pn_t('главная сайта в приложении открывает «Главную» приложения (кроме окон ?open=)', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/appmode.js');
    pn_ok(str_contains($js, "location.pathname === '/'") && str_contains($js, "location.replace('/kabinet/'") && str_contains($js, 'open='), 'переход и исключение');
});

pn_t('«Главная» приложения у гостя: поиск, подборки, разделы, ленты, ипотека, дома, вход; браузерный вид — отдельно', function () {
    pn_as2_fixture();
    $h = pn_route('GET', '/kabinet/')[2];
    $ap = pn_as2_block($h, 'ap pa-only');
    pn_ok($ap !== '', 'блок приложения');
    pn_ok(str_contains($ap, 'action="/kvartiry/"') && str_contains($ap, 'name="q"'), 'поиск ведёт в каталог (q — ЖК, район, улица)');
    pn_ok(str_contains($ap, 'href="/kvartiry/#filters"'), 'кнопка фильтров открывает шторку каталога');
    pn_ok(str_contains($ap, 'href="/kvartiry/2-komnatnye/"') && str_contains($ap, 'href="/kvartiry/studii/"'), 'быстрые подборки — страницы каталога');
    foreach (['/kvartiry/novostroyki/', '/kvartiry/vtorichka/', '/doma/', '/remont/'] as $u) pn_ok(str_contains($ap, 'href="' . $u . '"'), "раздел $u");
    pn_ok(str_contains($ap, 'Выгодные предложения') && preg_match('~class="ap-card" href="/kvartiry/[a-z0-9-]+/"~', $ap) === 1, 'лента квартир со ссылками на квартиры');
    pn_ok(preg_match('~Платёж от [\d\s ]+₽~u', $ap) === 1 && str_contains($ap, 'href="/ipoteka/"'), 'ипотека: настоящий минимальный платёж');
    pn_ok(str_contains($ap, 'Проекты домов') && str_contains($ap, 'href="/doma/'), 'проекты домов');
    pn_ok(str_contains($ap, 'class="ap-inv" href="/kabinet/vhod/"'), 'приглашение войти');
    pn_ok(str_contains($h, '<div class="pa-web">') && str_contains($h, 'kb-gsearch'), 'в браузере — прежняя главная');
    pn_ok(str_contains($h, 'class="pa-logo"') && str_contains($h, 'class="pa-in" href="/kabinet/vhod/"'), 'панель: логотип и «Войти»');
});

pn_t('«Главная» приложения у клиента: свои карточки, ниже поиск и ленты, без приглашения войти', function () {
    pn_as2_fixture(true);
    $h = pn_route('GET', '/kabinet/')[2];
    $ap = pn_as2_block($h, 'ap pa-only');
    pn_ok(str_contains($h, 'Здравствуйте') && $ap !== '' && str_contains($ap, 'name="q"'), 'приветствие и поиск');
    pn_ok(!str_contains($ap, 'ap-inv'), 'без «Войдите»');
    pn_ok(str_contains($h, 'class="kb-tiles pa-web"'), 'плитки «с чего начать» — только в браузере');
    pn_ok(str_contains($h, 'class="pa-logo"') && !str_contains($h, 'class="pa-in"'), 'панель: логотип, без «Войти»');
});

pn_t('каталог в приложении: крупный заголовок, поиск, «Фильтры» + подборки, шторка; фото-шапка и SEO-списки — только сайт', function () {
    pn_as2_fixture();
    $h = pn_route('GET', '/kvartiry/')[2];
    $cath = pn_as2_block($h, 'ap-stk pa-only');
    pn_ok(str_contains($h, '<p class="pa-lt pa-only">Каталог<i'), 'заголовок «Каталог.»');
    pn_ok(str_contains($h, '<p class="pa-title">Каталог</p>'), 'в панели при прокрутке — тоже «Каталог»');
    pn_ok(str_contains($cath, 'action="kvartiry/"') && str_contains($cath, 'name="q"'), 'поиск по текущей подборке');
    pn_ok(str_contains($cath, 'data-ct-ftog-x') && str_contains($cath, 'href="kvartiry/novostroyki/"'), 'кнопка фильтров и подборки');
    pn_ok(str_contains($h, '<section class="sx-hero pa-web"') && str_contains($h, '<nav class="ct-pills pa-web"') && str_contains($h, '<section class="ct-links pa-web">'), 'сайт — как был');
    pn_ok(str_contains($h, 'class="ct-sh-h pa-only"') && str_contains($h, 'data-ct-fdone') && str_contains($h, 'data-ct-shade'), 'шторка: шапка, «Показать», затемнение');
    $n = pn_route('GET', '/kvartiry/novostroyki/')[2];
    pn_ok(str_contains($n, '<p class="pa-lt pa-only">Новостройки<i'), 'подборка: короткий заголовок без «в Екатеринбурге»');
    $q = pn_route('GET', '/kvartiry/?q=' . rawurlencode('Липовый'))[2];
    pn_ok(str_contains(pn_as2_block($q, 'ap-stk pa-only'), 'value="Липовый"'), 'поиск помнит запрос');
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/catalog.css');
    pn_ok(str_contains($css, '.ct-filters>label.ct-f:first-of-type'), 'сайт: цена в форме фильтров по-прежнему на всю ширину');
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/catalog.js');
    foreach (['data-ct-ftog-x', 'data-ct-fdone', 'data-ct-cnt-x', "'#filters'", 'ct-lock'] as $s) pn_ok(str_contains($js, $s), "catalog.js: $s");
});

pn_t('квартира в приложении: фото от края, разделы — строками с подписью, строка ЖК, звонок в плашке', function () {
    pn_as2_fixture();
    $a = Repo::apartments()[0];
    $h = pn_route('GET', '/kvartiry/' . $a['slug'] . '/')[2];
    pn_ok(preg_match('~<body class="pg[^"]* pg-ob~', $h) === 1, 'экран объекта (pg-ob)');
    foreach (['params' => 'list', 'map' => 'pin'] as $id => $ico)
        pn_ok(preg_match('~id="' . $id . '" data-pa-row="' . $ico . '"><h2 data-sum="[^"]+">~', $h) === 1, "раздел #$id — строка с подписью");
    pn_ok(preg_match('~data-pa-row="pct"><h2 data-sum=~', $h) === 1, 'ипотека — строка');
    pn_ok(str_contains($h, 'class="ob-call pa-only" href="tel:'), 'звонок в плашке');
    pn_ok(preg_match('~class="ob-mortlink" href="#mort">.*?<small class="pa-only">[^<]*взнос 20~su', $h) === 1, 'ипотека: программа и взнос');
    if ($a['complex']) pn_ok(str_contains($h, 'data-pa-link="zk"'), 'строка ЖК');
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/appshell.js');
    pn_ok(str_contains($js, "'[data-pa-row] > h2'") && str_contains($js, 'pa-open') && str_contains($js, "'.pa-lt, main h1, h1'"), 'appshell.js: строки и заголовок панели');
    $d = Repo::houses()[0];
    $hh = pn_route('GET', '/doma/' . $d['slug'] . '/')[2];
    pn_ok(str_contains($hh, 'data-pa-row="plan"') && str_contains($hh, 'class="ob-call pa-only"'), 'дом — так же');
});
