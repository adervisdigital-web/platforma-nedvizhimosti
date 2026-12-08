<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
// 04.12: у заказчика страница входа в админку была просто чёрной. Блокировщик рекламы (общий список EasyList) прячет элементы с классами
// .ad-card, .ad-main, .ad-side, .ad-btn, .ad-box, .ad-hint, .ad-panel, .ad-bar, .ad-code, .ad-inline, .ad-t, .ad-click — а у админки
// все классы были с префиксом «ad-». Теперь префикс «cp-» (control panel), тело — class="cp". Классы ad, ads, ad-*, advert* не использовать.

function pn_adblock_bad(string $html): array {
    $bad = [];
    preg_match_all('~\bclass="([^"]*)"~', $html, $m);
    foreach ($m[1] as $list) foreach (preg_split('~\s+~', trim($list)) as $c)
        if (preg_match('~^(ad|ads|ad-.*|ads-.*|advert.*|banner.*|sponsor.*)$~i', $c)) $bad[$c] = true;
    preg_match_all('~\bid="([^"]*)"~', $html, $m);
    foreach ($m[1] as $id) if (preg_match('~^(ad|ads|ad[-_].*|advert.*|banner.*)$~i', $id)) $bad['#' . $id] = true;
    return array_keys($bad);
}

pn_t('админка: ни одного класса, который прячут блокировщики рекламы (вход, обзор, заявки, клиенты, сделки, настройки, списки)', function () {
    pn_auth_fixture();
    pn_eq(pn_adblock_bad(pn_route('GET', '/admin/login')[2]), [], 'страница входа');
    pn_eq(Auth::login('boss', 'Верный-пароль-1'), true);
    foreach (['/admin/overview', '/admin/leads', '/admin/clients', '/admin/deals', '/admin/settings', '/admin/apartments', '/admin/apartments/new',
              '/admin/houses', '/admin/users', '/admin/password', '/admin/feeds'] as $p) {
        [$code, , $h] = pn_route('GET', $p);
        pn_ok($code === 200 && str_contains($h, 'class="cp'), "$p: $code, разметка админки");
        pn_eq(pn_adblock_bad($h), [], $p);
    }
});

pn_t('админка: в стилях и скрипте админки нет селекторов .ad / .ad-*', function () {
    $root = pn_config()['root'] . '/public/assets/';
    foreach (['css/admin.css', 'js/admin.js'] as $f) {
        $s = file_get_contents($root . $f);
        pn_ok(!preg_match('~(?<![\w-])\.ad(?:-[a-z0-9]|(?![\w-]))~i', $s), "$f: селекторы .ad / .ad-*");
        pn_ok(!preg_match("~['\"]ad-[a-z]~", $s), "$f: строки 'ad-…'");
    }
});
