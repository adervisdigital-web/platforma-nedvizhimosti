<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12, к запуску (152-ФЗ): плитки карты OpenStreetMap — через наш сервер (/tiles/z/x/y.png, кэш на диске), чтобы браузер посетителя
// не обращался к зарубежному серверу (его IP туда не уходил). Только район Екатеринбурга (иначе через нас можно выкачивать карту мира),
// лимит промахов кэша с одного IP, проверка, что пришла картинка PNG. В витрине (без PHP) — по-прежнему напрямую.
const PN_TT_PNG = "\x89PNG\r\n\x1a\n" . 'fake-tile-body';
function pn_tt_fixture(): string {
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; $GLOBALS['PN_NOW'] = 1_000_000;
    $dir = __DIR__ . '/_tmp/tiles'; if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
    $GLOBALS['PN_TILES_DIR'] = $dir; $GLOBALS['PN_FETCH_LOG'] = [];
    $GLOBALS['PN_FETCH'] = function ($url, $dest) { $GLOBALS['PN_FETCH_LOG'][] = $url; file_put_contents($dest, PN_TT_PNG); };
    $_SERVER['REMOTE_ADDR'] = '95.10.10.10';
    return $dir;
}
// плитка, в которую попадает точка (широта, долгота) на зуме z
function pn_tt_xy(float $lat, float $lng, int $z): array {
    $n = 2 ** $z; $r = deg2rad($lat);
    return [(int) floor(($lng + 180) / 360 * $n), (int) floor((1 - log(tan($r) + 1 / cos($r)) / M_PI) / 2 * $n)];
}

pn_t('плитки: разрешены только район Екатеринбурга и зумы 9–18; в городе — до 18, вокруг — до 13', function () {
    [$x, $y] = pn_tt_xy(56.838, 60.597, 11); pn_ok(pn_tile_allowed(11, $x, $y), 'центр Екб, z11');
    [$x, $y] = pn_tt_xy(56.838, 60.597, 18); pn_ok(pn_tile_allowed(18, $x, $y), 'центр Екб, z18');
    [$x, $y] = pn_tt_xy(56.838, 60.597, 8); pn_ok(!pn_tile_allowed(8, $x, $y), 'z8 — нет');
    [$x, $y] = pn_tt_xy(56.838, 60.597, 19); pn_ok(!pn_tile_allowed(19, $x, $y), 'z19 — нет');
    [$x, $y] = pn_tt_xy(55.755, 37.617, 11); pn_ok(!pn_tile_allowed(11, $x, $y), 'Москва — нет');
    [$x, $y] = pn_tt_xy(56.81, 59.93, 12); pn_ok(pn_tile_allowed(12, $x, $y), 'Ревда, z12 — да (окрестности)');
    [$x, $y] = pn_tt_xy(56.41, 61.92, 15); pn_ok(!pn_tile_allowed(15, $x, $y), 'Каменск-Уральский, z15 — нет (подробно — только агломерация)');
    pn_ok(!pn_tile_allowed(11, -1, 5) && !pn_tile_allowed(11, 99999, 5), 'вне сетки');
});

pn_t('плитки: промах — скачали у OSM (свой User-Agent), сохранили, отдали PNG; второй раз — из кэша, без запроса', function () {
    $dir = pn_tt_fixture();
    [$x, $y] = pn_tt_xy(56.838, 60.597, 12);
    [$code, $h, $body] = pn_route('GET', "/tiles/12/$x/$y.png");
    pn_eq([$code, $h['Content-Type'] ?? ''], [200, 'image/png']);
    pn_eq($body, PN_TT_PNG); pn_ok(str_contains($h['Cache-Control'] ?? '', 'max-age=604800'), 'кэш в браузере неделю');
    pn_eq($GLOBALS['PN_FETCH_LOG'], ["https://tile.openstreetmap.org/12/$x/$y.png"]);
    pn_ok(is_file("$dir/12/$x/$y.png"), 'сохранено (дальше отдаёт Apache)');
    pn_route('GET', "/tiles/12/$x/$y.png");
    pn_eq(count($GLOBALS['PN_FETCH_LOG']), 1, 'второй раз — из кэша');
    pn_ok(str_contains(pn_tile_ua(), 'Platforma') && str_contains(pn_tile_ua(), '+https://'), 'User-Agent по правилам OSM: кто и откуда');
});

