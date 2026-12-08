<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Правки до запуска по анализу приложения (2026-12-07, docs/АНАЛИЗ_ПРИЛОЖЕНИЯ.md): порядок главной клиента в приложении,
// «Ход сделки» у квартиры, галочка у готовых этапов, контраст мелкого красного и чисел в чипах, цели касания ≥ 44 px, логотип, «Удалить аккаунт».

function pn_d7_fixture(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; unset($_SERVER['HTTP_X_CSRF']);
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    return $id;
}
function pn_d7_contrast(string $a, string $b): float {
    $l = function (string $h): float {
        $c = array_map(fn($i) => hexdec(substr(ltrim($h, '#'), $i, 2)) / 255, [0, 2, 4]);
        $c = array_map(fn($v) => $v <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, $c);
        return .2126 * $c[0] + .7152 * $c[1] + .0722 * $c[2];
    };
    [$x, $y] = [$l($a), $l($b)];
    return (max($x, $y) + .05) / (min($x, $y) + .05);
}

pn_t('главная клиента: со сделкой витрина каталога (приложение) — после менеджера; без сделки и записи — сразу', function () {
    $id = pn_d7_fixture();
    $html = pn_route('GET', '/kabinet/')[2];
    $ap = strpos($html, 'class="ap pa-only"'); $mgr = strpos($html, 'Ваш менеджер');
    pn_ok($ap !== false && $mgr !== false && $ap < $mgr, 'новый клиент: витрина выше карточки менеджера');
    deal_create($id, 'kvartira', '2-комн. квартира', '', 'ул. Шаумяна, 73', null);
    ClientAuth::reset();
    $html = pn_route('GET', '/kabinet/')[2];
    $ap = strpos($html, 'class="ap pa-only"'); $mgr = strpos($html, 'Ваш менеджер'); $deal = strpos($html, 'kb-dhero');
    pn_ok($deal !== false && $mgr !== false && $ap !== false && $deal < $mgr && $mgr < $ap, 'сделка → менеджер → витрина');
    pn_eq(substr_count($html, 'class="ap pa-only"'), 1, 'витрина одна');
});
pn_t('сделка: у квартиры «Ход сделки», у ремонта и дома — «Ход работ»', function () {
    $id = pn_d7_fixture();
    $k = deal_create($id, 'kvartira', 'Квартира', '', '', null);
    $r = deal_create($id, 'remont', 'Ремонт', '', '', null);
    ClientAuth::reset();
    $h = pn_route('GET', "/kabinet/sdelka/$k/")[2];
    pn_ok(str_contains($h, 'Ход сделки') && !str_contains($h, 'Ход работ'), 'квартира');
    ClientAuth::reset();
    $h = pn_route('GET', "/kabinet/sdelka/$r/")[2];
    pn_ok(str_contains($h, 'Ход работ'), 'ремонт');
});
pn_t('профиль: «Удалить аккаунт» — кнопка опасного действия', function () {
    pn_d7_fixture();
    $h = pn_route('GET', '/kabinet/profil/')[2];
    pn_ok(str_contains($h, 'kb-btn-warn" type="button" data-kb-del'), 'класс kb-btn-warn');
});
pn_t('стили приложения: контраст мелкого текста ≥ 4,5, цели касания 44 px, знак без мелкой подписи, галочка у готовых этапов', function () {
    $css = file_get_contents(__DIR__ . '/../public/assets/css/appscreens.css');
    $kb = file_get_contents(__DIR__ . '/../public/assets/css/kabinet.css');
    pn_ok(str_contains($css, '.ap-chips small,.ap-chips a span{font:500 13px/1 Manrope,system-ui,sans-serif;color:#6B675F}'), 'числа в чипах — #6B675F');
    pn_ok(pn_d7_contrast('#6B675F', '#FFFFFF') >= 4.5, 'числа в чипах на белом ≥ 4,5');
    pn_ok(!str_contains($css, 'color:#D83C24'), 'мелкий красный текст в приложении — не #D83C24 (3,9:1 на розовом)');
    foreach (['#FDE7E2', '#FDF2EF', '#F4F2EE', '#FFFFFF'] as $bg) pn_ok(pn_d7_contrast('#B8301A', $bg) >= 4.5, "#B8301A на $bg ≥ 4,5");
    pn_ok(str_contains($kb, '--kb-red-t: #B8301A') && str_contains($kb, '.kb-need small { display: block; color: var(--kb-red-t);')
        && str_contains($kb, '.kb-pays li.is-next em { color: var(--kb-red-t);'), 'кабинет: «Нужно ваше действие» и «ближайший» — тёмный красный');
    foreach (['.ap-sf{width:44px;height:44px;', 'gap:6px;height:44px;padding:0 15px;', '.ap-inv .ap-go{margin:0;height:44px;', '.pn-app .ct-sort select{height:44px;',
              '.pn-app .ct-view button{min-height:44px}', '.pn-app .ct-acts .ib{width:44px;height:44px;', '.pn-app .ct-chk{height:44px;',
              'body.pg-ob .pa-act>*{width:44px;height:44px;', '.ob-tabs button::after{content:\'\';position:absolute;inset:-10px 0}',
              '.ap-sh a::after{', '.ct-sh-reset::after{'] as $need) pn_ok(str_contains($css, $need), "44 px: $need");
    pn_ok(str_contains($css, '.pa-logo span{display:none}'), 'логотип на главной приложения — знак');
    pn_ok(str_contains($css, '.pn-app .kb-hnotes{display:none}'), 'в приложении «Что нового» на главной убрано — есть колокольчик');
    pn_ok((bool) preg_match('~\.kb-tl-done \.kb-tl-dot \{[^}]*data:image/svg\+xml~', $kb), 'готовый этап — галочка');
    pn_ok(str_contains($kb, '.kb-docs a {') && str_contains($kb, 'min-height: 44px; }'), 'документ сделки — строка 44 px');
});
