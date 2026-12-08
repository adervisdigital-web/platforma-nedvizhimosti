<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Замечания финальной проверки ветки kabinet-app (2026-12-02): подбор кода, выход везде, бот, суммы, акты, журнал, номера.
function pn_kr_fixture(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-kr';
    pn_setting_set('tg_token', 'T'); pn_setting_set('tg_bot_name', 'platforma_bot'); pn_setting_set('tg_chat_id', '');
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b, $o = []) { $GLOBALS['PN_HTTP_LOG'][] = [$u, $b]; return [200, '{"ok":true}']; };
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    pn_db()->exec("update clients set tg_user_id = 777, tg_chat_id = 777, consent_at = '2026-12-01 00:00:00' where id = $id");
    return $id;
}
function pn_kr_code(): string {                                                  // код из последнего сообщения бота
    preg_match('~(\d{6})~', (string) end($GLOBALS['PN_HTTP_LOG'])[1], $m);
    return $m[1] ?? '';
}
function pn_kr_pending(string $phone): int {
    return (int) pn_db()->query("select count(*) from login_tokens where phone = '$phone' and channel in ('code','manager') and state = 'pending'")->fetchColumn();
}

pn_t('код входа: новый гасит прежние, попытка списывается до сравнения, проверяющим — блокировка', function () {
    pn_kr_fixture();
    $m = login_manager_code('+79123456789', 1, 1_000_000)['code'];
    pn_ok(login_send_code('+79123456789', '10.0.0.1', 1_000_000)['ok'], 'код в Telegram');
    $tg = pn_kr_code();
    pn_eq(pn_kr_pending('+79123456789'), 1, 'действует только последний код');
    pn_eq(login_check_code('+79123456789', $m, true, '10.0.0.2', 1_000_000)['error'] ?? '', 'code', 'прежний код менеджера больше не подходит');
    foreach (range(1, 3) as $i) pn_eq(login_check_code('+79123456789', '000000', true, '10.0.0.2', 1_000_000)['error'] ?? '', 'code');
    pn_ok(login_check_code('+79123456789', $tg, true, '10.0.0.2', 1_000_000)['ok'] ?? false, 'пятая попытка — верным кодом — входит');
    // без верного кода: пять неверных — и код сгорел, даже если потом ввести верный
    ClientAuth::reset(); $_COOKIE = [];
    login_send_code('+79123456789', '10.0.0.1', 1_000_000); $tg = pn_kr_code();
    foreach (range(1, 5) as $i) $last = login_check_code('+79123456789', '000000', true, '10.0.0.2', 1_000_000);
    pn_eq($last['error'] ?? '', 'attempts');
    pn_ok(empty(login_check_code('+79123456789', $tg, true, '10.0.0.2', 1_000_000)['ok']), 'после 5 ошибок верный код не принимается');
    // постоянный код проверяющих: 10 ошибок в час — дальше и верный не пускает, через час снова можно
    pn_setting_set('review_enabled', 1); pn_setting_set('review_phone', '+79000000000'); pn_setting_set('review_code', '424242');
    foreach (range(1, 10) as $i) login_check_code('+79000000000', '111111', true, '10.0.0.3', 1_000_000);
    pn_eq(login_check_code('+79000000000', '424242', true, '10.0.0.3', 1_000_000)['error'] ?? '', 'rate', 'подбор кода проверяющих остановлен');
    ClientAuth::reset(); $_COOKIE = [];
    pn_ok(login_check_code('+79000000000', '424242', true, '10.0.0.3', 1_000_000 + 3601)['ok'] ?? false, 'через час — входит');
});
pn_t('выход на всех устройствах снимает iPhone и push; ничейный токен переходит новому владельцу', function () {
    $a = pn_kr_fixture();
    ClientAuth::issueSession($a); $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    $tok = str_repeat('ab', 32);
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => $tok])[0], 200);
    push_subscribe($a, 'https://fcm.googleapis.com/fcm/send/x', 'ua');
    pn_eq(pn_route('POST', '/api/me/logout', ['all' => 1])[0], 200);
    pn_eq([(int) pn_db()->query("select count(*) from devices where client_id = $a")->fetchColumn(),
           (int) pn_db()->query("select count(*) from push_subscriptions where client_id = $a")->fetchColumn()], [0, 0], 'потерянный телефон больше ничего не получает');
    // телефон продан: прежний владелец вышел не из приложения (сессии истекли), новый клиент на том же iPhone
    pn_db()->prepare("insert into devices(client_id, platform, token) values (?, 'ios', ?)")->execute([$a, $tok]);
    $b = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    pn_eq(device_register($b, 'ios', $tok), 'ok', 'у прежнего владельца нет живых сессий — токен переходит');
    pn_eq((int) pn_db()->query('select client_id from devices')->fetchColumn(), $b);
    $_COOKIE = []; ClientAuth::reset(); ClientAuth::issueSession($b);
    $c = (int) ClientAuth::findOrCreate('+79004445566')['id'];
    pn_eq(device_register($c, 'ios', $tok), 'taken', 'у владельца есть сессия — чужой не перезапишет');
});
pn_t('бот: вход только по номеру +7; в сообщении — когда и с какого устройства начат вход', function () {
    pn_kr_fixture();
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
    pn_setting_set('tg_webhook_secret', 'S');
    $r = login_start('+74951234567', true, '10.0.0.1', 1_000_000);
    tg_webhook(['message' => ['from' => ['id' => 55], 'chat' => ['id' => 55, 'type' => 'private'], 'text' => '/start ' . $r['token']]], 'S', 1_000_000);
    $msg = (string) end($GLOBALS['PN_HTTP_LOG'])[1];
    pn_ok(str_contains($msg, 'Chrome') && str_contains($msg, 'Android'), 'устройство');
    pn_ok(str_contains($msg, (new DateTime('@1000000'))->setTimezone(new DateTimeZone('Asia/Yekaterinburg'))->format('H:i')), 'время по Екатеринбургу');
    pn_ok(str_contains($msg, 'не вы'), 'предупреждение: начинали не вы — не нажимайте');
    // номер Вьетнама +84 95 123 4567 приходит как «84951234567» — не должен совпасть с +7 495 123-45-67
    tg_webhook(['message' => ['from' => ['id' => 55], 'chat' => ['id' => 55, 'type' => 'private'], 'contact' => ['user_id' => 55, 'phone_number' => '84951234567']]], 'S', 1_000_000);
    pn_eq(login_status($r['token'], 1_000_000)['state'], 'pending', 'чужой номер на «8» не подтверждает вход');
    tg_webhook(['message' => ['from' => ['id' => 55], 'chat' => ['id' => 55, 'type' => 'private'], 'contact' => ['user_id' => 55, 'phone_number' => '+74951234567']]], 'S', 1_000_000);
    pn_eq(login_status($r['token'], 1_000_000)['state'], 'code', 'свой номер +7 — бот прислал код');
    preg_match('~<code>(\d{6})</code>~', (string) end($GLOBALS['PN_HTTP_LOG'])[1], $mm);
    pn_ok(login_check_code('+74951234567', $mm[1] ?? '', true, '10.0.0.1', 1_000_000)['ok'] ?? false, 'код из бота — входит');
});
pn_t('сделка: сумма с копейками не умножается на 100; подтверждённый акт в журнале и не удаляется', function () {
    $c = pn_kr_fixture();
    $d = deal_create($c, 'remont', 'Ремонт', '', '', 1);
    pn_eq([pn_money_parse('1 500 000,00'), pn_money_parse('1500000.50'), pn_money_parse('1 500 000'), pn_money_parse("2\u{00A0}000 ₽"), pn_money_parse('abc'), pn_money_parse('1.500.000')],
          [1_500_000, 1_500_001, 1_500_000, 2000, 0, 0]);
    pn_admin_deal_post($d, ['do' => 'payment_add', 'amount' => '1 500 000,00', 'due' => '2027-01-15'], [], 1);
    pn_eq((int) pn_db()->query("select amount from payments where deal_id = $d")->fetchColumn(), 1_500_000);
    pn_admin_deal_post($d, ['do' => 'split', 'total' => '600 000,00', 'first' => '2027-02-15', 'count' => 3], [], 1);
    pn_eq((int) pn_db()->query("select sum(amount) from payments where deal_id = $d")->fetchColumn(), 600_000, 'график — от суммы без копеек');
    $pdf = tempnam(sys_get_temp_dir(), 'pn'); file_put_contents($pdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    $f = deal_file_add($d, ['name' => 'a.pdf', 'tmp_name' => $pdf, 'size' => filesize($pdf), 'error' => 0], 'act', 'Акт', null, true, 1);
    pn_eq(act_confirm((int) $f['id'], $c, '10.0.0.9', 1_000_000), 'ok');
    pn_eq((int) pn_db()->query("select count(*) from audit where action = 'act_confirm'")->fetchColumn(), 1, 'подтверждение — в журнале');
    $msg = pn_admin_deal_post($d, ['do' => 'file_delete', 'file_id' => (int) $f['id']], [], 1);
    pn_ok(str_contains($msg, 'нельзя') && (int) pn_db()->query('select count(*) from deal_files where id = ' . (int) $f['id'])->fetchColumn() === 1, 'подтверждённый акт не удалить: ' . $msg);
});
pn_t('журнал настроек: секретные поля не попадают в журнал открытым текстом', function () {
    pn_test_db(); $_SESSION = [];
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['adm', password_hash('p', PASSWORD_DEFAULT), 'admin']);
    Auth::login('adm', 'p');
    pn_route('POST', '/admin/settings', ['do' => 'save', 'phone' => '+7 965 500-29-18', 'renovation_prices' => '20000;45000;80000', 'mortgage_programs' => 'Семейная | 6',
        'apns_p8' => '-----BEGIN PRIVATE KEY-----SECRETKEYDATA-----END PRIVATE KEY-----', 'review_code' => '424242', '_csrf' => csrf_token()]);
    $diff = (string) pn_db()->query("select diff from audit where entity = 'settings' order by id desc limit 1")->fetchColumn();
    pn_ok($diff !== '' && !str_contains($diff, 'SECRETKEYDATA') && !str_contains($diff, '424242'), 'в журнале: ' . mb_substr($diff, 0, 200));
    pn_ok(str_contains(json_encode(Repo::settingsAll()['apns_p8'] ?? ''), 'SECRETKEYDATA'), 'сам ключ сохранён');
});
