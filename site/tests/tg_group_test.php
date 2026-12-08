<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Группа менеджеров для заявок: бот запоминает группу, куда его добавили (chat_id видно в check:server),
// но заявки туда сам не шлёт — чужой человек мог добавить бота в свою группу; chat_id указывают в настройках.
function pn_tgg_fixture(): void {
    pn_test_db();
    foreach (['tg_token' => 'T', 'tg_bot_name' => 'platforma_bot', 'tg_webhook_secret' => 'S', 'tg_chat_id' => ''] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = [$url, $body]; return [200, '{"ok":true}']; };
}
pn_t('бота добавили в группу: chat_id запомнен, в настройки заявок не попал, в группу ничего не отправлено', function () {
    pn_tgg_fixture();
    $u = ['message' => ['message_id' => 1, 'from' => ['id' => 55], 'chat' => ['id' => -1001234567890, 'type' => 'supergroup', 'title' => 'Менеджеры Платформы'],
        'new_chat_members' => [['id' => 8872028464, 'is_bot' => true]]]];
    pn_eq(tg_webhook($u, 'S', 1_000_000)[0], 200);
    pn_eq(pn_setting_get('tg_seen_group'), ['id' => '-1001234567890', 'title' => 'Менеджеры Платформы', 'at' => 1_000_000]);
    pn_eq((string) pn_setting_get('tg_chat_id'), '', 'заявки сами в группу не идут');
    pn_eq($GLOBALS['PN_HTTP_LOG'], [], 'в группу бот не пишет');
    pn_eq(tg_webhook($u, 'не тот', 1_000_001)[0], 403, 'без секрета — не запоминаем');
    pn_eq(pn_setting_get('tg_seen_group')['at'], 1_000_000);
});
pn_t('check:server: заявок в Telegram нет, но бот уже в группе — подсказка с её chat_id', function () {
    pn_tgg_fixture();
    $row = fn(array $env) => array_values(array_filter(check_server($env), fn($r) => $r['name'] === 'Telegram: заявки менеджерам'))[0];
    $env = check_server_env_stub();
    pn_ok(!str_contains($row($env)['hint'], 'chat_id группы'), 'группы нет — обычная подсказка');
    $env['tg_group'] = ['id' => '-100777', 'title' => 'Менеджеры', 'at' => 1];
    pn_ok(str_contains($row($env)['hint'], '-100777') && str_contains($row($env)['hint'], '«Менеджеры»'), 'подсказка с chat_id и названием');
});
function check_server_env_stub(): array {
    return ['php' => PHP_VERSION, 'sqlite' => '3.45.0', 'sqlite3_ext' => true, 'ext' => ['pdo_sqlite' => true, 'openssl' => true, 'curl' => true, 'gd' => true, 'mbstring' => true, 'fileinfo' => true], 'webp' => true, 'http2' => true, 'https_out' => true, 'https_site' => true,
        'writable' => ['data' => true, 'uploads' => true, 'private' => true], 'domain' => '', 'host' => null, 'tg' => false, 'tg_bot' => false, 'tg_hook' => null,
        'vapid' => true, 'now' => 1_000_000, 'cron' => [], 'php_bin' => 'php'];
}

// Канал для заявок (04.12): бота назначают администратором канала — Telegram присылает my_chat_member (не message).
// Бот запоминает канал так же, как группу, и подсказывает chat_id в настройках; заявки туда — только после того, как его вставят.
pn_t('бота сделали администратором канала: chat_id запомнен (тип — канал, может ли писать), в канал ничего не отправлено', function () {
    pn_tgg_fixture();
    $u = ['update_id' => 7, 'my_chat_member' => ['chat' => ['id' => -1002233445566, 'type' => 'channel', 'title' => 'Заявки Платформы'], 'from' => ['id' => 55],
        'date' => 1_000_000, 'old_chat_member' => ['user' => ['id' => 8872028464, 'is_bot' => true], 'status' => 'left'],
        'new_chat_member' => ['user' => ['id' => 8872028464, 'is_bot' => true], 'status' => 'administrator', 'can_post_messages' => true]]];
    tg_handle_update($u, 1_000_000);
    pn_eq(pn_setting_get('tg_seen_group'), ['id' => '-1002233445566', 'title' => 'Заявки Платформы', 'at' => 1_000_000, 'type' => 'channel', 'post' => true]);
    pn_eq((string) pn_setting_get('tg_chat_id'), '', 'заявки сами в канал не идут');
    pn_eq($GLOBALS['PN_HTTP_LOG'], [], 'в канал бот не пишет');
    $u['my_chat_member']['new_chat_member'] = ['user' => ['id' => 8872028464, 'is_bot' => true], 'status' => 'administrator', 'can_post_messages' => false];
    tg_handle_update($u, 1_000_100);
    pn_eq(pn_setting_get('tg_seen_group')['post'], false, 'администратор без права публикации');
    $u['my_chat_member']['new_chat_member']['status'] = 'left';
    tg_handle_update($u, 1_000_200);
    pn_eq(pn_setting_get('tg_seen_group')['at'], 1_000_100, 'бота убрали — запись не меняется');
});
pn_t('канал: подсказка у поля chat_id в настройках и в check:server; опрос просит у Telegram my_chat_member', function () {
    pn_tgg_fixture();
    pn_setting_set('tg_seen_group', ['id' => '-1002233445566', 'title' => 'Заявки Платформы', 'at' => 1, 'type' => 'channel', 'post' => false]);
    $hint = pn_settings_fields()['tg_chat_id']['hint'];
    pn_ok(str_contains($hint, '-1002233445566') && str_contains($hint, 'канал') && str_contains($hint, 'Публикация сообщений'), $hint);
    $env = check_server_env_stub(); $env['tg_group'] = pn_setting_get('tg_seen_group');
    $row = array_values(array_filter(check_server($env), fn($r) => $r['name'] === 'Telegram: заявки менеджерам'))[0];
    pn_ok(str_contains($row['hint'], 'канал') && str_contains($row['hint'], '-1002233445566') && str_contains($row['hint'], 'Админка → Настройки'), $row['hint']);
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = [$url, $body]; return [200, '{"ok":true,"result":[]}']; };
    tg_poll(time() + 10, 1);
    $req = implode(' ', array_map(fn($x) => is_string($x[1]) ? $x[1] : json_encode($x[1]), $GLOBALS['PN_HTTP_LOG']));
    pn_ok(str_contains($req, 'my_chat_member'), 'allowed_updates: ' . $req);
});