pn_t('плитки: чужой район, плохой адрес, не PNG, сбой загрузки — без записи в кэш', function () {
    $dir = pn_tt_fixture();
    [$x, $y] = pn_tt_xy(55.755, 37.617, 12);
    pn_eq(pn_route('GET', "/tiles/12/$x/$y.png")[0], 404, 'Москва');
    pn_eq(pn_route('GET', '/tiles/12/abc/1.png')[0], 404, 'не числа');
    pn_eq($GLOBALS['PN_FETCH_LOG'], [], 'к OSM не ходили');
    [$x, $y] = pn_tt_xy(56.838, 60.597, 12);
    $GLOBALS['PN_FETCH'] = fn($url, $dest) => file_put_contents($dest, '<html>blocked</html>');
    pn_eq(pn_route('GET', "/tiles/12/$x/$y.png")[0], 502, 'пришла не картинка');
    $GLOBALS['PN_FETCH'] = function ($url, $dest) { throw new RuntimeException('timeout'); };
    pn_eq(pn_route('GET', "/tiles/12/$x/$y.png")[0], 502, 'OSM недоступен');
    pn_ok(!is_file("$dir/12/$x/$y.png"), 'в кэш ничего не попало');
});

pn_t('плитки: лимит промахов с одного IP (защита OSM от перебора через нас), другой IP — можно', function () {
    pn_tt_fixture();
    $base = pn_tt_xy(56.838, 60.597, 16); $codes = [];
    for ($i = 0; $i <= PN_TILE_MISS_PER_IP; $i++) $codes[] = pn_route('GET', '/tiles/16/' . ($base[0] + $i % 40) . '/' . ($base[1] + intdiv($i, 40)) . '.png')[0];
    pn_eq(array_count_values($codes), [200 => PN_TILE_MISS_PER_IP, 429 => 1]);
    $_SERVER['REMOTE_ADDR'] = '95.20.20.20';
    pn_eq(pn_route('GET', '/tiles/16/' . $base[0] . '/' . ($base[1] + 30) . '.png')[0], 200, 'другой посетитель');
    $GLOBALS['PN_NOW'] += 601;
    $_SERVER['REMOTE_ADDR'] = '95.10.10.10';
    pn_eq(pn_route('GET', '/tiles/16/' . $base[0] . '/' . ($base[1] + 31) . '.png')[0], 200, 'через 10 минут — снова');
});

pn_t('плитки: в скриптах карты — наш адрес (в витрине — OSM напрямую), границы карты — район Екатеринбурга', function () {
    $root = pn_config()['root'];
    foreach (['src/js/02-karta-ekaterinburga.js', 'public/assets/js/catalog.js', 'public/assets/js/page.js'] as $f) {
        $s = file_get_contents("$root/$f");
        pn_ok(!str_contains($s, 'tile.openstreetmap.org') && str_contains($s, 'PN.tiles('), "$f: плитки через PN.tiles()");
    }
    $d = file_get_contents("$root/public/assets/js/data.js");
    pn_ok(str_contains($d, 'tiles: map =>') && str_contains($d, 'tile.openstreetmap.org') && str_contains($d, 'maxBounds'), 'data.js: адрес и границы; запасной — OSM (витрина)');
    pn_tt_fixture();
    pn_ok(str_contains(pn_route('GET', '/')[2], '"tiles":"tiles/{z}/{x}/{y}.png"'), 'главная: адрес плиток в данных');
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], '"tiles":"tiles/{z}/{x}/{y}.png"'), 'каталог: тоже');
    $GLOBALS['PN_DEMO'] = true; $GLOBALS['PN_CONFIG_RESET'] = true;
    pn_ok(!str_contains(pn_route('GET', '/')[2], '"tiles":"tiles/'), 'витрина — без нашего адреса');
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
});

