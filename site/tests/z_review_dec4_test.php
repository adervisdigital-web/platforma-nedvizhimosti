<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
require_once __DIR__ . '/tiles_test.php';   // pn_tt_fixture(), pn_tt_xy()
// Независимая проверка изменений 04.12 (до запуска): находки и их исправления — каждая закрыта тестом.

pn_t('проверка 04.12 №2: застройщик с кавычками в названии не задваивается при загрузке фида (кавычки → апостроф в pn_plain)', function () {
    $db = pn_test_db();
    $db->prepare('insert into developers(name, verified) values (?, 1)')->execute(['ООО "СЗ Тест"']); $id = (int) $db->lastInsertId();
    $c = pn_feed_ctx($db, ['developer_id' => null]);
    pn_eq(pn_feed_developer($db, $c, pn_plain('ООО "СЗ Тест"')), $id, 'тот же проверенный застройщик');
    pn_eq((int) $db->query('select count(*) from developers')->fetchColumn(), 1, 'дубль не создан');
});
pn_t('проверка 04.12 №2: поиск каталога находит ЖК с кавычками и по подсказке главной (там кавычки — апостроф)', function () {
    $apts = [['price' => 5e6, 'area' => 40, 'district' => 'Академический', 'complex' => 'ЖК "Солнечный"', 'address' => 'ул. Новая, 1', 'finish' => 'with',
        'market' => 'new', 'due' => 0, 'rooms' => 1]];
    pn_eq(count(pn_ct_filter($apts, ['q' => "ЖК 'Солнечный'"], [])), 1, 'с апострофом');
    pn_eq(count(pn_ct_filter($apts, ['q' => 'ЖК "Солнечный"'], [])), 1, 'с кавычками');
});
pn_t('проверка 04.12 №3: подробная карта — вся агломерация (Первоуральск, Ревда, Сысерть, Полевской, Арамиль); дальше — до зума 13', function () {
    foreach ([[56.905, 59.943], [56.80, 59.93], [56.50, 60.82], [56.45, 60.19], [56.69, 60.83], [56.838, 60.597]] as [$la, $ln]) {
        [$x, $y] = pn_tt_xy($la, $ln, 15); pn_ok(pn_tile_allowed(15, $x, $y), "z15: $la,$ln");
    }
    [$x, $y] = pn_tt_xy(56.41, 61.92, 15); pn_ok(!pn_tile_allowed(15, $x, $y), 'Каменск-Уральский z15 — нет');
    [$x, $y] = pn_tt_xy(56.41, 61.92, 12); pn_ok(pn_tile_allowed(12, $x, $y), 'Каменск-Уральский z12 — да');
    $root = pn_config()['root'];
    $d = file_get_contents("$root/public/assets/js/data.js");
    pn_ok(str_contains($d, 'mapZoom:') && str_contains($d, '[[' . PN_TILE_CITY[0] . ', ' . PN_TILE_CITY[1] . '], [' . PN_TILE_CITY[2] . ', ' . PN_TILE_CITY[3] . ']]'), 'data.js: те же границы, что app/tiles.php');
    pn_ok(str_contains(file_get_contents("$root/public/assets/js/page.js"), 'PN.mapZoom('), 'страница объекта: зум по месту');
    pn_ok(str_contains(file_get_contents("$root/public/assets/js/catalog.js"), 'PN.mapZoom('), 'каталог: зум по месту');
});
pn_t('проверка 04.12 №1: плитки — общий суточный лимит промахов и предел места на диске; IPv6 считается по /64', function () {
    pn_tt_fixture();
    $GLOBALS['PN_TILE_DAY_CAP'] = 3;
    try {
        $b = pn_tt_xy(56.838, 60.597, 16); $codes = [];
        foreach (['95.1.0.1', '95.1.0.2', '95.1.0.3', '95.1.0.4'] as $i => $ip) { $_SERVER['REMOTE_ADDR'] = $ip; $codes[] = pn_route('GET', '/tiles/16/' . ($b[0] + $i) . '/' . $b[1] . '.png')[0]; }
        pn_eq($codes, [200, 200, 200, 503], 'четвёртый промах за сутки с любого адреса — 503');
        $GLOBALS['PN_NOW'] += 86401;
        pn_eq(pn_route('GET', '/tiles/16/' . ($b[0] + 9) . '/' . $b[1] . '.png')[0], 200, 'через сутки — снова');
    } finally { unset($GLOBALS['PN_TILE_DAY_CAP']); }
    pn_setting_set('tiles_bytes', PN_TILE_MAX_BYTES + 1);
    $b = pn_tt_xy(56.838, 60.597, 15);
    pn_eq(pn_route('GET', "/tiles/15/{$b[0]}/{$b[1]}.png")[0], 503, 'кэш больше предела — новые не качаем');
    pn_setting_set('tiles_bytes', 0);
    pn_eq(pn_tile_ip_key('2a00:1450:4010:c05::71'), pn_tile_ip_key('2a00:1450:4010:c05:ffff::1'), 'IPv6 из одной /64 — один счётчик');
    pn_ok(pn_tile_ip_key('95.1.0.1') !== pn_tile_ip_key('95.1.0.2'), 'IPv4 — по адресу');
    $dir = pn_tiles_dir(); @mkdir("$dir/12/1", 0777, true); file_put_contents("$dir/12/1/1.png", str_repeat('x', 1000));
    pn_tiles_prune(60); pn_ok((int) pn_setting_get('tiles_bytes') >= 1000, 'суточная чистка пересчитывает размер кэша');
});
pn_t('проверка 04.12 №7: учёт промахов и адрес сайта для User-Agent — внутри защиты от «база занята»', function () {
    $src = file_get_contents(pn_config()['root'] . '/app/tiles.php');
    $try = strpos($src, 'try {', strpos($src, 'function pn_tile_route'));
    pn_ok($try !== false && strpos($src, 'pn_tile_ua()', strpos($src, 'function pn_tile_route')) > $try, 'pn_tile_ua() — после try');
    pn_ok(str_contains($src, 'function pn_tile_ua') && str_contains(substr($src, strpos($src, 'function pn_tile_ua'), 300), 'catch'), 'pn_tile_ua: при ошибке базы — запасной адрес');
});
pn_t('проверка 04.12 №4: перебор пароля с многих адресов не запирает менеджера на его чистом адресе', function () {
    pn_auth_fixture(); $keep = $_SERVER['REMOTE_ADDR'] ?? null; $GLOBALS['PN_NOW'] = 7_000_000;
    try {
        for ($i = 0; $i < 60; $i++) { $_SERVER['REMOTE_ADDR'] = '7.8.' . intdiv($i, 4) . '.' . $i; Auth::login('boss', 'перебор'); }
        $_SERVER['REMOTE_ADDR'] = '7.8.0.0';
        pn_eq(Auth::login('boss', 'Верный-пароль-1'), false, 'адрес, с которого уже ошибались, — заперт');
        $_SERVER['REMOTE_ADDR'] = '95.1.1.9';
        pn_eq(Auth::login('boss', 'Верный-пароль-1'), true, 'чистый адрес менеджера — входит');
    } finally { if ($keep === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $keep; unset($GLOBALS['PN_NOW']); }
});
pn_t('проверка 04.12 №5: подсказка «бот добавлен в чат …» — только пока chat_id пуст и с предупреждением проверить', function () {
    pn_test_db();
    pn_setting_set('tg_seen_group', ['id' => '-1009999999999', 'title' => 'Чужой канал', 'at' => 1, 'type' => 'channel', 'post' => true]);
    pn_setting_set('tg_chat_id', '');
    $h = pn_settings_fields()['tg_chat_id']['hint'];
    pn_ok(str_contains($h, '-1009999999999') && str_contains($h, 'проверьте'), 'пусто — подсказка с предупреждением: ' . $h);
    pn_setting_set('tg_chat_id', '-1005550000001');
    pn_ok(!str_contains(pn_settings_fields()['tg_chat_id']['hint'], '-1009999999999'), 'заполнено — чужой chat_id не подсказываем');
});
pn_t('проверка 04.12 №6: программы ипотеки и быстрые вопросы чата — через esc() (главная и страницы сайта)', function () {
    $root = pn_config()['root'];
    pn_ok(str_contains(file_get_contents("$root/src/js/39-ipoteka-polosa-i-sravnenie-programm.js"), '${esc(p.name)}'), 'программы');
    pn_ok(str_contains(file_get_contents("$root/src/js/10-pomoshchnik-24-7-na-makete-otvety-po-got.js"), '${esc(q)}'), 'быстрые вопросы, главная');
    pn_ok(str_contains(file_get_contents("$root/public/assets/js/shell.js"), '${esc(q)}'), 'быстрые вопросы, страницы сайта');
});
pn_t('проверка 04.12: адрес с точкой на конце (ok.test.) не скачиваем — curl не применил бы к нему закреплённый IP', function () {
    $GLOBALS['PN_RESOLVE'] = fn(string $h) => ['93.184.216.34'];
    try { $err = ''; try { pn_fetch_target('http://ok.test./a.jpg'); } catch (Throwable $e) { $err = $e->getMessage(); } pn_ok($err !== '', 'отклонён'); }
    finally { unset($GLOBALS['PN_RESOLVE']); }
});
