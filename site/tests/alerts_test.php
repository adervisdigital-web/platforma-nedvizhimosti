<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12, «что улучшить» №12 (вторая часть): сбои сайта — в технический чат Telegram (Настройки → «Чат для сообщений о сбоях»).
// Раз в 5 минут (notify:run) pn_alerts_run(): новые ошибки сервера (не чаще раза в 30 минут, со счётом), задачи расписания, которые не
// запускались, заявки, не дошедшие до Telegram, сертификат HTTPS, который скоро истечёт. Одно и то же — не чаще раза в 6–24 часа.
// Чат не задан — ничего не шлём. Узнать chat_id: написать боту /chatid (в личке, группе или канале).
const PN_AL_CHAT = '-1001234567890';
function pn_al_setup(bool $chat = true): void {
    pn_test_db(); $GLOBALS['PN_NOW'] = 1_800_000_000;
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001', 'tg_alert_chat' => $chat ? PN_AL_CHAT : ''] as $k => $v) pn_setting_set($k, $v);
    foreach (array_keys(PN_CRON) as $c) pn_setting_set('cron_last_' . $c, 1_800_000_000 + 30 * 86400);   // расписание «живо» весь тест
    $GLOBALS['PN_ERROR_LOG'] = __DIR__ . '/_tmp/alerts_errors.log'; @unlink($GLOBALS['PN_ERROR_LOG']);
    $GLOBALS['PN_CERT_DAYS'] = 80;
    pn_setting_set('rates_date', gmdate('Y-m-d', 1_800_000_000));                    // ставки свежие — не мешают остальным проверкам
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = [basename((string) $url), json_decode((string) $body, true)]; return [200, '{"ok":true,"result":{"message_id":7}}']; };
}
function pn_al_sent(): array {
    $o = array_values(array_map(fn($x) => $x[1]['text'], array_filter($GLOBALS['PN_HTTP_LOG'], fn($x) => $x[0] === 'sendMessage' && ($x[1]['chat_id'] ?? '') === PN_AL_CHAT)));
    $GLOBALS['PN_HTTP_LOG'] = [];
    return $o;
}
function pn_al_err(int $at, string $msg): void { file_put_contents($GLOBALS['PN_ERROR_LOG'], gmdate('Y-m-d H:i:s', $at) . " UTC  GET /kvartiry/  RuntimeException: $msg  @ x.php:1\n", FILE_APPEND); }

