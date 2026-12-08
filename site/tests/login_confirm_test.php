<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Вход через бота с кодом (по умолчанию): после «Поделиться номером» бот присылает код, сессию даёт только код, введённый на сайте.
// Ссылка на бота, присланная мошенником, сама по себе никого не впускает. Галочка «быстрый вход» возвращает вход без кода.
function pn_lc_fixture(array $s = []): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = [];
    foreach ($s + ['tg_token' => 'T', 'tg_bot_name' => 'platforma_bot', 'tg_webhook_secret' => 'S'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 200;
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body, $o = []) { $GLOBALS['PN_HTTP_LOG'][] = [$url, $body]; return [$GLOBALS['PN_HTTP_CODE'], $GLOBALS['PN_HTTP_CODE'] ? '{"ok":true}' : '']; };
}
function pn_lc_msg(int $from, array $extra): array {
    return ['update_id' => 1, 'message' => ['message_id' => 1, 'from' => ['id' => $from], 'chat' => ['id' => $from, 'type' => 'private']] + $extra];
}
function pn_lc_last(): string { $l = $GLOBALS['PN_HTTP_LOG']; return $l ? (string) end($l)[1] : ''; }
function pn_lc_start(string $phone = '+7 912 345-67-89'): string {             // сайт → /start в боте
    $r = login_start($phone, true, '9.9.9.9', pn_now());
    tg_webhook(pn_lc_msg(777, ['text' => '/start ' . $r['token']]), 'S', pn_now());
    return $r['token'];
}
function pn_lc_share(string $tgPhone = '79123456789'): void {
    tg_webhook(pn_lc_msg(777, ['contact' => ['phone_number' => $tgPhone, 'user_id' => 777]]), 'S', pn_now());
}
function pn_lc_code(): string { preg_match('~<code>(\d{6})</code>~', pn_lc_last(), $m); return $m[1] ?? ''; }

pn_t('бот по умолчанию: «Поделиться номером» → код в Telegram; без кода страница не входит', function () {
    pn_lc_fixture();
    $t = pn_lc_start();
    pn_ok(str_contains(pn_lc_last(), 'пришлём код'), 'в первом сообщении: дальше будет код');
    pn_lc_share();
    pn_eq(login_status($t, pn_now() + 5), ['state' => 'code'], 'страница переключается на ввод кода');
    pn_ok(!isset($GLOBALS['PN_COOKIES']['pn_client']), 'по одной кнопке сессия не выдаётся');
    $msg = pn_lc_last(); $code = pn_lc_code();
    pn_ok(preg_match('~^\d{6}$~', $code) === 1, 'код в сообщении: ' . mb_substr($msg, 0, 120));
    pn_ok(str_contains($msg, '"parse_mode":"HTML"') && str_contains($msg, 'remove_keyboard') && str_contains($msg, 'Никому'), 'моноширинный код, кнопка убрана, предупреждение');
    pn_eq((int) pn_db()->query("select tg_chat_id from clients where phone = '+79123456789'")->fetchColumn(), 777, 'Telegram привязан — дальше можно «Прислать код»');
    pn_eq(login_check_code('+7 912 345-67-89', $code, true, '9.9.9.9', pn_now() + 30), ['ok' => true, 'next' => '/kabinet/']);
    pn_eq(ClientAuth::current()['phone'], '+79123456789');
    pn_ok(ClientAuth::current()['consent_at'] !== null, 'согласие записано');
    pn_eq(login_status($t, pn_now() + 31)['state'], 'code', 'опрос второй сессии не даёт');
    pn_eq((int) pn_db()->query('select count(*) from client_sessions')->fetchColumn(), 1);
});
pn_t('код из бота: гасит прежний код менеджера; 5 ошибок — код сгорел', function () {
    pn_lc_fixture();
    $m = login_manager_code('+7 912 345-67-89', 1, pn_now())['code'];
    pn_lc_start(); pn_lc_share(); $code = pn_lc_code();
    $bad = $code === '000000' ? '111111' : '000000';
    pn_eq(login_check_code('+7 912 345-67-89', $m === $code ? $bad : $m, true, '9.9.9.9', pn_now())['error'] ?? '', 'code', 'у номера один действующий код — из бота');
    foreach (range(1, 3) as $i) login_check_code('+7 912 345-67-89', $bad, true, '9.9.9.9', pn_now());
    pn_eq(login_check_code('+7 912 345-67-89', $bad, true, '9.9.9.9', pn_now())['error'] ?? '', 'attempts');
    pn_ok(empty(login_check_code('+7 912 345-67-89', $code, true, '9.9.9.9', pn_now())['ok']), 'после 5 ошибок верный код не принимается');
});
pn_t('код из бота не дошёл: код недействителен, «Прислать код в Telegram» выручает', function () {
    pn_lc_fixture();
    $t = pn_lc_start();
    $GLOBALS['PN_HTTP_CODE'] = 0; pn_lc_share(); $GLOBALS['PN_HTTP_CODE'] = 200;
    pn_eq(login_status($t, pn_now())['state'], 'code');
    pn_eq((int) pn_db()->query("select count(*) from login_tokens where channel = 'confirm' and state = 'pending'")->fetchColumn(), 0, 'неотправленный код не действует');
    pn_eq(login_send_code('+7 912 345-67-89', '9.9.9.9', pn_now())['ok'], true, 'номер бот уже знает');
    preg_match('~(\d{6})~', pn_lc_last(), $mm);
    pn_eq(login_check_code('+7 912 345-67-89', $mm[1], true, '9.9.9.9', pn_now())['ok'] ?? false, true);
});
pn_t('быстрый вход (галочка): без кода, как раньше; тексты бота и страницы входа — по режиму', function () {
    pn_lc_fixture();
    [, , $page] = pn_route('GET', '/kabinet/vhod/');
    pn_ok(str_contains($page, 'введите код, который пришлёт бот') && !str_contains($page, 'вход выполнится сам'), 'по умолчанию — про код');
    pn_lc_fixture(['login_tg_quick' => true]);
    $t = pn_lc_start();
    pn_ok(str_contains(pn_lc_last(), 'кнопка впустит'), 'без кода — предупреждение про кнопку');
    pn_lc_share();
    pn_ok(str_contains(pn_lc_last(), 'вход выполнится сам') && pn_lc_code() === '', 'кода нет');
    pn_eq(login_status($t, pn_now() + 5)['state'], 'ok', 'страница входит сама');
    ClientAuth::reset(); $_COOKIE = [];
    [, , $page] = pn_route('GET', '/kabinet/vhod/');
    pn_ok(str_contains($page, 'вход выполнится сам'), 'страница входа — про быстрый вход');
});
pn_t('настройка «Быстрый вход» есть в админке и по умолчанию выключена', function () {
    pn_lc_fixture();
    pn_ok(isset(pn_settings_fields()['login_tg_quick']) && pn_settings_fields()['login_tg_quick']['type'] === 'bool');
    pn_eq(login_tg_quick(), false);
});
unset($GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_CODE'], $GLOBALS['PN_HTTP_LOG']);
