<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Сайт в браузере на телефоне: одно нижнее меню везде (как вкладки приложения), кнопка «Установить приложение», короткая заставка.
function pn_wn_fixture(bool $login = false, bool $deal = false): ?int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; unset($_SERVER['HTTP_X_CSRF']);
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    if (!$login) return null;
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    $_COOKIE[ClientAuth::MARK] = '1';
    return $id;
}
function pn_wn_bar(string $html): string { return preg_match('~<nav class="wt" id="tabbar"[^>]*>.*?</nav>~s', $html, $m) ? $m[0] : ''; }
function pn_wn_items(string $bar): array {
    preg_match_all('~<a class="pa-tab" data-tab="([a-z]+)" href="([^"]*)"( aria-current="page")?>.*?<span>([^<]+)</span>~s', $bar, $m, PREG_SET_ORDER);
    return array_map(fn($x) => ['key' => $x[1], 'href' => $x[2], 'on' => $x[3] !== '', 'label' => $x[4]], $m);
}
$wn_on = fn(array $t) => implode(',', array_column(array_filter($t, fn($x) => $x['on']), 'key'));

pn_t('меню сайта на телефоне: вкладки гостя и клиента — как в приложении, «Главная» — главная сайта', function () use ($wn_on) {
    $g = pn_web_tabs('/kvartiry/', null, false);
    pn_eq(array_column($g, 'label'), ['Главная', 'Каталог', 'Избранное', 'Ипотека', 'Войти']);
    pn_eq(array_column($g, 'href'), ['/', '/kvartiry/', '/kabinet/izbrannoe/', '/ipoteka/', '/kabinet/vhod/']);
    $c = ['id' => 1, 'phone' => '+79123456789'];
    pn_eq(array_column(pn_web_tabs('/', $c, true), 'label'), ['Главная', 'Каталог', 'Избранное', 'Сделка', 'Кабинет']);
    pn_eq(array_column(pn_web_tabs('/', $c, false), 'label'), ['Главная', 'Каталог', 'Избранное', 'Записи', 'Кабинет']);
    pn_eq(array_column(pn_web_tabs('/', $c, true), 'href')[4], '/kabinet/', '«Кабинет» — главная кабинета');
    foreach (['/' => 'home', '/kvartiry/1-zhk-lipovyy-skver/' => 'cat', '/zhk/lipovyy-skver/' => 'cat', '/doma/' => 'cat', '/ipoteka/' => 'ipo',
              '/kabinet/vhod/' => 'in', '/kabinet/' => 'in', '/kabinet/izbrannoe/' => 'fav', '/remont/' => ''] as $p => $k)
        pn_eq($wn_on(pn_web_tabs($p, null, false)), $k, "гость $p");
    foreach (['/kabinet/' => 'cab', '/kabinet/profil/' => 'cab', '/kabinet/uvedomleniya/' => 'cab', '/kabinet/sdelka/7/' => 'deal', '/kabinet/zapisi/' => 'cab'] as $p => $k)
        pn_eq($wn_on(pn_web_tabs($p, $c, true)), $k, "клиент со сделкой $p");
    pn_eq($wn_on(pn_web_tabs('/kabinet/zapisi/', $c, false)), 'zap', 'клиент без сделки — «Записи»');
});
pn_t('одно меню на главной, страницах сайта и в кабинете (без «Чат 24/7» и старого меню кабинета)', function () use ($wn_on) {
    pn_wn_fixture(false);
    $h = pn_route('GET', '/')[2]; $bar = pn_wn_bar($h); $it = pn_wn_items($bar);
    pn_eq(count($it), 5, 'главная: 5 вкладок'); pn_eq($it[0]['href'], './', 'ссылки сайта — от <base>'); pn_eq($wn_on($it), 'home');
    pn_ok(!str_contains($bar, 'Чат'), 'чат — круглой кнопкой, не в меню');
    $it = pn_wn_items(pn_wn_bar(pn_route('GET', '/kvartiry/')[2]));
    pn_eq(array_column($it, 'href'), ['./', 'kvartiry/', 'kabinet/izbrannoe/', 'ipoteka/', 'kabinet/vhod/']); pn_eq($wn_on($it), 'cat');
    $h = pn_route('GET', '/kabinet/vhod/')[2]; $it = pn_wn_items(pn_wn_bar($h));
    pn_eq(array_column($it, 'href'), ['/', '/kvartiry/', '/kabinet/izbrannoe/', '/ipoteka/', '/kabinet/vhod/'], 'кабинет — ссылки от корня');
    pn_eq($wn_on($it), 'in'); pn_ok(!str_contains($h, 'kb-tabs'), 'старого меню кабинета нет');
    pn_wn_fixture(true);
    $h = pn_route('GET', '/kabinet/')[2]; $it = pn_wn_items(pn_wn_bar($h));
    pn_eq(array_column($it, 'label'), ['Главная', 'Каталог', 'Избранное', 'Записи', 'Кабинет']); pn_eq($wn_on($it), 'cab');
    pn_ok(!str_contains($h, 'kb-tabs'), 'клиент: старого меню кабинета нет');
    pn_eq(pn_wn_items(pn_wn_bar(pn_route('GET', '/ipoteka/')[2]))[4]['label'], 'Кабинет', 'на сайте после входа — «Кабинет» вместо «Войти»');
});
pn_t('иконки вкладок — вне скрытой оболочки, меню скрыто в приложении и на ПК', function () {
    pn_wn_fixture(false);
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(preg_match('~<svg class="pa-sprite"[^>]*>.*?<symbol id="pa-home"~s', $h) === 1 && strpos($h, 'class="pa-sprite"') < strpos($h, '<div class="pa" id="pa"'), 'набор иконок перед #pa (иначе внутри display:none)');
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/appshell.css');
    pn_ok(str_contains($css, '#tabbar.wt{display:none}'), 'по умолчанию (ПК) меню нет');
    pn_ok(preg_match('~#tabbar\.wt\{[^}]*--pa-bot:env\(safe-area-inset-bottom~', $css) === 1, 'отступ снизу задан и вне приложения (иначе calc() пустой и меню не прилипает к низу)');
    pn_ok(preg_match('~@media \(max-width:800px\)\{[^@]*html:not\(\.pn-app\) #tabbar\.wt\{display:flex~', $css) === 1, 'телефон, браузер — видно');
    pn_ok(str_contains($css, 'body.pg:has(.ob-bar) #tabbar.wt{display:none}'), 'квартира и дом — плашка с ценой вместо меню, как было');
    pn_ok(!str_contains($css, '.chatfab{display:flex'), 'круглой кнопки чата на телефоне нет — она закрывала каталог');
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(preg_match('~<button type="button" class="hb-ic hb-chat" data-chat aria-label="Чат 24/7">~', $h) === 1, 'чат на телефоне — в шапке, вместо сердечка (избранное — в нижнем меню)');
    $sc = file_get_contents(pn_config()['root'] . '/public/assets/css/site.css');
    pn_ok(str_contains($sc, '.hb .hb-chat{display:none!important}') && preg_match('~@media\(max-width:800px\)\{\.hb \.hb-chat\{display:inline-flex!important\}\.hb:has\(\.hb-chat\) #favBtn\{display:none!important\}~', $sc) === 1, 'на ПК — как было');
    pn_ok(preg_match('~class="mn-app" data-pn-install hidden aria-label="Установить приложение">.*?<span class="mn-app-l">Установить приложение</span><span class="mn-app-s">Приложение</span>~s', $h) === 1, 'меню телефона: «Приложение» на узком экране, полный текст — на широком');
});
pn_t('кнопка «Установить приложение»: подвал, меню телефона, блок «Кабинет»; поведение — pwa.js', function () {
    pn_wn_fixture(false);
    $h = pn_route('GET', '/')[2];
    pn_eq(preg_match_all('~<(?:button|a)[^>]*data-pn-install[^>]*hidden~', $h), 3, 'главная: три кнопки, до проверки браузера скрыты');
    pn_eq(preg_match_all('~data-pn-install~', pn_route('GET', '/kvartiry/')[2]), 2, 'страница сайта: подвал и меню');
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/pwa.js');
    pn_ok(str_contains($js, '[data-pn-install]') && str_contains($js, '.prompt()'), 'системное окно установки (Android, ПК)');
    pn_ok(str_contains($js, 'На экран «Домой»'), 'iPhone — подсказка, как добавить на экран');
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/css/site.css'), '[data-pn-install][hidden]{display:none!important}'), 'hidden не перебивается display у .btn');
});
pn_t('заставка главной: не дольше 2,5 с и один раз за визит', function () {
    $t = file_get_contents(pn_config()['root'] . '/public/assets/js/splash.js');   // с 2026-12-03 — общий скрипт заставки (встроен в главную)
    pn_ok(str_contains($t, 'MAX = 2500'), 'предел 2,5 с (на 3G было до ~6 с)');
    pn_ok(str_contains($t, "'pn_ldr_t'") && str_contains($t, '30 * 60 * 1000'), 'показывали меньше 30 минут назад — без заставки');
    pn_ok(str_contains($t, 'document.referrer'), 'пришли с другой страницы сайта — без заставки');
});
pn_t('плитки кабинета: подпись в две строки не наезжает на заголовок', function () {
    $css = file_get_contents(pn_config()['root'] . '/public/assets/css/kabinet.css');
    pn_ok(preg_match('~\.kb-tile \{[^}]*display: flex; flex-direction: column; justify-content: flex-end;~', $css) === 1, 'заголовок и подпись — столбиком у нижнего края');
    pn_ok(!preg_match('~\.kb-tile b \{[^}]*position: absolute~', $css) && !preg_match('~\.kb-tile small \{[^}]*position: absolute~', $css), 'без абсолютных отступов текста');
});
