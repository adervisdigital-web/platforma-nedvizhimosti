<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Хостинг: проверка сервера, ежедневная копия базы, вебхук Telegram (задача 9 плана 2026-12-02).
function pn_hs_env(array $over = []): array {
    $now = 1_000_000;
    return array_replace_recursive([
        'php' => '8.3.1', 'sqlite' => '3.45.1',
        'ext' => ['pdo_sqlite' => true, 'openssl' => true, 'curl' => true, 'gd' => true, 'mbstring' => true, 'fileinfo' => true],
        'webp' => true, 'http2' => true, 'https_out' => true, 'https_site' => true,
        'writable' => ['data' => true, 'uploads' => true, 'private' => true],
        'domain' => 'p.example.ru', 'host' => null,
        'tg' => true, 'tg_bot' => true, 'vapid' => true, 'now' => $now,
        'cron' => ['leads:retry' => $now - 60, 'notify:run' => $now - 60, 'reminders:run' => $now - 600, 'feeds:run' => $now - 600, 'backup:run' => $now - 3600, 'tg:poll' => $now - 30],
    ], $over);
}
function pn_hs_names(array $checks, string $level): array {
    return array_values(array_map(fn($c) => $c['name'], array_filter($checks, fn($c) => !$c['ok'] && $c['level'] === $level)));
}
function pn_hs_item(array $checks, string $name): array { return array_values(array_filter($checks, fn($c) => $c['name'] === $name))[0]; }

