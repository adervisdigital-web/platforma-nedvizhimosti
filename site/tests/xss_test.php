<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Аудит 2026-12-04, S1: данные фидов и админки (ЖК, район, адрес, отделка, поля домов) попадали в innerHTML главной без экранирования.
// Защита в три слоя: фид чистится при загрузке, данные для страницы — при выдаче, в JS — esc() в каждом месте вставки.
const PN_XSS = '<img src=x onerror="alert(1)">';
$xss_root = fn() => pn_config()['root'];

pn_t('XSS: pn_plain убирает теги, кавычки и управляющие символы', function () {
    pn_eq(pn_plain('ЖК <b>Сад</b> "Новый"'), "ЖК bСад/b 'Новый'");
    pn_eq(pn_plain("Ленинский\x00\x1F\x7F район"), 'Ленинский район');
    pn_eq(pn_plain("  Академический  "), 'Академический');
    pn_eq(pn_plain(null), null);
    pn_eq(pn_plain('Д\'Арт & Ко'), "Д'Арт & Ко", 'апостроф и & — не опасны в атрибутах в двойных кавычках');
});

pn_t('XSS: квартира для страницы (главная, API items) — без тегов и кавычек', function () {
    $it = pn_item_proto(['id' => 1, 'photos' => ['x" onerror="alert(1)'], 'rooms' => 2, 'area' => 50, 'floor' => 3, 'floors' => 9,
        'complex' => PN_XSS, 'district' => PN_XSS, 'market' => 'new', 'house_status' => PN_XSS, 'finish' => 'with', 'finish_label' => PN_XSS,
        'price' => 5_000_000, 'slug' => 'a"b']);
    foreach (['zk', 'd', 'st', 'fin', 'img', 'slug'] as $k) pn_ok(!preg_match('~[<>"]~', (string) $it[$k]), "поле $k: " . $it[$k]);
    $it2 = pn_item_proto(['photos' => [], 'rooms' => 1, 'area' => 30, 'floor' => 1, 'floors' => 5, 'address' => 'ул. <script>', 'market' => 'secondary',
        'finish' => 'without', 'price' => 3_000_000]);
    pn_eq($it2['zk'], 'ул. script', 'адрес вместо ЖК');
});

pn_t('XSS: дома и индекс всех квартир для страницы — без тегов; цвет линейки — только #RRGGBB', function () {
    $h = pn_houses_public([['id' => 'x', 'line' => PN_XSS, 'n' => 140, 'motto' => PN_XSS, 'c' => 'red;background:url(//evil)', 'fl' => 1, 'rooms' => '3"',
        'feats' => [PN_XSS], 'idea' => PN_XSS, 'text' => [PN_XSS], 'ph' => ['y"z'], 'plans' => [['1 этаж', 'p"1']], 'slug' => 's']]);
    $flat = json_encode($h, JSON_UNESCAPED_UNICODE);
    pn_ok(!preg_match('~[<>]|\\\\"~', $flat), 'нет тегов и кавычек: ' . $flat);
    pn_eq($h[0]['c'], '#9C968C', 'цвет — запасной');
    pn_eq($h[0]['n'], 140, 'числа не трогаем');
    pn_eq(pn_houses_public([['c' => '#6E8A62']])[0]['c'], '#6E8A62');
    $all = pn_main_all([['market' => 'new', 'rooms' => 1, 'price' => 1, 'finish' => 'with', 'district' => PN_XSS, 'complex' => PN_XSS]]);
    pn_ok(!preg_match('~[<>"]~', $all['d'][0] . $all['z'][0]), 'районы и ЖК индекса');
});

pn_t('XSS: главная — встроенные данные без тегов даже при «грязной» базе', function () {
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    pn_db()->prepare('update apartments set address = ?, district = ? where id = (select min(id) from apartments)')->execute([PN_XSS, PN_XSS]);
    pn_db()->prepare('update complexes set name = ? where id = (select min(id) from complexes)')->execute([PN_XSS]);
    $h = pn_route('GET', '/')[2];
    pn_ok(!str_contains($h, '<img src=x') && !str_contains($h, '\u003Cimg src=x'), 'тег из базы не попал на страницу (ни в разметку, ни во встроенные данные)');
    pn_ok(str_contains($h, 'img src=x onerror='), 'данные на месте — только без угловых скобок');
});

pn_t('XSS: фид — ЖК, район, адрес, отделка, застройщик чистятся при загрузке', function () {
    $x = '<offer internal-id="9"><type>продажа</type><category>квартира</category><area><value>50</value></area><price><value>5000000</value></price>'
        . '<rooms>2</rooms><floor>3</floor><floors-total>9</floors-total><renovation>' . htmlspecialchars(PN_XSS) . '</renovation>'
        . '<building-name>' . htmlspecialchars('ЖК ' . PN_XSS) . '</building-name><location><address>' . htmlspecialchars(PN_XSS) . '</address>'
        . '<sub-locality-name>' . htmlspecialchars(PN_XSS) . '</sub-locality-name></location>'
        . '<sales-agent><category>developer</category><organization>' . htmlspecialchars(PN_XSS) . '</organization></sales-agent></offer>';
    $o = pn_feed_map(new SimpleXMLElement($x));
    foreach (['complex', 'district', 'address', 'finish_label', 'developer'] as $k) pn_ok($o[$k] === null || !preg_match('~[<>"]~', $o[$k]), "$k: " . var_export($o[$k], true));
});

pn_t('XSS: в JS-исходниках главной данные вставляются в HTML только через esc()', function () use ($xss_root) {
    $core = file_get_contents($xss_root() . '/src/js/00-core.js');
    pn_ok(str_contains($core, 'const esc = '), 'esc() в 00-core.js');
    $bad = [];
    foreach (glob($xss_root() . '/src/js/*.js') as $f) {
        foreach (explode("\n", file_get_contents($f)) as $n => $line) {
            // не разметка: заголовок окна (openDlg ставит его через textContent), booking() экранирует сам, hName — текст
            if (str_contains($line, 'booking(') || str_contains($line, 'hName =')) continue;
            $line = preg_replace('~openDlg\(`[^`]*`,~u', 'openDlg(T,', $line);
            // поля из базы/фидов как есть: квартиры (zk, d, st, fin), дома (line, motto, idea, rooms), ЖК карточки (z)
            if (preg_match_all('~\$\{\s*(?:it|h|ZKS\[k\])\.(?:zk|d|st|fin|line|motto|idea|rooms|ceil|z)(?:\.\w+\([^()]*\))*\s*\}~u', $line, $m))
                foreach ($m[0] as $x) $bad[] = basename($f) . ':' . ($n + 1) . ' ' . $x;
        }
    }
    $raw = ['07-doma-proekt-rassrochka.js' => ['${f}</li>', '<p>${t}</p>', '--c:${h.c}'], '16-podskazki-rayona-i-zhk.js' => ['<option value="${v}">'],
        '32-poisk-vypadayushchie-podskazki.js' => ['${x[0]}', '${x[1]}'], '23-zapis-na-prosmotr-v-demo-dom.js' => ['">${subj}</p>', ': ${subj}. Менеджер']];
    foreach ($raw as $file => $list) foreach ($list as $r) if (str_contains(file_get_contents($xss_root() . '/src/js/' . $file), $r)) $bad[] = "$file: $r";
    pn_eq($bad, [], 'неэкранированные вставки');
    $cat = file_get_contents($xss_root() . '/public/assets/js/catalog.js');
    pn_ok(!str_contains($cat, '<b>${a.textContent}</b>'), 'catalog.js: подпись метки карты из textContent — через esc()');
});
