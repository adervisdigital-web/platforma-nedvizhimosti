<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12: «database is locked» на сервере. Незакрытый запрос (fetch() одной строки) держит «снимок» базы (WAL); пока ждём Telegram, другой
// процесс (tg:poll раз в минуту, cron) пишет в базу — и наша запись после ответа Telegram падает сразу, без ожидания. Для заявок это
// «доставлена, но не отмечена» → повторная отправка в канал; для уведомлений — дубли клиенту. Проверяем главные пути: чтение → внешний вызов → запись.
function pn_snap_http(): void {   // «Telegram» отвечает, а в это время другой процесс пишет в базу
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) {
        $other = new PDO($GLOBALS['PN_DSN']); $other->exec('PRAGMA busy_timeout = 2000');
        $other->exec("insert into settings(key, value) values ('tg_offset', '" . random_int(1, 1e9) . "') on conflict(key) do update set value = excluded.value");
        $other = null;
        return [200, '{"ok":true,"result":{"message_id":77}}'];
    };
}
function pn_snap_setup(): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_NOW'] = time();
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001'] as $k => $v) pn_setting_set($k, $v);
    pn_snap_http();
}

pn_t('снимок базы: заявка ушла в Telegram, пока другой процесс писал в базу, — отмечена доставленной', function () {
    pn_snap_setup();
    pn_db()->prepare("insert into leads(kind, name, phone) values ('callback', 'Тест', '+79001112233')")->execute();
    $id = (int) pn_db()->lastInsertId();
    deliver_lead($id);
    pn_eq((int) pn_db()->query("select delivered_tg from leads where id = $id")->fetchColumn(), 1);
});
pn_t('снимок базы: уведомление клиенту в Telegram — статус «отправлено» сохраняется', function () {
    pn_snap_setup();
    $c = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    pn_db()->exec("update clients set tg_chat_id = '555', notify_tg = 1 where id = $c");
    $nid = notify($c, 'test', 'Проверка', 'текст', '/kabinet/', pn_now());
    pn_eq((int) pn_db()->query("select sent_tg from notifications where id = $nid")->fetchColumn(), 1);
});
pn_t('снимок базы: сообщение клиента в чат — номер сообщения в Telegram сохраняется (по нему ответ дойдёт до клиента)', function () {
    pn_snap_setup();
    $c = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    chat_client_send($c, 'Добрый день', pn_now());
    pn_eq((int) pn_db()->query('select tg_msg_id from chat_messages')->fetchColumn(), 77);
});