pn_t('плитки: старше 60 дней удаляются (раз в сутки, вместе с копией базы) — и обновятся, и место не растёт', function () {
    $dir = pn_tt_fixture();
    @mkdir("$dir/12/1", 0777, true); file_put_contents("$dir/12/1/1.png", 'old'); file_put_contents("$dir/12/1/2.png", 'new');
    touch("$dir/12/1/1.png", time() - 61 * 86400);
    pn_eq(pn_tiles_prune(60), 1);
    pn_ok(!is_file("$dir/12/1/1.png") && is_file("$dir/12/1/2.png"), 'старая удалена, свежая на месте');
});

// 04.12, рабочий сайт: при всплеске запросов плиток одна из 30 получила 500 (PHP упал внутри маршрута через 0,47 с).
pn_t('база: ожидание блокировки включается первой командой (иначе PRAGMA journal_mode при занятой базе падает сразу)', function () {
    $src = file_get_contents(pn_config()['root'] . '/app/db.php');
    pn_ok(strpos($src, 'busy_timeout') < strpos($src, 'journal_mode'), 'busy_timeout раньше journal_mode');
});
pn_t('плитки: база недоступна для учёта промахов — плитку всё равно отдаём (не 500)', function () {
    pn_tt_fixture();
    pn_db()->exec('drop table tile_misses');
    [$x, $y] = pn_tt_xy(56.838, 60.597, 13);
    pn_eq(pn_route('GET', "/tiles/13/$x/$y.png")[0], 200);
});
pn_t('ошибки сервера пишутся в data/errors.log: время, адрес без параметров, класс, текст, файл:строка; журнал не растёт бесконечно', function () {
    $f = __DIR__ . '/_tmp/errors.log'; @unlink($f); @unlink("$f.1"); $GLOBALS['PN_ERROR_LOG'] = $f;
    try {
        pn_log_error(new RuntimeException('database is locked'), 'GET', '/tiles/16/1/2.png?phone=79001234567');
        $s = file_get_contents($f);
        pn_ok(str_contains($s, 'RuntimeException') && str_contains($s, 'database is locked') && str_contains($s, 'GET /tiles/16/1/2.png') && str_contains($s, 'tiles_test.php:'), $s);
        pn_ok(!str_contains($s, '79001234567'), 'параметры адреса не пишем (там могут быть данные посетителя)');
        file_put_contents($f, str_repeat('x', 2 * 1024 * 1024 + 1));
        pn_log_error(new RuntimeException('next'), 'GET', '/');
        pn_ok(is_file("$f.1") && filesize($f) < 1000, 'больше 2 МБ — старый журнал в .1, новый с начала');
    } finally { unset($GLOBALS['PN_ERROR_LOG']); }
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/index.php'), 'pn_log_error('), 'index.php ловит необработанные ошибки');
});
pn_t('карта: неудавшаяся плитка один раз запрашивается снова (всплеск на холодном кэше)', function () {
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/data.js'), "'tileerror'"), 'data.js: повтор');
});

// «Что улучшить» №12: ошибки сервера за сутки — пункт «Обзора» админки (журнал data/errors.log раньше никто не видел).
pn_t('«Обзор»: ошибки сервера за сутки — число и последняя; старые не считаются', function () {
    $f = __DIR__ . '/_tmp/errors_ov.log'; @unlink($f); $GLOBALS['PN_ERROR_LOG'] = $f;
    try {
        pn_eq(pn_errors_recent(time()), ['n' => 0, 'last' => ''], 'журнала нет');
        file_put_contents($f, gmdate('Y-m-d H:i:s', time() - 3 * 86400) . " UTC  GET /old  RuntimeException: старая  @ x.php:1\n"
            . gmdate('Y-m-d H:i:s', time() - 3600) . " UTC  GET /tiles/1/2/3.png  PDOException: database is locked  @ tiles.php:40\n");
        $r = pn_errors_recent(time());
        pn_eq($r['n'], 1); pn_ok(str_contains($r['last'], 'database is locked'), $r['last']);
        [$row] = pn_admin_errors_check(time());
        pn_ok(!$row[1] && str_contains($row[2], 'database is locked') && str_contains($row[0], 'Ошибок сервера'), json_encode($row, JSON_UNESCAPED_UNICODE));
    } finally { unset($GLOBALS['PN_ERROR_LOG']); @unlink($f); }
});
