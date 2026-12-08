<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Приложение для iPhone: устройства (токены APNs) и отправка push через APNs по ключу .p8 (задача 12 плана 2026-12-02).
function pn_ap_key(): string {                                                   // P-256 в PKCS#8 — как файл .p8 из аккаунта Apple
    $o = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048];
    $k = @openssl_pkey_new($o) ?: openssl_pkey_new($o + ['config' => pn_openssl_cnf()]);
    openssl_pkey_export($k, $pem, null, $o + ['config' => pn_openssl_cnf()]);
    while (openssl_error_string() !== false);
    return $pem;
}
function pn_ap_fixture(bool $apns = true): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    pn_setting_set('tg_token', '');
    if ($apns) {
        pn_setting_set('ios_bundle_id', 'ru.platforma.kabinet'); pn_setting_set('apns_team_id', 'TEAM123456'); pn_setting_set('apns_key_id', 'KEY987654A');
        $GLOBALS['PN_AP_PEM'] ??= pn_ap_key();
        // .p8 вставили в поле одной строкой — переносы потерялись
        pn_setting_set('apns_p8', str_replace("\n", ' ', $GLOBALS['PN_AP_PEM']));
    }
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 200; $GLOBALS['PN_HTTP_BODY'] = '';
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b, $o = []) {
        $GLOBALS['PN_HTTP_LOG'][] = ['method' => $m, 'url' => $u, 'headers' => $h, 'body' => $b, 'opts' => $o];
        return [$GLOBALS['PN_HTTP_CODE'], $GLOBALS['PN_HTTP_BODY']];
    };
    return (int) ClientAuth::findOrCreate('+79123456789')['id'];
}
function pn_ap_hdr(array $h, string $name): ?string {
    foreach ($h as $l) if (stripos($l, $name . ':') === 0) return trim(substr($l, strlen($name) + 1));
    return null;
}
const PN_AP_TOKEN = 'a3f1c0de9b8e7d6c5b4a39281706f5e4d3c2b1a0f9e8d7c6b5a4938271605f4e';

