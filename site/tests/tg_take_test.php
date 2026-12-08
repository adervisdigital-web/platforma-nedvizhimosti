<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12, «что улучшить» №4: под заявкой в канале менеджеров — кнопка «Взять в работу» (статус «в работе» и кто взял — сразу в админке);
// заявку 15 минут никто не взял в рабочее время — бот напоминает в канале ответом на неё (cron leads:retry, раз в 5 минут).
function pn_tk_fixture(): void {
    pn_test_db(); $GLOBALS['PN_NOW'] = 1_800_000_000;   // 2027-01-15 08:00 UTC = 13:00 Екб — рабочее время
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001', 'mail_to' => '', 'hours_from' => '9:00', 'hours_to' => '21:00'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) {
        $GLOBALS['PN_HTTP_LOG'][] = [basename($url), json_decode((string) $body, true)];
        return [200, str_ends_with($url, '/sendMessage') ? '{"ok":true,"result":{"message_id":555}}' : '{"ok":true,"result":true}'];
    };
}
function pn_tk_lead(): int {
    $r = lead_accept(['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 912 000-00-07', 'consent' => '1', 'hp' => '', 't0' => pn_now() - 30], '9.9.9.9', pn_now());
    return (int) $r['id'];
}
function pn_tk_calls(string $method): array { return array_values(array_filter($GLOBALS['PN_HTTP_LOG'], fn($c) => $c[0] === $method)); }
function pn_tk_click(int $leadId, string $data, array $chat = ['id' => -1005550000001], array $from = ['id' => 77, 'first_name' => 'Артём']): void {
    tg_handle_update(['update_id' => 9, 'callback_query' => ['id' => 'cb1', 'from' => $from, 'data' => $data,
        'message' => ['message_id' => 555, 'chat' => $chat + ['type' => 'channel']]]], pn_now());
}

pn_t('заявка в канале — с кнопкой «Взять в работу»; номер сообщения сохранён', function () {
    pn_tk_fixture(); $id = pn_tk_lead();
    $send = pn_tk_calls('sendMessage')[0][1];
    pn_eq($send['reply_markup']['inline_keyboard'][0][0], ['text' => 'Взять в работу', 'callback_data' => "take:$id"]);
    pn_eq((int) pn_db()->query("select tg_msg_id from leads where id = $id")->fetchColumn(), 555);
    pn_ok(in_array('callback_query', PN_TG_UPDATES, true), 'бот получает нажатия кнопок');
});
pn_t('«Взять в работу»: статус «в работе», в заметке — кто и когда; кнопка меняется на «✅ В работе — Артём»; второе нажатие — «уже взяли»', function () {
    pn_tk_fixture(); $id = pn_tk_lead(); $GLOBALS['PN_HTTP_LOG'] = [];
    pn_tk_click($id, "take:$id");
    $l = pn_db()->query("select status, note from leads where id = $id")->fetch();
    pn_eq($l['status'], 'work'); pn_ok(str_contains((string) $l['note'], 'Взял в Telegram: Артём'), (string) $l['note']);
    $ed = pn_tk_calls('editMessageReplyMarkup')[0][1];
    pn_eq([$ed['message_id'], $ed['reply_markup']['inline_keyboard'][0][0]['text']], [555, '✅ В работе — Артём']);
    pn_ok(str_contains(pn_tk_calls('answerCallbackQuery')[0][1]['text'], '№' . $id), 'ответ нажавшему');
    $GLOBALS['PN_HTTP_LOG'] = [];
    pn_tk_click($id, "take:$id", ['id' => -1005550000001], ['id' => 78, 'first_name' => 'Саша']);
    pn_ok(str_contains(pn_tk_calls('answerCallbackQuery')[0][1]['text'], 'уже'), 'второму — «уже взяли»');
    pn_ok(!str_contains((string) pn_db()->query("select note from leads where id = $id")->fetchColumn(), 'Саша'), 'заметка не перезаписана');
});
pn_t('кнопка из чужого чата или с чужими данными — ничего не меняет', function () {
    pn_tk_fixture(); $id = pn_tk_lead(); $GLOBALS['PN_HTTP_LOG'] = [];
    pn_tk_click($id, "take:$id", ['id' => -100111]);
    pn_eq((string) pn_db()->query("select status from leads where id = $id")->fetchColumn(), 'new', 'чужой чат');
    pn_tk_click($id, 'take:abc'); pn_tk_click($id, 'drop table');
    pn_eq((string) pn_db()->query("select status from leads where id = $id")->fetchColumn(), 'new', 'мусор');
});
pn_t('15 минут без ответа в рабочее время — напоминание ответом на заявку, один раз; взятую и ночную — не напоминаем до утра', function () {
    pn_tk_fixture(); $id = pn_tk_lead(); $GLOBALS['PN_HTTP_LOG'] = [];
    pn_eq(lead_sla_run(pn_now() + 14 * 60), 0, 'через 14 минут — рано');
    pn_eq(lead_sla_run(pn_now() + 16 * 60), 1, 'через 16 минут — напомнили');
    $r = pn_tk_calls('sendMessage')[0][1];
    pn_ok(str_contains($r['text'], "№$id") && str_contains($r['text'], '15 минут') && ($r['reply_parameters']['message_id'] ?? null) === 555, $r['text']);
    pn_eq(lead_sla_run(pn_now() + 30 * 60), 0, 'второй раз — нет');
    $id2 = pn_tk_lead(); pn_tk_click($id2, "take:$id2");
    pn_eq(lead_sla_run(pn_now() + 20 * 60), 0, 'взятую — нет');
    $GLOBALS['PN_NOW'] = 1_800_000_000 + 13 * 3600;   // 21:00 UTC = 02:00 Екб — ночь
    $id3 = pn_tk_lead();
    pn_eq(lead_sla_run(pn_now() + 20 * 60), 0, 'ночью — нет');
    pn_eq(lead_sla_run(pn_now() + 7 * 3600 + 5 * 60), 1, 'в 9:05 — напомнили про ночную');
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/app/cli.php'), 'lead_sla_run('), 'cron leads:retry');
});
