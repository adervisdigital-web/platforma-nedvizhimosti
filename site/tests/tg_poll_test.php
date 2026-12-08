<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Опрос Telegram (tg:poll): сервер сам забирает сообщения бота (getUpdates). Нужен, когда Telegram не может достучаться
// до хостинга (на Reg.ru вебхук — «Connection timed out»), а исходящие запросы к Telegram работают.
function pn_tgp_fixture(array $answers): void {
    pn_test_db();
    foreach (['tg_token' => 'T', 'tg_bot_name' => 'platforma_bot', 'tg_webhook_secret' => 'S', 'tg_chat_id' => ''] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_TGP_ANS'] = $answers;
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body, $opts = []) {
        $method = substr((string) strrchr($url, '/'), 1);
        $GLOBALS['PN_HTTP_LOG'][] = [$method, json_decode($body, true), $opts];
        if ($method !== 'getUpdates') return [200, '{"ok":true,"result":true}'];
        return array_shift($GLOBALS['PN_TGP_ANS']) ?? [200, '{"ok":true,"result":[]}'];
    };
}
function pn_tgp_calls(string $method): array { return array_values(array_filter($GLOBALS['PN_HTTP_LOG'], fn($c) => $c[0] === $method)); }

pn_t('опрос: сообщения из getUpdates обрабатываются, offset сдвигается и сохраняется', function () {
    $ups = [['update_id' => 100, 'message' => ['message_id' => 1, 'from' => ['id' => 55], 'chat' => ['id' => -100555, 'type' => 'supergroup', 'title' => 'Менеджеры'],
                'new_chat_members' => [['id' => 1, 'is_bot' => true]]]],
            ['update_id' => 101, 'message' => ['message_id' => 2, 'from' => ['id' => 77], 'chat' => ['id' => 77, 'type' => 'private'], 'text' => '/start']]];
    pn_tgp_fixture([[200, json_encode(['ok' => true, 'result' => $ups])], [200, '{"ok":true,"result":[]}']]);
    $r = tg_poll(time() + 60, 2);
    pn_eq($r['n'], 2); pn_eq($r['error'], '');
    pn_eq(pn_setting_get('tg_seen_group')['id'], '-100555', 'сообщение из группы обработано тем же кодом, что вебхук');
    pn_eq(count(pn_tgp_calls('sendMessage')), 1, 'на /start бот ответил');
    $g = pn_tgp_calls('getUpdates');
    pn_eq(count($g), 2);
    pn_eq($g[0][1]['offset'], 0); pn_eq($g[1][1]['offset'], 102, 'второй запрос — после последнего полученного');
    pn_eq($g[0][1]['allowed_updates'], PN_TG_UPDATES);
    pn_ok($g[0][1]['timeout'] >= 1 && ($g[0][2][CURLOPT_TIMEOUT] ?? 0) > $g[0][1]['timeout'], 'curl ждёт дольше, чем Telegram держит запрос');
    pn_eq((int) pn_setting_get('tg_offset'), 102, 'следующий запуск cron продолжит с того же места');
});
pn_t('опрос: у бота включён вебхук (409) — снимаем его один раз; повторный 409 — выходим, без бесконечного цикла', function () {
    $c409 = [409, '{"ok":false,"error_code":409,"description":"Conflict: can\'t use getUpdates method while webhook is active"}'];
    pn_tgp_fixture([$c409, [200, '{"ok":true,"result":[]}']]);
    $r = tg_poll(time() + 60, 3);
    pn_eq($r['error'], ''); pn_eq(count(pn_tgp_calls('deleteWebhook')), 1, 'вебхук снят');
    pn_eq(count(pn_tgp_calls('getUpdates')), 3, 'после снятия опрос продолжается');
    pn_tgp_fixture([$c409, $c409, $c409, $c409]);
    $r = tg_poll(time() + 60, 10);
    pn_ok($r['error'] !== '', 'вебхук не снялся — ошибка');
    pn_eq(count(pn_tgp_calls('deleteWebhook')), 1); pn_eq(count(pn_tgp_calls('getUpdates')), 2);
    pn_tgp_fixture([$c409]);
    $GLOBALS['PN_HTTP'] = fn($m, $url) => str_ends_with($url, '/deleteWebhook') ? [0, ''] : $c409;
    $r = tg_poll(time() + 60, 10);
    pn_ok(str_contains($r['error'], 'вебхук не снялся'), 'причина видна в cron-errors.log: ' . $r['error']);
});
pn_t('опрос: Telegram недоступен — выходим с ошибкой, offset не трогаем; без токена запросов нет', function () {
    pn_tgp_fixture([[0, '']]);
    pn_setting_set('tg_offset', 500);
    $r = tg_poll(time() + 60, 5);
    pn_ok($r['error'] !== ''); pn_eq(count(pn_tgp_calls('getUpdates')), 1); pn_eq((int) pn_setting_get('tg_offset'), 500);
    pn_tgp_fixture([]); pn_setting_set('tg_token', '');
    $r = tg_poll(time() + 60, 5);
    pn_eq($GLOBALS['PN_HTTP_LOG'], []); pn_eq($r['n'], 0);
});
pn_t('опрос: время вышло — новых запросов нет', function () {
    pn_tgp_fixture([]);
    tg_poll(time() + 2, 5);
    pn_eq(pn_tgp_calls('getUpdates'), [], 'до конца отведённого времени меньше 3 с — не начинаем долгий запрос');
});
pn_t('check:server: бот работает опросом — вебхук не требуется, в cron есть tg:poll каждую минуту', function () {
    pn_tgp_fixture([]);
    $env = pn_tgp_env();
    $env['tg_bot'] = true; $env['domain'] = 'платформа.com'; $env['tg_hook'] = ['url' => '', 'error' => ''];
    $rows = check_server($env);
    $by = []; foreach ($rows as $r) $by[$r['name']] = $r;
    pn_ok(!isset($by['Вебхук Telegram']) || $by['Вебхук Telegram']['ok'], 'вебхука нет — это не ошибка');
    pn_ok(isset($by['cron: tg:poll']) && str_contains($by['cron: tg:poll']['hint'], '* * * * * ') && str_contains($by['cron: tg:poll']['hint'], 'tg:poll'), 'строка cron для опроса');
    $env['tg_bot'] = false;
    $by = []; foreach (check_server($env) as $r) $by[$r['name']] = $r;
    pn_ok(str_contains($by['Telegram: вход в кабинет']['hint'], 'tg:poll'), 'подсказка ведёт к опросу');
    $env['tg_bot'] = true; $env['tg_hook'] = ['url' => 'https://xn--80aa5afjdkos.com/tg/hook/', 'error' => 'Connection timed out'];
    $by = []; foreach (check_server($env) as $r) $by[$r['name']] = $r;
    pn_ok(!$by['Вебхук Telegram']['ok'] && str_contains($by['Вебхук Telegram']['hint'], 'tg:poll'), 'вебхук с ошибкой — совет перейти на опрос');
});
function pn_tgp_env(): array {
    return ['php' => PHP_VERSION, 'sqlite' => '3.45.0', 'sqlite3_ext' => true, 'ext' => ['pdo_sqlite' => true, 'openssl' => true, 'curl' => true, 'gd' => true, 'mbstring' => true, 'fileinfo' => true], 'webp' => true, 'http2' => true, 'https_out' => true, 'https_site' => true,
        'writable' => ['data' => true, 'uploads' => true, 'private' => true], 'domain' => '', 'host' => null, 'tg' => false, 'tg_bot' => false, 'tg_hook' => null, 'tg_group' => null,
        'vapid' => true, 'now' => 1_000_000, 'cron' => [], 'php_bin' => 'php'];
}