pn_t('devices: токен ios сохраняется один раз, чужой клиент не перезаписывает', function () {
    $a = pn_ap_fixture(false);
    ClientAuth::issueSession($a); $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => strtoupper(PN_AP_TOKEN)])[0], 200);
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => PN_AP_TOKEN])[0], 200, 'повтор — без ошибки');
    pn_eq(pn_db()->query("select client_id, platform, token from devices")->fetchAll(), [['client_id' => $a, 'platform' => 'ios', 'token' => PN_AP_TOKEN]], 'одна запись, токен в нижнем регистре');
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => 'xyz'])[0], 422, 'не токен');
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'android', 'token' => PN_AP_TOKEN])[0], 422, 'только iOS');
    $b = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    $_COOKIE = []; ClientAuth::reset(); ClientAuth::issueSession($b); $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => PN_AP_TOKEN])[0], 409, 'чужой токен не перезаписывается');
    pn_eq(pn_route('POST', '/api/me/devices/remove', ['token' => PN_AP_TOKEN])[0], 200);
    pn_eq((int) pn_db()->query('select client_id from devices')->fetchColumn(), $a, 'и не удаляется чужим');
    $_COOKIE = []; ClientAuth::reset(); ClientAuth::issueSession($a); $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    pn_route('POST', '/api/me/devices/remove', ['token' => PN_AP_TOKEN]);                   // выход на этом телефоне
    $_COOKIE = []; ClientAuth::reset(); ClientAuth::issueSession($b); $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => PN_AP_TOKEN])[0], 200, 'после выхода прежнего владельца — можно');
    unset($_SERVER['HTTP_X_CSRF']);
    pn_eq(pn_route('POST', '/api/me/devices', ['platform' => 'ios', 'token' => PN_AP_TOKEN])[0], 403, 'без CSRF');
});
pn_t('APNs: JWT с kid и iss, запрос HTTP/2 на /3/device/<token>, тема — bundle id', function () {
    $c = pn_ap_fixture();
    pn_eq(apns_send(PN_AP_TOKEN, 'Просмотр подтверждён', 'ЖК «Липовый сквер», 5 декабря, 18:30', '/kabinet/zapisi/'), 200);
    $r = $GLOBALS['PN_HTTP_LOG'][0];
    pn_eq([$r['method'], $r['url']], ['POST', 'https://api.push.apple.com/3/device/' . PN_AP_TOKEN]);
    pn_eq($r['opts'][CURLOPT_HTTP_VERSION] ?? null, CURL_HTTP_VERSION_2_0, 'HTTP/2');
    pn_eq([pn_ap_hdr($r['headers'], 'apns-topic'), pn_ap_hdr($r['headers'], 'apns-push-type'), pn_ap_hdr($r['headers'], 'apns-priority')], ['ru.platforma.kabinet', 'alert', '10']);
    pn_eq(json_decode($r['body'], true), ['aps' => ['alert' => ['title' => 'Просмотр подтверждён', 'body' => 'ЖК «Липовый сквер», 5 декабря, 18:30'], 'sound' => 'default'], 'link' => '/kabinet/zapisi/']);
    pn_ok(preg_match('~^bearer ([\w-]+)\.([\w-]+)\.([\w-]+)$~', (string) pn_ap_hdr($r['headers'], 'authorization'), $m) === 1, 'bearer JWT');
    pn_eq(json_decode(pn_b64u_dec($m[1]), true), ['alg' => 'ES256', 'kid' => 'KEY987654A']);
    pn_eq(json_decode(pn_b64u_dec($m[2]), true), ['iss' => 'TEAM123456', 'iat' => 1_000_000]);
    $raw = pn_b64u_dec($m[3]); pn_eq(strlen($raw), 64);
    $int = function (string $v) { $v = ltrim($v, "\0"); if ($v === '' || ord($v[0]) & 0x80) $v = "\0" . $v; return "\x02" . chr(strlen($v)) . $v; };
    $der = "\x30" . chr(strlen($int(substr($raw, 0, 32)) . $int(substr($raw, 32)))) . $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
    $pub = openssl_pkey_get_details(openssl_pkey_get_private($GLOBALS['PN_AP_PEM']))['key'];
    pn_eq(openssl_verify("$m[1].$m[2]", $der, $pub, OPENSSL_ALGO_SHA256), 1, 'подпись ключом .p8 (переносы восстановлены)');
    // токен Apple переиспользуется: чаще раза в 20 минут менять нельзя, жить он может час
    $GLOBALS['PN_NOW'] = 1_000_000 + 600; apns_send(PN_AP_TOKEN, 'a', 'b', '/kabinet/');
    pn_eq(pn_ap_hdr($GLOBALS['PN_HTTP_LOG'][1]['headers'], 'authorization'), pn_ap_hdr($r['headers'], 'authorization'), 'через 10 минут — тот же JWT');
    $GLOBALS['PN_NOW'] = 1_000_000 + 3000; apns_send(PN_AP_TOKEN, 'a', 'b', '/kabinet/');
    pn_ok(pn_ap_hdr($GLOBALS['PN_HTTP_LOG'][2]['headers'], 'authorization') !== pn_ap_hdr($r['headers'], 'authorization'), 'через 50 минут — новый');
    pn_setting_set('apns_sandbox', 1); apns_send(PN_AP_TOKEN, 'a', 'b', '/kabinet/');
    pn_ok(str_starts_with($GLOBALS['PN_HTTP_LOG'][3]['url'], 'https://api.sandbox.push.apple.com/3/device/'), 'тестовые сборки — песочница Apple');
    // канал уведомлений: iOS-устройство клиента получает текст
    pn_setting_set('apns_sandbox', 0); $GLOBALS['PN_HTTP_LOG'] = [];
    pn_db()->prepare("insert into devices(client_id, platform, token) values (?, 'ios', ?)")->execute([$c, PN_AP_TOKEN]);
    $id = notify($c, 'doc', 'Новый документ по сделке', 'Смета на ремонт', '/kabinet/sdelka/1/', 1_000_000);
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 1);
    pn_eq(json_decode($GLOBALS['PN_HTTP_LOG'][0]['body'], true)['aps']['alert'], ['title' => 'Новый документ по сделке', 'body' => 'Смета на ремонт']);
    pn_eq((int) pn_db()->query("select sent_push from notifications where id = $id")->fetchColumn(), 1);
});
pn_t('APNs: ответ 410 → устройство удалено', function () {
    $c = pn_ap_fixture();
    $add = fn(string $t) => pn_db()->prepare("insert into devices(client_id, platform, token) values (?, 'ios', ?)")->execute([$c, $t]);
    $add($t1 = str_repeat('1', 64)); $add($t2 = str_repeat('2', 64)); $add($t3 = str_repeat('3', 64));
    $GLOBALS['PN_HTTP_CODE'] = 410; $GLOBALS['PN_HTTP_BODY'] = '{"reason":"Unregistered"}';
    pn_eq(apns_send($t1, 'a', 'b', '/kabinet/'), 410);
    $GLOBALS['PN_HTTP_CODE'] = 400; $GLOBALS['PN_HTTP_BODY'] = '{"reason":"BadDeviceToken"}'; apns_send($t2, 'a', 'b', '/kabinet/');
    $GLOBALS['PN_HTTP_CODE'] = 500; $GLOBALS['PN_HTTP_BODY'] = '{"reason":"InternalServerError"}'; apns_send($t3, 'a', 'b', '/kabinet/');
    pn_eq(pn_db()->query('select token from devices')->fetchAll(PDO::FETCH_COLUMN), [$t3], '410 и неверный токен — удалены, сбой Apple — остаётся');
    pn_eq(pn_push_client($c, ['title' => 'a', 'body' => 'b', 'link' => '/kabinet/']), 0, 'сбой — повтор по cron');
    pn_setting_set('apns_p8', '');
    $GLOBALS['PN_HTTP_LOG'] = [];
    pn_eq(pn_push_client($c, ['title' => 'a', 'body' => 'b', 'link' => '/kabinet/']), 2, 'APNs не настроен — канала нет');
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 0);
});
