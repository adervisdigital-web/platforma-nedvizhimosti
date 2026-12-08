<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_manager()
// 05.12, план улучшений №9: ответственный за заявку и повторы. В админке у заявки — «Ответственный» (менеджеры), перевёл в «в работе» без
// ответственного — им становится он сам; фильтр «Мои». «Взять в работу» в Telegram пишет имя взявшего. Тот же телефон за 24 часа —
// «повтор №…» в админке и в сообщении канала, чтобы два менеджера не звонили одному клиенту.
function pn_la_lead(string $phone = '+79001112233', int $now = 0): int {
    $r = lead_accept(['kind' => 'callback', 'name' => 'Анна', 'phone' => $phone, 'consent' => 1, 't0' => ($now ?: pn_now()) - 10], '10.0.0.' . random_int(1, 250), $now ?: pn_now());
    return (int) ($r['id'] ?? 0);
}
function pn_la_tg(): void {
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = json_decode((string) $body, true); return [200, '{"ok":true,"result":{"message_id":5}}']; };
}

pn_t('заявки: ответственный — выбрать в админке; «в работе» без ответственного — им становится сам менеджер; фильтр «Мои»', function () {
    pn_deal_fixture(); $GLOBALS['PN_NOW'] = time();
    $id1 = pn_la_lead('+79001112233'); $id2 = pn_la_lead('+79004445566');
    $u = pn_as_manager();
    [$c, , $h] = pn_route('GET', '/admin/leads');
    pn_ok(str_contains($h, 'name="assigned_to"'), 'поле «Ответственный»');
    pn_route('POST', "/admin/leads/$id1", ['do' => 'status', 'status' => 'work', 'note' => '', 'assigned_to' => '', '_csrf' => csrf_token()]);
    pn_eq((int) pn_db()->query("select assigned_to from leads where id = $id1")->fetchColumn(), (int) $u['id'], 'взял в работу — ответственный он');
    $_GET = ['mine' => '1']; $h = pn_route('GET', '/admin/leads')[2]; $_GET = [];
    pn_ok(str_contains($h, "№$id1") && !str_contains($h, "№$id2"), 'фильтр «Мои»');
    pn_route('POST', "/admin/leads/$id1", ['do' => 'status', 'status' => 'work', 'note' => '', 'assigned_to' => '0', '_csrf' => csrf_token()]);
    pn_eq(pn_db()->query("select assigned_to from leads where id = $id1")->fetchColumn(), null, 'можно снять');
});
pn_t('заявки: «Взять в работу» в Telegram — имя взявшего видно в админке', function () {
    pn_deal_fixture(); $GLOBALS['PN_NOW'] = time(); pn_la_tg();
    $id = pn_la_lead();
    tg_on_callback(['id' => 'q', 'from' => ['id' => 9, 'first_name' => 'Артём'], 'data' => "take:$id", 'message' => ['message_id' => 5, 'chat' => ['id' => '-1005550000001']]], pn_now());
    pn_eq(pn_db()->query("select assigned_name from leads where id = $id")->fetchColumn(), 'Артём');
    pn_as_manager();
    pn_ok(str_contains(pn_route('GET', '/admin/leads')[2], 'Артём (Telegram)'), 'в админке');
});
pn_t('заявки: тот же телефон за 24 часа — «повтор №…» в канале и в админке; через сутки — новая', function () {
    pn_deal_fixture(); pn_la_tg(); $t = time(); $GLOBALS['PN_NOW'] = $t;
    $id1 = pn_la_lead('+79007778899', $t);
    $id2 = pn_la_lead('+79007778899', $t + 3600);
    pn_eq((int) pn_db()->query("select dup_of from leads where id = $id2")->fetchColumn(), $id1);
    $last = end($GLOBALS['PN_HTTP_LOG'])['text'] ?? '';
    pn_ok(str_contains($last, "Повтор: этот номер уже оставлял заявку №$id1"), $last);
    pn_as_manager();
    pn_ok(str_contains(pn_route('GET', '/admin/leads')[2], "повтор №$id1"), 'в админке');
    $id3 = pn_la_lead('+79007778899', $t + 26 * 3600);
    pn_eq(pn_db()->query("select dup_of from leads where id = $id3")->fetchColumn(), null, 'через сутки — не повтор');
});