pn_t('check:server: PHP 8.1, нет pdo_sqlite, нет записи в data → ошибки; всё есть → ok', function () {
    $all = check_server(pn_hs_env());
    pn_eq(array_merge(pn_hs_names($all, 'error'), pn_hs_names($all, 'warn')), [], 'всё есть — всё ok');
    foreach ($all as $c) pn_ok(array_key_exists('name', $c) && array_key_exists('ok', $c) && array_key_exists('hint', $c), 'у пункта name, ok, hint');
    $bad = check_server(pn_hs_env(['php' => '8.1.27', 'ext' => ['pdo_sqlite' => false], 'writable' => ['data' => false]]));
    pn_eq(pn_hs_names($bad, 'error'), ['PHP 8.2 или новее', 'Расширение pdo_sqlite', 'Запись в site/data']);
    pn_ok(str_contains(pn_hs_item($bad, 'PHP 8.2 или новее')['hint'], '8.1.27'), 'подсказка называет текущую версию');
    // без HTTP/2 (push на iPhone) и без cron — предупреждения, не ошибки
    $w = check_server(pn_hs_env(['http2' => false, 'cron' => ['notify:run' => null, 'backup:run' => 1_000_000 - 3 * 86400]]));
    pn_eq(pn_hs_names($w, 'error'), []);
    pn_eq(pn_hs_names($w, 'warn'), ['curl с HTTP/2', 'cron: notify:run', 'cron: backup:run']);
    pn_ok(str_contains(pn_hs_item($w, 'cron: notify:run')['hint'], '*/5 * * * *'), 'подсказка — строка для cron');
    // исходящий HTTPS не работает (нет корневых сертификатов) — ошибка: без него не уходят ни заявки в Telegram, ни push
    pn_eq(pn_hs_names(check_server(pn_hs_env(['https_out' => false])), 'error'), ['Исходящие HTTPS-запросы']);
});
pn_t('check:server: домен в настройке ≠ HTTP_HOST → предупреждение', function () {
    $m = pn_hs_item(check_server(pn_hs_env(['host' => 'u1234567.isp.regruhosting.ru'])), 'Домен в настройках');
    pn_eq([$m['ok'], $m['level']], [false, 'warn']);
    pn_ok(str_contains($m['hint'], 'u1234567.isp.regruhosting.ru') && str_contains($m['hint'], 'p.example.ru'), 'в подсказке оба адреса');
    foreach (['P.Example.RU', 'p.example.ru:443', 'www.p.example.ru'] as $same)
        pn_ok(pn_hs_item(check_server(pn_hs_env(['host' => $same])), 'Домен в настройках')['ok'], "тот же сайт: $same");
    pn_eq(pn_hs_item(check_server(pn_hs_env(['domain' => ''])), 'Домен в настройках')['level'], 'warn', 'домен не указан');
    // окружение собирается из настоящего сервера; сетевые пробы — через pn_http (в тестах подменён)
    pn_test_db(); pn_setting_set('domain', 'p.example.ru');
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = $u; return [200, '']; };
    $env = check_server_env();
    foreach (['php', 'sqlite', 'ext', 'webp', 'http2', 'https_out', 'https_site', 'writable', 'domain', 'host', 'tg', 'tg_bot', 'vapid', 'now', 'cron'] as $k)
        pn_ok(array_key_exists($k, $env), "env: $k");
    pn_ok(in_array('https://p.example.ru/robots.txt', $GLOBALS['PN_HTTP_LOG'], true), 'сайт проверяется по адресу из настройки');
    pn_cron_mark('notify:run', 123);
    pn_eq(check_server_env()['cron']['notify:run'], 123, 'cron отмечает запуск');
    // «Обзор» админки: то же без сетевых запросов
    $rows = pn_admin_server_check(['domain' => 'p.example.ru'], 'u1234567.isp.regruhosting.ru', 1_000_000);
    pn_eq([$rows[0][1], $rows[1][1]], [false, false], 'адрес не тот, cron не запускался');
    pn_ok(str_contains($rows[1][2], 'notify:run') && $rows[1][3] === '', 'какие задачи не запускаются; без кнопки');
    $set = ['domain' => 'p.example.ru'];
    foreach (array_keys(PN_CRON) as $cmd) $set['cron_last_' . $cmd] = 1_000_000 - 60;
    $rows = pn_admin_server_check($set, 'www.p.example.ru', 1_000_000);
    pn_eq([$rows[0][1], $rows[1][1]], [true, true]);
});
pn_t('check:server: строки cron и команды — тем PHP, которым запущена проверка (на Reg.ru «php» — 8.2, сайт — 8.4)', function () {
    $c = check_server(pn_hs_env(['php_bin' => '/opt/php/8.4/bin/php', 'cron' => ['notify:run' => null], 'vapid' => false]));
    pn_ok(str_contains(pn_hs_item($c, 'cron: notify:run')['hint'], '*/5 * * * * /opt/php/8.4/bin/php '), pn_hs_item($c, 'cron: notify:run')['hint']);
    pn_ok(str_contains(pn_hs_item($c, 'Ключи push')['hint'], '/opt/php/8.4/bin/php '), 'и в подсказках команд');
    $c = check_server(pn_hs_env(['php_bin' => 'C:/Program Files/php/php.exe', 'cron' => ['notify:run' => null]]));
    pn_ok(str_contains(pn_hs_item($c, 'cron: notify:run')['hint'], "'C:/Program Files/php/php.exe' "), 'путь с пробелом — в кавычках');
    pn_ok(str_contains(pn_hs_item(check_server(pn_hs_env(['cron' => ['notify:run' => null]])), 'cron: notify:run')['hint'], '*/5 * * * * php '), 'без php_bin — просто php');
    pn_ok(($e = check_server_env()['php_bin'] ?? '') !== '' && is_file($e), 'окружение знает путь к PHP');
});
pn_t('backup:run на SQLite старше 3.27 (Reg.ru: 3.26) — через SQLite3::backup; проверка сервера это знает', function () {
    pn_test_db();
    pn_db()->prepare("insert into leads(created_at, kind, name, phone) values (?, 'callback', 'Тест', '+79001112244')")->execute([gmdate('Y-m-d H:i:s')]);
    $dir = __DIR__ . '/_tmp/backups-api';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    foreach (glob("$dir/*") as $f) unlink($f);
    $GLOBALS['PN_SQLITE_VERSION'] = '3.26.0';                                    // как на хостинге: VACUUM INTO там — синтаксическая ошибка
    $f = backup_run($dir, time());
    unset($GLOBALS['PN_SQLITE_VERSION']);
    $b = new PDO('sqlite:' . $f);
    pn_eq((int) $b->query("select count(*) from leads where phone = '+79001112244'")->fetchColumn(), 1, 'копия открывается, заявка на месте');
    pn_eq($b->query('pragma integrity_check')->fetchColumn(), 'ok');
    $b = null; gc_collect_cycles();
    foreach (glob("$dir/*") as $x) @unlink($x);
    $item = fn(array $env) => array_values(array_filter(check_server($env), fn($c) => $c['name'] === 'Ежедневная копия базы'))[0];
    pn_ok($item(pn_hs_env(['sqlite' => '3.26.0', 'sqlite3_ext' => true]))['ok'], '3.26 + расширение sqlite3 — копия делается');
    pn_ok(!$item(pn_hs_env(['sqlite' => '3.26.0', 'sqlite3_ext' => false]))['ok'], 'без расширения — предупреждение');
    pn_ok($item(pn_hs_env(['sqlite' => '3.45.1']))['ok'], 'новый SQLite — VACUUM INTO');
});
pn_t('backup:run: копия открывается и содержит leads; старше 14 дней удаляются', function () {
    pn_test_db();
    pn_db()->prepare("insert into leads(created_at, kind, name, phone) values (?, 'callback', 'Тест', '+79001112233')")->execute([gmdate('Y-m-d H:i:s')]);
    $dir = __DIR__ . '/_tmp/backups';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    foreach (glob("$dir/*") as $f) unlink($f);
    $now = time();
    file_put_contents($old = "$dir/site-20260101-000000.sqlite", 'x'); touch($old, $now - 15 * 86400);
    file_put_contents($keep = "$dir/site-20260102-000000.sqlite", 'x'); touch($keep, $now - 13 * 86400);
    file_put_contents($other = "$dir/notes.txt", 'x'); touch($other, $now - 30 * 86400);
    $f = backup_run($dir, $now);
    pn_ok(is_file($f) && preg_match('~/site-\d{8}-\d{6}\.sqlite$~', str_replace('\\', '/', $f)) === 1, 'файл копии');
    $b = new PDO('sqlite:' . $f);
    pn_eq((int) $b->query("select count(*) from leads where phone = '+79001112233'")->fetchColumn(), 1, 'копия открывается, заявка на месте');
    $b = null;
    pn_ok(!is_file($old), 'старше 14 дней — удалена');
    pn_ok(is_file($keep) && is_file($other), '13 дней и чужие файлы — остаются');
    pn_eq(backup_run($dir, $now), $f, 'повтор в ту же секунду — та же копия, без ошибки');
    foreach (glob("$dir/*") as $x) unlink($x);
});
pn_t('tg:webhook: адрес из настройки domain + tg/hook/, секрет передан', function () {
    pn_test_db();
    pn_setting_set('domain', 'p.example.ru'); pn_setting_set('tg_token', 'T0K');
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_BODY'] = '{"ok":true,"result":true,"description":"Webhook was set"}';
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = [$u, $b]; return [200, $GLOBALS['PN_HTTP_BODY']]; };
    $r = tg_webhook_set();
    pn_eq([$r['ok'], $r['url']], [true, 'https://p.example.ru/tg/hook/']);
    [$u, $b] = $GLOBALS['PN_HTTP_LOG'][0];
    pn_eq($u, 'https://api.telegram.org/botT0K/setWebhook');
    $p = json_decode($b, true);
    pn_eq([$p['url'], $p['allowed_updates']], ['https://p.example.ru/tg/hook/', PN_TG_UPDATES]);
    pn_eq($p['secret_token'], pn_setting_get('tg_webhook_secret'), 'секрет — тот, что проверяет вебхук');
    pn_ok(preg_match('~^[A-Za-z0-9_-]{1,256}$~', $p['secret_token']) === 1, 'секрет из допустимых для Telegram символов');
    $GLOBALS['PN_HTTP_BODY'] = '{"ok":false,"error_code":400,"description":"Bad Request: bad webhook: HTTPS url must be provided for webhook"}';
    $r = tg_webhook_set();
    pn_ok(!$r['ok'] && str_contains($r['error'], 'bad webhook'), 'ошибка Telegram — в ответе');
    pn_setting_set('tg_token', ''); $GLOBALS['PN_HTTP_LOG'] = [];
    $r = tg_webhook_set();
    pn_ok(!$r['ok'] && str_contains($r['error'], 'токен'), 'без токена — понятная ошибка');
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 0, 'и запроса нет');
});
