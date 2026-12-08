<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Вход клиента: Telegram-бот подтверждает номер, коды (Telegram, менеджер, проверяющие магазинов), лимиты (задача 2 плана 2026-12-02).
function pn_login_fixture(array $s = []): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = [];
    foreach ($s + ['tg_token' => 'T', 'tg_bot_name' => 'platforma_bot', 'tg_webhook_secret' => 'S'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 200;
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = [$url, $body]; return [$GLOBALS['PN_HTTP_CODE'], $GLOBALS['PN_HTTP_CODE'] ? '{"ok":true}' : '']; };
}
function pn_tg_msg(int $from, array $extra): array {
    return ['update_id' => 1, 'message' => ['message_id' => 1, 'from' => ['id' => $from], 'chat' => ['id' => $from, 'type' => 'private']] + $extra];
}
function pn_tg_last(): string { $l = $GLOBALS['PN_HTTP_LOG']; return $l ? end($l)[1] : ''; }
function pn_token_state(string $token): string {
    $st = pn_db()->prepare('select state from login_tokens where token = ?'); $st->execute([$token]); return (string) $st->fetchColumn();
}
// Полный вход через бота: старт на сайте → /start → «Поделиться номером».
function pn_tg_login(string $phone = '+7 965 500-29-18', int $from = 777, string $tgPhone = '79655002918'): string {
    $r = login_start($phone, true, '9.9.9.9', pn_now());
    tg_webhook(pn_tg_msg($from, ['text' => '/start ' . $r['token']]), 'S', pn_now());
    tg_webhook(pn_tg_msg($from, ['contact' => ['phone_number' => $tgPhone, 'user_id' => $from]]), 'S', pn_now());
    return $r['token'];
}

