<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_manager()
// 05.12, план улучшений №12 и №9: воронка в «Обзоре» админки (7 и 30 дней: заявки → взяли в работу → ответили за 15 минут → записи на просмотр →
// подтверждённые → сделки, источники) и еженедельная сводка в рабочий чат Telegram (понедельник, 9–10 по Екатеринбургу, один раз за неделю).
// «Ответили за 15 минут» — по времени, когда заявку взяли в работу (taken_at: админка или «Взять в работу» в Telegram).
const PN_FN_MON = 1797220800;   // 2026-12-14 (понедельник) 04:00 UTC = 09:00 в Екатеринбурге
function pn_fn_lead(int $at, string $kind = 'callback', ?int $takenAfter = null, string $source = '', ?string $viewing = null): int {
    pn_db()->prepare('insert into leads(created_at, kind, name, phone, status, taken_at, source, viewing_at) values (?,?,?,?,?,?,?,?)')
        ->execute([gmdate('Y-m-d H:i:s', $at), $kind, 'Тест', '+7900' . random_int(1000000, 9999999), $takenAfter === null ? 'new' : 'work',
            $takenAfter === null ? null : gmdate('Y-m-d H:i:s', $at + $takenAfter), $source ?: null, $viewing]);
    return (int) pn_db()->lastInsertId();
}

pn_t('воронка: заявки, взяли, ответили за 15 минут, записи и подтверждённые, сделки, источники — за период', function () {
    [$a] = pn_deal_fixture(); $t = PN_FN_MON - 3 * 86400;
    pn_fn_lead($t, 'callback', 600, 'Реклама: Директ');
    pn_fn_lead($t, 'viewing', 1800, 'Реклама: Директ', '2026-12-12 15:00:00');
    pn_fn_lead($t, 'viewing', null, 'Переход: Яндекс');
    pn_fn_lead($t - 20 * 86400, 'callback', 60);                                   // вне 7 дней
    pn_db()->prepare("insert into deals(client_id, kind, title, created_at) values (?, 'kvartira', 'Сделка', ?)")->execute([$a, gmdate('Y-m-d H:i:s', $t)]);
    $f = pn_funnel(PN_FN_MON - 7 * 86400, PN_FN_MON);
    pn_eq([$f['leads'], $f['taken'], $f['fast'], $f['viewings'], $f['confirmed'], $f['deals']], [3, 2, 1, 2, 1, 1]);
    pn_eq($f['sources'][0], ['name' => 'Реклама: Директ', 'leads' => 2, 'viewings' => 1]);
    pn_eq(pn_funnel(PN_FN_MON - 30 * 86400, PN_FN_MON)['leads'], 4, '30 дней');
});
pn_t('воронка: в «Обзоре» админки — блок за 7 и 30 дней; «в работу» из админки и Telegram пишут время', function () {
    pn_deal_fixture(); $GLOBALS['PN_NOW'] = time();
    $id = pn_fn_lead(time() - 300);
    pn_db()->exec("update leads set status = 'new', taken_at = null where id = $id");
    pn_as_manager();
    pn_route('POST', "/admin/leads/$id", ['do' => 'status', 'status' => 'work', 'note' => '', 'assigned_to' => '', '_csrf' => csrf_token()]);
    pn_ok(pn_db()->query("select taken_at from leads where id = $id")->fetchColumn() !== null, 'время «взяли в работу»');
    $h = pn_route('GET', '/admin/overview')[2];
    pn_ok(str_contains($h, 'Воронка') && str_contains($h, 'Ответили за 15 минут') && str_contains($h, '30 дней'), 'блок');
});
pn_t('сводка: в понедельник утром — одна в рабочий чат с цифрами недели; второй раз за неделю и в другие дни — нет', function () {
    pn_deal_fixture();
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = json_decode((string) $body, true)['text'] ?? ''; return [200, '{"ok":true,"result":{"message_id":1}}']; };
    pn_fn_lead(PN_FN_MON - 2 * 86400, 'viewing', 300, 'Реклама: Директ');
    pn_eq(weekly_digest_run(PN_FN_MON - 86400), 0, 'воскресенье — нет');
    pn_eq(weekly_digest_run(PN_FN_MON), 1);
    $t = $GLOBALS['PN_HTTP_LOG'][0] ?? '';
    pn_ok(str_contains($t, 'Итоги недели') && str_contains($t, 'Заявок: 1') && str_contains($t, 'Записей на просмотр: 1') && str_contains($t, 'Директ'), $t);
    pn_eq(weekly_digest_run(PN_FN_MON + 1800), 0, 'второй раз — нет');
});
