<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Гость не спрашивает кабинет: скрипты сайта (kbsync.js, lead.js) зовут api/me/me только при метке pn_in=1.
// Метка видна JS (без HttpOnly) и ничего не значит для сервера — вход по-прежнему только по pn_client.
function pn_lm_reset(): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
}

pn_t('метка входа: ставится при входе (видна JS), снимается при выходе; сессия — по-прежнему HttpOnly', function () {
    pn_lm_reset();
    $c = ClientAuth::findOrCreate('+79001110077');
    ClientAuth::issueSession((int) $c['id']);
    $ck = $GLOBALS['PN_COOKIES'];
    pn_eq([$ck['pn_in']['value'] ?? null, $ck['pn_in']['httponly'] ?? null], ['1', false], 'метка pn_in=1 без HttpOnly');
    pn_ok(($ck['pn_in']['maxAge'] ?? 0) === ($ck['pn_client']['maxAge'] ?? -1), 'живёт столько же, сколько сессия');
    pn_eq($ck['pn_client']['httponly'] ?? null, true, 'сама сессия недоступна JS');
    $_COOKIE['pn_in'] = '1';
    ClientAuth::logout();
    pn_ok(($GLOBALS['PN_COOKIES']['pn_in']['maxAge'] ?? 0) < 0, 'выход снимает метку');
});
pn_t('метка входа: старая сессия без метки получает её; недействительная сессия метку снимает', function () {
    pn_lm_reset();
    $c = ClientAuth::findOrCreate('+79001110078');
    $tok = ClientAuth::issueSession((int) $c['id']);
    $GLOBALS['PN_COOKIES'] = []; $_COOKIE = ['pn_client' => $tok]; ClientAuth::reset();
    pn_ok(ClientAuth::current() !== null);
    pn_eq($GLOBALS['PN_COOKIES']['pn_in']['value'] ?? null, '1', 'вошедшему без метки — метка');
    $GLOBALS['PN_COOKIES'] = []; $_COOKIE = ['pn_client' => $tok, 'pn_in' => '1']; ClientAuth::reset();
    ClientAuth::current();
    pn_ok(!isset($GLOBALS['PN_COOKIES']['pn_in']), 'метка есть — cookie не переписывается на каждом запросе');
    $GLOBALS['PN_COOKIES'] = []; $_COOKIE = ['pn_client' => 'chuzhoy-token', 'pn_in' => '1']; ClientAuth::reset();
    pn_ok(ClientAuth::current() === null);
    pn_ok(($GLOBALS['PN_COOKIES']['pn_in']['maxAge'] ?? 0) < 0, 'сессии нет — метка снята');
    $GLOBALS['PN_COOKIES'] = []; $_COOKIE = ['pn_in' => '1']; ClientAuth::reset();
    ClientAuth::current();
    pn_ok(($GLOBALS['PN_COOKIES']['pn_in']['maxAge'] ?? 0) < 0, 'метка без сессии — снята');
});
pn_t('скрипты сайта не спрашивают api/me/me без метки входа', function () {
    foreach (['kbsync.js', 'lead.js'] as $f) {
        $js = file_get_contents(__DIR__ . '/../public/assets/js/' . $f);
        $at = strpos($js, "fetch('api/me/me'");
        pn_ok($at !== false, "$f: запрос есть");
        $guard = strrpos(substr($js, 0, $at), 'pn_in=1');
        pn_ok($guard !== false && $at - $guard < 400, "$f: перед запросом проверка метки pn_in=1");
    }
});
