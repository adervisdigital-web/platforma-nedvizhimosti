<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
require_once __DIR__ . '/hosting_test.php';   // pn_hs_env()
// 04.12: первая заявка на рабочем сайте не ушла в Telegram-канал, а причину нигде не было видно. Теперь: ответ Telegram при сбое
// запоминается (tg_last_error) и виден в «Заявках»; check:server спрашивает у Telegram сам чат (getChat) и права бота (getChatMember).
function pn_tgd_fixture(array $answers): void {
    pn_test_db();
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001', 'mail_to' => ''] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) use ($answers) {
        $GLOBALS['PN_HTTP_LOG'][] = [$url, $body];
        foreach ($answers as $method => $a) if (str_ends_with($url, '/' . $method)) return $a;
        return [200, '{"ok":true,"result":{}}'];
    };
}
pn_t('заявка не ушла в Telegram: ответ Telegram запомнен и показан в «Заявках»', function () {
    pn_tgd_fixture(['sendMessage' => [400, '{"ok":false,"error_code":400,"description":"Bad Request: chat not found"}']]);
    $r = lead_accept(['kind' => 'callback', 'name' => 'Тест', 'phone' => '+7 900 000-00-01', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30], '9.9.9.9', 1_000_000);
    pn_ok($r['ok'], 'заявка сохранена');
    $e = pn_setting_get('tg_last_error');
    pn_ok(is_array($e) && str_contains($e['desc'], 'chat not found') && $e['code'] === 400, 'запомнено: ' . json_encode($e, JSON_UNESCAPED_UNICODE));
    pn_auth_fixture_keep();
    $h = pn_route('GET', '/admin/leads')[2];
    pn_ok(str_contains($h, 'Telegram ответил: Bad Request: chat not found'), 'видно в «Заявках»');
    // доставили — ошибка стирается
    $GLOBALS['PN_HTTP'] = fn($m, $url, $h, $body) => [200, '{"ok":true,"result":{}}'];
    deliver_pending(5);
    pn_eq(pn_setting_get('tg_last_error'), null, 'после успешной отправки — пусто');
});
function pn_auth_fixture_keep(): void {
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['tboss', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
    $_SESSION = []; Auth::login('tboss', 'Верный-пароль-1');
}
pn_t('check:server: чат заявок проверяется у Telegram — нет чата, канал без права публикации, всё в порядке', function () {
    $row = fn(array $env) => array_values(array_filter(check_server($env), fn($r) => $r['name'] === 'Telegram: заявки менеджерам'))[0];
    pn_tgd_fixture(['getChat' => [400, '{"ok":false,"description":"Bad Request: chat not found"}']]);
    $c = tg_lead_chat_check();
    pn_ok(!$c['ok'] && str_contains($c['error'], 'chat not found'), json_encode($c, JSON_UNESCAPED_UNICODE));
    $r = $row(pn_hs_env(['tg_chat' => $c]));
    pn_ok(!$r['ok'] && str_contains($r['hint'], 'chat not found') && str_contains($r['hint'], '-1005550000001'), $r['hint']);
    pn_tgd_fixture(['getChat' => [200, '{"ok":true,"result":{"id":-1005550000001,"type":"channel","title":"ПЛАТФОРМА | ЗАЯВКИ"}}'],
        'getMe' => [200, '{"ok":true,"result":{"id":8872028464,"is_bot":true}}'],
        'getChatMember' => [200, '{"ok":true,"result":{"status":"administrator","can_post_messages":false}}']]);
    $c = tg_lead_chat_check();
    pn_ok(!$c['ok'] && str_contains($c['error'], 'Публикация сообщений'), json_encode($c, JSON_UNESCAPED_UNICODE));
    pn_tgd_fixture(['getChat' => [200, '{"ok":true,"result":{"id":-1005550000001,"type":"channel","title":"ПЛАТФОРМА | ЗАЯВКИ"}}'],
        'getMe' => [200, '{"ok":true,"result":{"id":8872028464,"is_bot":true}}'],
        'getChatMember' => [200, '{"ok":true,"result":{"status":"administrator","can_post_messages":true}}']]);
    $c = tg_lead_chat_check();
    pn_ok($c['ok'], 'канал, бот — админ с публикацией');
    $r = $row(pn_hs_env(['tg_chat' => $c]));
    pn_ok($r['ok'] && str_contains($r['value'], 'ПЛАТФОРМА | ЗАЯВКИ'), json_encode($r, JSON_UNESCAPED_UNICODE));
});

// 04.12: в настройки вставили chat_id канала без минуса («1005550000001») — Telegram: chat not found, заявка не ушла.
// id канала и супергруппы всегда «-100…»; при копировании минус теряется или становится тире. Исправляем при сохранении и при отправке.
pn_t('chat_id без минуса или с тире вместо минуса — исправляется; обычные id не трогаются', function () {
    pn_eq(tg_chat_norm('1005550000001'), '-1005550000001');
    pn_eq(tg_chat_norm(' –1005550000001 '), '-1005550000001', 'тире');
    pn_eq(tg_chat_norm('−1005550000001'), '-1005550000001', 'математический минус');
    pn_eq(tg_chat_norm('-1005550000001'), '-1005550000001');
    pn_eq(tg_chat_norm('-4012345678'), '-4012345678', 'обычная группа');
    pn_eq(tg_chat_norm('123456789'), '123456789', 'личный чат');
    pn_eq(tg_chat_norm('@platforma_leads'), '@platforma_leads', 'публичный канал по имени');
});
pn_t('chat_id без минуса в базе: заявка всё равно уходит на «-100…»; при сохранении настроек минус дописывается', function () {
    pn_tgd_fixture([]);
    pn_setting_set('tg_chat_id', '1005550000001');
    $r = lead_accept(['kind' => 'callback', 'name' => 'Тест', 'phone' => '+7 900 000-00-01', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30], '9.9.9.9', 1_000_000);
    pn_ok($r['ok']);
    $send = array_values(array_filter($GLOBALS['PN_HTTP_LOG'], fn($x) => str_ends_with($x[0], '/sendMessage')));
    pn_ok($send && str_contains($send[0][1], '"chat_id":"-1005550000001"'), 'отправлено на -100…: ' . ($send[0][1] ?? ''));
    pn_auth_fixture_keep();
    pn_route('POST', '/admin/settings', ['do' => 'save', 'phone' => '+7 965 500-29-18', 'renovation_prices' => '20000;45000;80000', 'mortgage_programs' => 'Семейная | 6',
        'tg_chat_id' => '1005550000001', '_csrf' => csrf_token()]);
    pn_eq((string) pn_setting_get('tg_chat_id'), '-1005550000001', 'сохранено с минусом');
});
