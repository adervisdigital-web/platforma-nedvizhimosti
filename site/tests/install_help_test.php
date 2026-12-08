<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Подсказка «Установить приложение» (2026-12-03): на iPhone кнопкой с сайта не установить — Apple даёт «На экран „Домой“» только
// в своём меню Safari «Поделиться». Поэтому подсказка наглядная: шаги как в Safari, «•••» для iOS 26, стрелка к панели Safari,
// свой текст для Chrome на iPhone и для встроенных браузеров (Telegram, Instagram, VK) — «Откройте в Safari» и «Скопировать ссылку».
function pn_ih_fixture(bool $login = false): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    if ($login) { $id = (int) ClientAuth::findOrCreate('+79123456789')['id']; ClientAuth::issueSession($id); $_COOKIE[ClientAuth::MARK] = '1'; }
}

pn_t('подсказка установки: варианты по браузеру', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/pwa.js');
    foreach (["'ios-safari'", "'ios-browser'", "'inapp'", "'android'"] as $v) pn_ok(str_contains($js, $v), "вариант $v");
    pn_ok(str_contains($js, 'CriOS') && str_contains($js, 'FxiOS') && str_contains($js, 'EdgiOS'), 'другие браузеры iPhone');
    foreach (['Instagram', 'FBAN', 'Telegram', 'VKClient', '; wv\\)'] as $s) pn_ok(str_contains($js, $s), "встроенный браузер: $s");
});

pn_t('подсказка на iPhone: шаги как в Safari, iOS 26, стрелка, встроенный браузер', function () {
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/pwa.js');
    pn_ok(str_contains($js, 'На экран «Домой»') && str_contains($js, 'Открыть как веб-приложение') && str_contains($js, '«Добавить»'), 'шаги Safari');
    pn_ok(str_contains($js, "key('<b>•••</b>')") && str_contains($js, 'iOS 26'), 'iOS 26: «Поделиться» спрятана за «•••» — кнопка нарисована');
    pn_ok(str_contains($js, 'pi-arrow'), 'стрелка к панели Safari');
    pn_ok(str_contains($js, 'Открыть в Safari') && str_contains($js, 'Скопировать ссылку') && str_contains($js, 'clipboard.writeText'), 'встроенный браузер: в Safari и ссылка');
});

pn_t('окно подсказки: стили в общем файле — на сайте и в кабинете', function () {
    $root = pn_config()['root'];
    $css = str_replace(' ', '', file_get_contents($root . '/public/assets/css/install.css'));
    foreach (['.pi{', '.pi-key', '.pi-row', '.pi-tog', '.pi-arrow', '.pi-copy'] as $s) pn_ok(str_contains($css, $s), "install.css: $s");
    pn_ok(str_contains($css, 'prefers-reduced-motion'), 'стрелка без движения при «уменьшить движение»');
    pn_ok(!str_contains(file_get_contents($root . '/public/assets/css/site.css'), '.pi{'), 'из site.css перенесено');
    pn_ih_fixture();
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], 'assets/css/install.css'), 'сайт');
    pn_ok(str_contains(pn_route('GET', '/kabinet/vhod/')[2], '/assets/css/install.css'), 'кабинет');
    pn_ok(in_array(pn_asset_v('/assets/css/install.css'), pn_pwa_shell(), true), 'сервис-воркер');
});

pn_t('кабинет: на iPhone — кнопка «Как установить» вместо строки текста', function () {
    pn_ih_fixture(true);
    $h = pn_route('GET', '/kabinet/')[2];
    pn_ok(preg_match('~data-kb-ios[^>]*>.*?<button[^>]+data-pn-install[^>]*>Как установить</button>~s', $h) === 1, 'кнопка открывает ту же подсказку');
});