pn_t('старт: первый вход без согласия → consent', function () {
    pn_login_fixture();
    pn_eq(login_start('+7 965 500-29-18', false, '1.1.1.1', 1_000_000)['error'], 'consent');
    pn_eq(login_start('123', true, '1.1.1.1', 1_000_000)['error'], 'phone');
});
pn_t('старт: ссылка на бота, токен 43 символа, живёт 600 с', function () {
    pn_login_fixture();
    $r = login_start('8 (965) 500-29-18', true, '1.1.1.1', 1_000_000);
    pn_eq($r['ok'], true); pn_eq(strlen($r['token']), 43); pn_ok(!isset($r['known']), 'без признака «бот знает номер»');
    pn_eq($r['link'], 'https://t.me/platforma_bot?start=' . $r['token']);
    $t = pn_db()->query('select * from login_tokens')->fetch();
    pn_eq([$t['phone'], $t['channel'], $t['state'], (int) $t['expires_at'] - (int) $t['created_at']], ['+79655002918', 'tg', 'pending', 600]);
    pn_ok($t['ip_hash'] !== '1.1.1.1' && strlen($t['ip_hash']) === 64, 'IP — хешем');
});
pn_t('старт: бот не настроен → bot', function () {
    pn_login_fixture(['tg_token' => '']);
    pn_eq(login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000)['error'], 'bot');
    pn_login_fixture(['tg_bot_name' => '']);
    pn_eq(login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000)['error'], 'bot');
});
pn_t('лимит: 6-й старт за час на номер → rate; 21-й с IP → rate', function () {
    pn_login_fixture();
    for ($i = 0; $i < 5; $i++) pn_eq(login_start('+7 965 500-29-18', true, '2.2.2.2', 1_000_000 + $i)['ok'], true);
    pn_eq(login_start('+7 965 500-29-18', true, '2.2.2.3', 1_000_000 + 10)['error'], 'rate', 'номер, другой IP');
    pn_eq(login_start('+7 965 500-29-18', true, '2.2.2.2', 1_000_000 + 3700)['ok'], true, 'через час');
    for ($i = 0; $i < 19; $i++) pn_eq(login_start(sprintf('+7 912 000-00-%02d', $i), true, '2.2.2.2', 1_000_000 + 3701 + $i)['ok'], true, "старт $i");
    pn_eq(login_start('+7 912 000-00-99', true, '2.2.2.2', 1_000_000 + 3800)['error'], 'rate', '21-й с IP за час');
});
pn_t('бот: неверный секрет → 403', function () {
    pn_login_fixture();
    pn_eq(tg_webhook([], 'не тот', 1_000_000)[0], 403);
    pn_eq(tg_webhook(pn_tg_msg(1, ['text' => 'привет']), 'S', 1_000_000)[0], 200);
    pn_login_fixture(['tg_webhook_secret' => '']);
    pn_eq(tg_webhook([], '', 1_000_000)[0], 403, 'секрет не задан — вебхук закрыт');
});
pn_t('бот: /start <токен> → кнопка request_contact', function () {
    pn_login_fixture();
    $r = login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000);
    tg_webhook(pn_tg_msg(777, ['text' => '/start ' . $r['token']]), 'S', 1_000_000);
    pn_ok(str_contains(pn_tg_last(), '"request_contact":true'), 'кнопка «Поделиться номером»');
    pn_ok(str_contains($GLOBALS['PN_HTTP_LOG'][0][0], '/botT/sendMessage'), 'тем же ботом');
    pn_eq((int) pn_db()->query('select tg_user_id from login_tokens')->fetchColumn(), 777);
});
pn_t('бот: чужой контакт (contact.user_id ≠ from.id) → токен pending', function () {
    pn_login_fixture();
    $r = login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000);
    tg_webhook(pn_tg_msg(777, ['text' => '/start ' . $r['token']]), 'S', 1_000_000);
    tg_webhook(pn_tg_msg(777, ['contact' => ['phone_number' => '79655002918', 'user_id' => 555]]), 'S', 1_000_000);
    pn_eq(pn_token_state($r['token']), 'pending');
    pn_ok(str_contains(pn_tg_last(), 'свой номер'), 'просим свой номер');
});
pn_t('бот: номер не совпал → pending и ответ «не совпадает»', function () {
    pn_login_fixture();
    $r = login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000);
    tg_webhook(pn_tg_msg(777, ['text' => '/start ' . $r['token']]), 'S', 1_000_000);
    tg_webhook(pn_tg_msg(777, ['contact' => ['phone_number' => '79120000000', 'user_id' => 777]]), 'S', 1_000_000);
    pn_eq(pn_token_state($r['token']), 'pending');
    pn_ok(str_contains(pn_tg_last(), 'не совпадает'), 'объясняем');
});
// Быстрый вход (галочка login_tg_quick): без кода. Вход с кодом по умолчанию — login_confirm_test.php.
pn_t('бот (быстрый вход): свой номер «79655002918» без плюса → confirmed, у клиента tg_chat_id', function () {
    pn_login_fixture(['login_tg_quick' => true]);
    $t = pn_tg_login();
    pn_eq(pn_token_state($t), 'confirmed');
    $c = pn_db()->query('select * from clients')->fetch();
    pn_eq([$c['phone'], (int) $c['tg_user_id'], (int) $c['tg_chat_id']], ['+79655002918', 777, 777]);
    pn_ok(str_contains(pn_tg_last(), 'Готово'), 'бот отвечает');
    pn_login_fixture(['login_tg_quick' => true]); pn_eq(pn_token_state(pn_tg_login('+7 965 500-29-18', 778, '+79655002918')), 'confirmed', 'и с плюсом');
    pn_login_fixture(); pn_eq(pn_token_state(pn_tg_login()), 'code', 'по умолчанию — ждём код из бота');
});
pn_t('статус (быстрый вход): confirmed → ok и cookie один раз; повтор → unknown', function () {
    pn_login_fixture(['login_tg_quick' => true]);
    $t = pn_tg_login();
    pn_eq(login_status($t, 1_000_000 + 30), ['state' => 'ok', 'next' => '/kabinet/']);
    pn_eq(strlen($GLOBALS['PN_COOKIES']['pn_client']['value']), 43);
    pn_eq(ClientAuth::current()['phone'], '+79655002918');
    pn_ok(ClientAuth::current()['consent_at'] !== null, 'согласие записано');
    pn_eq(login_status($t, 1_000_000 + 31)['state'], 'unknown', 'вторая сессия не выдаётся');
    pn_eq((int) pn_db()->query('select count(*) from client_sessions')->fetchColumn(), 1);
    pn_eq(login_status('нет-такого', 1_000_000)['state'], 'unknown');
});
pn_t('статус: через 601 с → expired', function () {
    pn_login_fixture();
    $r = login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000);
    pn_eq(login_status($r['token'], 1_000_000 + 30)['state'], 'pending');
    pn_eq(login_status($r['token'], 1_000_000 + 601)['state'], 'expired');
});
pn_t('код в Telegram: только известному номеру; 5 неверных → attempts', function () {
    pn_login_fixture();
    pn_eq(login_send_code('+7 965 500-29-18', '1.1.1.1', 1_000_000), ['ok' => true], 'бот номера не знает — ответ тот же, не выдаём, клиент ли это');
    pn_eq($GLOBALS['PN_HTTP_LOG'], [], '…но ничего не уходит');
    pn_tg_login(); ClientAuth::reset(); $_COOKIE = [];
    pn_eq(login_start('+7 965 500-29-18', true, '1.1.1.1', 1_000_000)['ok'], true, 'старт входа как у всех (кнопка «Прислать код» — всем)');
    pn_eq(login_send_code('+7 965 500-29-18', '1.1.1.1', 1_000_000)['ok'], true);
    preg_match('~(\d{6})~', pn_tg_last(), $m); $code = $m[1];
    for ($i = 1; $i <= 4; $i++) pn_eq(login_check_code('+7 965 500-29-18', '000000' === $code ? '111111' : '000000', true, '1.1.1.1', 1_000_000)['error'], 'code');
    pn_eq(login_check_code('+7 965 500-29-18', '000000' === $code ? '111111' : '000000', true, '1.1.1.1', 1_000_000)['error'], 'attempts');
    pn_eq(login_check_code('+7 965 500-29-18', $code, true, '1.1.1.1', 1_000_000)['ok'], false, 'после 5 ошибок код сгорел');
    pn_eq(login_send_code('+7 965 500-29-18', '1.1.1.1', 1_000_000)['ok'], true);
    preg_match('~(\d{6})~', pn_tg_last(), $m);
    pn_eq(login_check_code('+7 965 500-29-18', $m[1], true, '1.1.1.1', 1_000_000), ['ok' => true, 'next' => '/kabinet/']);
    pn_eq(ClientAuth::current()['phone'], '+79655002918');
});
pn_t('код менеджера: 24 ч, создаёт клиента, пишет в журнал', function () {
    pn_login_fixture();
    $r = login_manager_code('+7 912 345-67-89', 1, 1_000_000);
    pn_eq($r['ok'], true); pn_ok(preg_match('~^\d{6}$~', $r['code']) === 1, '6 цифр');
    pn_eq(pn_db()->query('select phone from clients where id = ' . (int) $r['client_id'])->fetchColumn(), '+79123456789');
    pn_eq(pn_db()->query("select action from audit order by id desc")->fetchColumn(), 'login_code');
    pn_eq(login_check_code('+7 912 345-67-89', $r['code'], true, '1.1.1.1', 1_000_000 + 86401)['ok'], false, 'через сутки — нет');
    $r = login_manager_code('+7 912 345-67-89', 1, 1_000_000);
    pn_eq(login_check_code('+7 912 345-67-89', $r['code'], true, '1.1.1.1', 1_000_000 + 86000)['ok'], true, 'в течение суток — да');
    pn_eq(login_manager_code('12', 1, 1_000_000)['error'], 'phone');
});
pn_t('номер для проверяющих: выключен → нет; включён → только этот номер', function () {
    pn_login_fixture(['review_enabled' => false, 'review_phone' => '+7 900 000-00-00', 'review_code' => '424242']);
    pn_eq(login_check_code('+79000000000', '424242', true, '1.1.1.1', 1_000_000)['ok'], false, 'выключен');
    pn_setting_set('review_enabled', true);
    pn_eq(login_check_code('+7 900 000-00-00', '424242', true, '1.1.1.1', 1_000_000)['ok'], true, 'включён');
    ClientAuth::reset(); $_COOKIE = [];
    pn_eq(login_check_code('+7 965 500-29-18', '424242', true, '1.1.1.1', 1_000_000)['ok'], false, 'другой номер с тем же кодом');
});
pn_t('коды хранятся только как HMAC', function () {
    pn_login_fixture();
    $r = login_manager_code('+7 965 500-29-18', 1, 1_000_000);
    $h = pn_db()->query("select code_hash from login_tokens where channel = 'manager'")->fetchColumn();
    pn_ok($h !== $r['code'] && !str_contains((string) $h, $r['code']), 'кода в открытую нет');
    pn_eq($h, pn_hmac('code|+79655002918|' . $r['code']));
});
pn_t('Telegram недоступен: send_code → bot сразу, код не действует', function () {
    pn_login_fixture();
    pn_tg_login(); ClientAuth::reset(); $_COOKIE = [];
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 0;
    pn_eq(login_send_code('+7 965 500-29-18', '1.1.1.1', 1_000_000)['error'], 'bot');
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 1, 'одна попытка, без повторов');
    pn_eq((int) pn_db()->query("select count(*) from login_tokens where channel = 'code' and state = 'pending'")->fetchColumn(), 0);
});
unset($GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_CODE'], $GLOBALS['PN_HTTP_LOG']);
pn_t('маршрут /tg/hook/: секрет из заголовка запроса', function () {
    pn_login_fixture();
    $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] = 'не тот';
    pn_eq(pn_route('POST', '/tg/hook/', pn_tg_msg(1, ['text' => '/start']))[0], 403);
    $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] = 'S';
    [$code, $h, $body] = pn_route('POST', '/tg/hook/', pn_tg_msg(1, ['text' => '/start']));
    pn_eq([$code, $body], [200, '{}']); pn_ok(str_contains($h['Content-Type'], 'json'));
    unset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']);
    unset($GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_CODE'], $GLOBALS['PN_HTTP_LOG']);
});
