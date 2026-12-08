<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';              // pn_deal_fixture(), pn_as_manager()
// Проверка 06.12: «одна строка → notify()» — запрос оставался открытым, пока notify() ходил в Telegram; соседний процесс (опрос бота раз
// в минуту, другой посетитель) записал — и отметка «доставлено» падала с «database is locked». Клиенту то же сообщение приходило второй раз
// (повтор notify:run), менеджер на ответе в чате админки видел ошибку, хотя ответ уже ушёл.
function pn_lk_tg(): void {
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) {   // пока «Telegram» отвечает, соседний процесс пишет в базу
        $GLOBALS['PN_HTTP_LOG'][] = basename((string) $url);
        $o = new PDO($GLOBALS['PN_DSN']); $o->exec('PRAGMA busy_timeout = 2000'); $o->exec("insert into login_attempts(key, at) values ('lk', 1)"); $o = null;
        return [200, '{"ok":true,"result":{"message_id":' . (700 + count($GLOBALS['PN_HTTP_LOG'])) . '}}'];
    };
}
function pn_lk_client(int $cid): void { pn_db()->prepare('update clients set tg_chat_id = 4242, notify_tg = 1 where id = ?')->execute([$cid]); }
function pn_lk_sent(string $kind): array { return array_map('intval', pn_db()->query("select sent_tg from notifications where kind = '$kind'")->fetchAll(PDO::FETCH_COLUMN)); }

pn_t('ответ менеджера в чате админки при записи соседнего процесса — без ошибки, уведомление отмечено доставленным', function () {
    [$a] = pn_deal_fixture(); pn_lk_client($a); pn_as_manager(); pn_lk_tg();
    [$c] = pn_route('POST', "/admin/chat/$a", ['do' => 'reply', 'text' => 'Добрый день! Квартира свободна.', '_csrf' => csrf_token()]);
    pn_eq($c, 302, 'не 500');
    pn_eq(pn_lk_sent('chat'), [1], 'sent_tg');
    notify_pending(pn_now() + 600);
    pn_eq(count(array_filter($GLOBALS['PN_HTTP_LOG'], fn($m) => $m === 'sendMessage')), 1, 'клиенту — одно сообщение');
});
pn_t('ответ менеджера из Telegram при записи соседнего процесса — уведомление клиенту отмечено доставленным', function () {
    [$a] = pn_deal_fixture(); pn_lk_client($a); pn_lk_tg();
    pn_db()->prepare("insert into chat_messages(client_id, author, text, created_at, tg_chat, tg_msg_id) values (?, 'client', 'Вопрос', '2026-12-06 10:00:00', '-1005550000001', 900)")->execute([$a]);
    pn_ok(chat_tg_reply(['chat' => ['id' => -1005550000001, 'type' => 'supergroup'], 'from' => ['first_name' => 'Артём'], 'text' => 'Свободна', 'reply_to_message' => ['message_id' => 900]], pn_now()), 'дошло');
    pn_eq(pn_lk_sent('chat'), [1]);
});
pn_t('«Как всё прошло?» после сделки и «Просмотр подтверждён» при записи соседнего процесса — отмечены доставленными', function () {
    [$a] = pn_deal_fixture(); pn_lk_client($a); pn_as_manager();
    $d = deal_create($a, 'remont', 'Ремонт', '', '', null);
    pn_lk_tg(); deal_on_done($d);
    pn_eq(pn_lk_sent('review_ask'), [1], 'отзыв');
    pn_db()->prepare("insert into leads(kind, name, phone, client_id) values ('viewing', 'Анна', '+79123456789', ?)")->execute([$a]);
    $lid = (int) pn_db()->lastInsertId();
    pn_ok(viewing_confirm($lid, '2026-12-08 12:00', 1), 'подтвердили');
    $kinds = pn_db()->query("select kind, sent_tg from notifications where kind like 'viewing%'")->fetchAll();
    pn_ok($kinds && !array_filter($kinds, fn($r) => (int) $r['sent_tg'] !== 1), json_encode($kinds));
});
pn_t('документ к сделке без этапа при записи соседнего процесса — уведомление отмечено доставленным', function () {
    [$a] = pn_deal_fixture(); pn_lk_client($a);
    $d = deal_create($a, 'remont', 'Ремонт', '', '', null);
    pn_lk_tg();
    $r = deal_file_add($d, pn_upload('Договор.pdf', PN_PDF), 'contract', 'Договор', null, false, 1);
    pn_ok(empty($r['error']), json_encode($r, JSON_UNESCAPED_UNICODE));
    pn_eq(pn_lk_sent('doc'), [1]);
});