pn_t('сбои: чат не задан — ничего не шлём', function () {
    pn_al_setup(false); $t = pn_now();
    pn_al_err($t - 60, 'boom');
    pn_eq(pn_alerts_run($t), 0);
    pn_eq(pn_al_sent(), []);
});
pn_t('сбои: новые ошибки сервера — одно сообщение со счётом и последней; повтор — только по новым и не чаще раза в 30 минут', function () {
    pn_al_setup(); $t = pn_now();
    pn_al_err($t - 120, 'first'); pn_al_err($t - 60, 'database is locked');
    pn_eq(pn_alerts_run($t), 1);
    $m = pn_al_sent();
    pn_ok(count($m) === 1 && str_contains($m[0], 'Ошибки сервера: 2') && str_contains($m[0], 'database is locked'), $m[0] ?? '');
    pn_eq(pn_alerts_run($t + 300), 0, 'новых нет — молчим');
    pn_al_err($t + 400, 'again');
    pn_eq(pn_alerts_run($t + 600), 0, 'через 10 минут — копим');
    pn_eq(pn_alerts_run($t + 1900), 1, 'через 30 минут — накопленное');
    pn_ok(str_contains(pn_al_sent()[0], 'Ошибки сервера: 1'), 'только новые');
});
pn_t('сбои: задача расписания не запускалась — сообщение с названием и что не работает; повтор не чаще раза в 12 часов', function () {
    pn_al_setup(); $t = pn_now();
    pn_setting_set('cron_last_tg:poll', $t - 3 * 3600);
    pn_eq(pn_alerts_run($t), 1);
    $m = pn_al_sent()[0] ?? '';
    pn_ok(str_contains($m, 'tg:poll') && str_contains($m, '3 ч') && str_contains($m, 'Telegram'), $m);
    pn_eq(pn_alerts_run($t + 3600), 0, 'через час — не повторяем');
    pn_eq(pn_alerts_run($t + 13 * 3600), 1, 'через 13 часов — снова');
    pn_setting_set('cron_last_feeds:run', null);
    pn_al_sent(); pn_eq(pn_alerts_run($t + 13 * 3600 + 60), 0, 'задача без отметки (не настроена) — не считаем сбоем');
});
pn_t('сбои: заявка не ушла в Telegram больше 15 минут — сообщение с номером и ответом Telegram', function () {
    pn_al_setup(); $t = pn_now();
    pn_db()->prepare("insert into leads(kind, name, phone, created_at, delivered_tg) values ('callback', 'Тест', '+79001112233', ?, 0)")->execute([gmdate('Y-m-d H:i:s', $t - 1200)]);
    $id = (int) pn_db()->lastInsertId();
    pn_setting_set('tg_last_error', ['at' => $t - 1100, 'code' => 400, 'desc' => 'Bad Request: chat not found']);
    pn_eq(pn_alerts_run($t), 1);
    $m = pn_al_sent()[0] ?? '';
    pn_ok(str_contains($m, "№$id") && str_contains($m, 'chat not found') && str_contains($m, 'админке'), $m);
    pn_eq(pn_alerts_run($t + 600), 0, 'не повторяем каждые 5 минут');
});
pn_t('сбои: сертификат HTTPS истекает меньше чем через 14 дней — сообщение; проверяем раз в сутки', function () {
    pn_al_setup(); $t = pn_now();
    $GLOBALS['PN_CERT_DAYS'] = 5;
    pn_eq(pn_alerts_run($t), 1);
    pn_ok(str_contains(pn_al_sent()[0] ?? '', 'Сертификат HTTPS истекает через 5'), 'текст');
    pn_eq(pn_alerts_run($t + 3600), 0, 'в тот же день — нет');
});
pn_t('сбои: /chatid — бот отвечает номером этого чата (личка, группа, канал); поле в настройках нормализуется', function () {
    pn_al_setup();
    tg_handle_update(['update_id' => 1, 'message' => ['message_id' => 1, 'from' => ['id' => 5], 'chat' => ['id' => 777, 'type' => 'private'], 'text' => '/chatid']], pn_now());
    tg_handle_update(['update_id' => 2, 'message' => ['message_id' => 2, 'from' => ['id' => 5], 'chat' => ['id' => -1009990001112, 'type' => 'supergroup'], 'text' => '/chatid@platforma196_bot']], pn_now());
    tg_handle_update(['update_id' => 3, 'channel_post' => ['message_id' => 3, 'chat' => ['id' => -1008880001112, 'type' => 'channel'], 'text' => '/chatid']], pn_now());
    $r = array_values(array_filter($GLOBALS['PN_HTTP_LOG'], fn($x) => $x[0] === 'sendMessage'));
    pn_eq(array_map(fn($x) => (string) $x[1]['chat_id'], $r), ['777', '-1009990001112', '-1008880001112']);
    pn_ok(str_contains($r[1][1]['text'], '-1009990001112'), $r[1][1]['text']);
    pn_ok(isset(pn_settings_fields()['tg_alert_chat']), 'поле в настройках');
    pn_eq(pn_alert_chat(), PN_AL_CHAT);
    pn_setting_set('tg_alert_chat', '1001234567890');
    pn_eq(pn_alert_chat(), PN_AL_CHAT, 'без минуса — исправляем');
});
pn_t('сбои: ставкам ипотеки больше 30 дней — напоминание в технический чат раз в неделю; свежие — молчим', function () {
    pn_al_setup(); $t = pn_now();
    pn_setting_set('rates_date', gmdate('Y-m-d', $t - 5 * 86400));
    pn_eq(pn_alerts_run($t), 0, 'свежие');
    pn_setting_set('rates_date', gmdate('Y-m-d', $t - 40 * 86400));
    pn_eq(pn_alerts_run($t + 300), 1);
    pn_ok(str_contains(pn_al_sent()[0] ?? '', 'Ставки ипотеки'), 'текст');
    pn_eq(pn_alerts_run($t + 2 * 86400), 0, 'через 2 дня — не повторяем');
    pn_eq(pn_alerts_run($t + 8 * 86400), 1, 'через неделю — снова');
});
