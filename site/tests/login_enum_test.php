<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Ответы входа не выдают, есть ли номер среди клиентов (152-ФЗ: сам факт, что человек — клиент агентства, — его данные),
// и подбор кода ограничен не только на номер, но и на IP.
function pn_le_fixture(): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = [];
    foreach (['tg_token' => 'T', 'tg_bot_name' => 'platforma_bot', 'tg_webhook_secret' => 'S'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = [$url, $body]; return [200, '{"ok":true}']; };
}
// Клиент, который уже входил с согласием и подключил Telegram.
function pn_le_client(string $phone = '+79123456789'): void {
    $code = login_manager_code($phone, 1, 1_000_000)['code'];
    pn_eq(login_check_code($phone, $code, true, '5.5.5.5', 1_000_000)['ok'] ?? false, true);
    pn_db()->prepare('update clients set tg_chat_id = 4242 where phone = ?')->execute([$phone]);
    ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_HTTP_LOG'] = [];
}

pn_t('вход без согласия: одинаковый ответ клиенту и незнакомому номеру', function () {
    pn_le_fixture(); pn_le_client();
    pn_eq(login_start('+7 912 345-67-89', false, '1.1.1.1', 1_000_000)['error'] ?? 'ok', 'consent', 'клиент');
    pn_eq(login_start('+7 912 000-00-01', false, '1.1.1.1', 1_000_000)['error'] ?? 'ok', 'consent', 'незнакомый номер');
    pn_eq(login_check_code('+7 912 345-67-89', '123456', false, '1.1.1.1', 1_000_000)['error'] ?? 'ok', 'consent');
    pn_eq(login_check_code('+7 912 000-00-01', '123456', false, '1.1.1.1', 1_000_000)['error'] ?? 'ok', 'consent');
    $c = login_start('+7 912 345-67-89', true, '1.1.1.1', 1_000_000);
    pn_eq($c['ok'] ?? false, true, 'с согласием — как обычно');
});
pn_t('«Прислать код в Telegram»: незнакомому номеру тот же ответ, ничего не уходит; лимит IP — до проверки номера', function () {
    pn_le_fixture(); pn_le_client();
    pn_eq(login_send_code('+7 912 000-00-01', '2.2.2.2', 1_000_000), ['ok' => true], 'незнакомый номер — как будто отправили');
    pn_eq($GLOBALS['PN_HTTP_LOG'], [], 'в Telegram ничего не ушло');
    pn_eq(login_send_code('+7 912 345-67-89', '2.2.2.2', 1_000_000), ['ok' => true], 'клиенту — настоящий код');
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 1);
    for ($i = 2; $i < PN_LOGIN_PER_IP; $i++) login_send_code(sprintf('+7 912 000-%02d-%02d', intdiv($i, 100), $i % 100 + 10), '2.2.2.2', 1_000_000);
    pn_eq(login_send_code('+7 912 000-99-99', '2.2.2.2', 1_000_000)['error'] ?? 'ok', 'rate', 'перебор номеров с одного IP упирается в лимит');
});
pn_t('проверка кода: нет кода и неверный код — один ответ', function () {
    pn_le_fixture(); pn_le_client();
    pn_eq(login_check_code('+7 912 000-00-01', '123456', true, '3.3.3.3', 1_000_000)['error'] ?? 'ok', 'code', 'кода нет');
    login_manager_code('+7 912 345-67-89', 1, 1_000_000);
    pn_eq(login_check_code('+7 912 345-67-89', '000000', true, '3.3.3.3', 1_000_000)['error'] ?? 'ok', 'code', 'код есть, но не тот');
});
pn_t('проверка кода: 30 ошибок с одного IP за час — дальше rate по любым номерам, другой IP и через час — можно', function () {
    pn_le_fixture(); pn_le_client();
    for ($i = 0; $i < PN_LOGIN_FAILS_PER_IP; $i++)
        pn_eq(login_check_code(sprintf('+7 912 001-%02d-%02d', intdiv($i, 100), $i % 100), '123456', true, '4.4.4.4', 1_000_000)['error'], 'code');
    $code = login_manager_code('+7 912 345-67-89', 1, 1_000_000)['code'];
    pn_eq(login_check_code('+7 912 345-67-89', $code, true, '4.4.4.4', 1_000_100)['error'] ?? 'ok', 'rate', 'даже верный код — после лимита с этого IP');
    pn_eq(login_check_code('+7 912 345-67-89', $code, true, '6.6.6.6', 1_000_100)['ok'] ?? false, true, 'с другого IP — входит');
    ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = [];
    $code = login_manager_code('+7 912 345-67-89', 1, 1_003_700)['code'];
    pn_eq(login_check_code('+7 912 345-67-89', $code, true, '4.4.4.4', 1_003_700)['ok'] ?? false, true, 'через час лимит снят');
    $n = (int) pn_db()->query('select count(*) from login_fails')->fetchColumn();
    pn_ok($n <= PN_LOGIN_FAILS_PER_IP, "ошибки хранятся без IP в открытом виде и чистятся: $n");
    pn_eq((int) pn_db()->query("select count(*) from login_fails where ip_hash = '4.4.4.4'")->fetchColumn(), 0, 'IP — только хешем');
});

// Аудит 2026-12-04, S4: ответ на «Получить код в Telegram» тоже не выдаёт, клиент ли номер и подключён ли у него Telegram (было поле known).
pn_t('старт входа: клиенту с Telegram и незнакомому номеру — ответы одной формы', function () {
    pn_le_fixture(); pn_le_client();
    $a = login_start('+7 912 345-67-89', true, '1.1.1.1', 1_000_000);
    $b = login_start('+7 912 000-00-01', true, '1.1.1.2', 1_000_000);
    pn_eq(array_keys($a), array_keys($b), 'одинаковые поля');
    pn_ok(!array_key_exists('known', $a), 'без признака «бот знает номер»');
    pn_ok(!str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/kabinet.js'), 'r.known'), 'страница входа его не ждёт');
});
