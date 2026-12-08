<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Уведомления: лента, Telegram, повторы по cron, напоминания о просмотрах и платежах, события сделки (задача 6 плана 2026-12-02).
function pn_nt_fixture(bool $tg = true): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-nt';
    pn_setting_set('tg_token', 'T'); pn_setting_set('domain', 'p.example.ru');
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 200;
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = [$u, $b]; return [$GLOBALS['PN_HTTP_CODE'], '{"ok":true}']; };
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    if ($tg) pn_db()->prepare('update clients set tg_user_id = 777, tg_chat_id = 777 where id = ?')->execute([$id]);
    return $id;
}
function pn_ekb(string $local): int { return (new DateTime($local, new DateTimeZone('Asia/Yekaterinburg')))->getTimestamp(); }
function pn_nt_count(int $cid, string $kind = ''): int {
    $st = pn_db()->prepare('select count(*) from notifications where client_id = ?' . ($kind ? ' and kind = ?' : '')); $st->execute($kind ? [$cid, $kind] : [$cid]); return (int) $st->fetchColumn();
}

pn_t('уведомление: в ленте; Telegram при tg_chat_id и notify_tg=1, иначе sent_tg=2', function () {
    $c = pn_nt_fixture();
    $id = notify($c, 'doc', 'Новый документ', 'Смета на ремонт', '/kabinet/sdelka/1/', 1_000_000);
    $n = pn_db()->query("select * from notifications where id = $id")->fetch();
    pn_eq([(int) $n['sent_tg'], (int) $n['sent_push'], $n['read_at']], [1, 2, null]);
    pn_ok(str_contains($GLOBALS['PN_HTTP_LOG'][0][1], 'https://p.example.ru/kabinet/sdelka/1/'), 'ссылка — от настройки domain');
    pn_ok(str_contains($GLOBALS['PN_HTTP_LOG'][0][1], 'Смета на ремонт'), 'текст');
    pn_db()->exec("update clients set notify_tg = 0 where id = $c");
    $id2 = notify($c, 'doc', 'Ещё документ', '', '/kabinet/', 1_000_000);
    pn_eq((int) pn_db()->query("select sent_tg from notifications where id = $id2")->fetchColumn(), 2, 'выключено в профиле');
    $c2 = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    pn_eq((int) pn_db()->query('select sent_tg from notifications where id = ' . notify($c2, 'doc', 'X', '', '/kabinet/', 1_000_000))->fetchColumn(), 2, 'нет Telegram');
});
pn_t('повтор по cron: Telegram 500 → attempts+1; после 5 попыток не шлём', function () {
    $c = pn_nt_fixture(); $GLOBALS['PN_HTTP_CODE'] = 500;
    $id = notify($c, 'doc', 'Документ', '', '/kabinet/', 1_000_000);
    pn_eq((int) pn_db()->query("select attempts from notifications where id = $id")->fetchColumn(), 1);
    for ($i = 0; $i < 6; $i++) notify_pending();
    pn_eq((int) pn_db()->query("select attempts from notifications where id = $id")->fetchColumn(), 5, 'не больше 5 попыток');
    $GLOBALS['PN_HTTP_CODE'] = 200; $GLOBALS['PN_HTTP_LOG'] = [];
    notify_pending();
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 0, 'после 5 — не шлём');
    $id2 = notify($c, 'doc', 'Второй', '', '/kabinet/', 1_000_000);
    pn_eq((int) pn_db()->query("select sent_tg from notifications where id = $id2")->fetchColumn(), 1);
});
pn_t('просмотр: напоминание накануне в 18:00 и за 2 ч, каждое один раз', function () {
    $c = pn_nt_fixture();
    $r = lead_accept(['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 912 345-67-89', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30, 'slot' => 'Завтра, вечер'], '7.7.7.7', 1_000_000, $c);
    viewing_confirm((int) $r['id'], '2026-12-05T19:00', 1);
    $before = pn_nt_count($c, 'viewing_reminder');
    pn_eq(reminders_run(pn_ekb('2026-12-04 17:59')), 0, 'рано');
    pn_eq(reminders_run(pn_ekb('2026-12-04 18:00')), 1, 'накануне в 18:00');
    pn_eq(reminders_run(pn_ekb('2026-12-04 21:00')), 0, 'второй раз — нет');
    pn_eq(reminders_run(pn_ekb('2026-12-05 17:00')), 1, 'за 2 часа');
    pn_eq(reminders_run(pn_ekb('2026-12-05 18:00')), 0);
    pn_eq(pn_nt_count($c, 'viewing_reminder') - $before, 2);
    pn_ok(str_contains((string) pn_db()->query("select body from notifications where kind = 'viewing_reminder' order by id limit 1")->fetchColumn(), '19:00'), 'время в тексте');
});
pn_t('платёж: за 3 дня и в день платежа в 10:00; оплаченный — нет', function () {
    $c = pn_nt_fixture();
    $d = deal_create($c, 'dom', 'Дом', '', '', null);
    payments_split($d, 600_000, '2026-12-15', 2);
    $before = pn_nt_count($c, 'payment');
    pn_eq(reminders_run(pn_ekb('2026-12-12 09:59')), 0, 'рано');
    pn_eq(reminders_run(pn_ekb('2026-12-12 10:00')), 1, 'за 3 дня');
    pn_eq(reminders_run(pn_ekb('2026-12-13 10:00')), 0, 'не повторяется');
    pn_eq(reminders_run(pn_ekb('2026-12-15 10:00')), 1, 'в день платежа');
    $p2 = (int) pn_db()->query("select id from payments where deal_id = $d order by due_date desc limit 1")->fetchColumn();
    payment_mark_paid($p2, true, 1, 1_000_000);
    pn_eq(reminders_run(pn_ekb('2027-01-12 10:00')), 0, 'оплаченный — нет');
    pn_eq(pn_nt_count($c, 'payment') - $before, 2);
    pn_ok(str_contains((string) pn_db()->query("select body from notifications where kind = 'payment' order by id limit 1")->fetchColumn(), '300 000'), 'сумма в тексте');
});
pn_t('события: подтверждение записи, новый акт, новый документ, этап закрыт → уведомления', function () {
    $c = pn_nt_fixture();
    $r = lead_accept(['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 912 345-67-89', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30], '7.7.7.7', 1_000_000, $c);
    viewing_confirm((int) $r['id'], '2026-12-06T11:00', 1);
    pn_eq(pn_nt_count($c, 'viewing_confirmed'), 1);
    $d = deal_create($c, 'remont', 'Ремонт', '', '', null);
    $pdf = __DIR__ . '/_tmp/nt.pdf'; file_put_contents($pdf, "%PDF-1.4\n%%EOF\n");
    deal_file_add($d, ['name' => 'a.pdf', 'tmp_name' => $pdf, 'size' => filesize($pdf), 'error' => 0], 'act', 'Акт: черновые', null, true, 1);
    deal_file_add($d, ['name' => 'b.pdf', 'tmp_name' => $pdf, 'size' => filesize($pdf), 'error' => 0], 'estimate', 'Смета', null, false, 1);
    pn_eq([pn_nt_count($c, 'act'), pn_nt_count($c, 'doc')], [1, 1]);
    $st = deal_get($d)['stages'];
    $rows = array_map(fn($s) => ['id' => $s['id'], 'title' => $s['title'], 'status' => $s['title'] === 'Замер' ? 'done' : 'plan'], $st);
    deal_stage_save($d, $rows); deal_stage_save($d, $rows);
    pn_eq(pn_nt_count($c, 'stage'), 1, 'этап закрыт — одно уведомление, повторное сохранение не дублирует');
    $c2 = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    pn_db()->exec("update deals set status = 'canceled' where id = $d");
    deal_file_add($d, ['name' => 'c.pdf', 'tmp_name' => $pdf, 'size' => filesize($pdf), 'error' => 0], 'estimate', 'Смета 2', null, false, 1);
    pn_eq(pn_nt_count($c, 'doc'), 1, 'отменённая сделка — без уведомлений');
});
pn_t('лента: непрочитанные, «прочитать все»; чужие не видны', function () {
    $c = pn_nt_fixture(false);
    $c2 = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    $a = notify($c, 'doc', 'Первое', '', '/kabinet/', 1_000_000); notify($c, 'doc', 'Второе', '', '/kabinet/', 1_000_000);
    notify($c2, 'doc', 'Чужое', '', '/kabinet/', 1_000_000);
    pn_eq(count(notify_list($c, true)), 2);
    notify_read($c, $a);
    pn_eq(array_column(notify_list($c, true), 'title'), ['Второе']);
    ClientAuth::issueSession($c);
    $j = json_decode(pn_route('GET', '/api/me/notifications?unread=1')[2], true);
    pn_eq([$j['ok'], $j['unread'], count($j['items'])], [true, 1, 1]);
    pn_ok(!in_array('Чужое', array_column($j['items'], 'title'), true), 'чужие не видны');
    $html = pn_route('GET', '/kabinet/')[2];
    pn_ok(str_contains($html, 'kb-bell') && str_contains($html, 'data-kb-unread="1"'), 'колокольчик со счётчиком');
    [$code, , $page] = pn_route('GET', '/kabinet/uvedomleniya/');
    pn_eq($code, 200); pn_ok(str_contains($page, 'Второе') && str_contains($page, 'Первое'), 'лента');
    pn_eq(count(notify_list($c, true)), 0, 'открыли ленту — прочитаны');
    notify($c, 'doc', 'Третье', '', '/kabinet/', 1_000_000);
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    pn_eq(json_decode(pn_route('POST', '/api/me/notifications/read', [])[2], true)['ok'], true);
    pn_eq(count(notify_list($c, true)), 0, 'прочитать все');
    unset($_SERVER['HTTP_X_CSRF'], $GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_LOG'], $GLOBALS['PN_HTTP_CODE']);
});
