<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Клиенты личного кабинета и их сессии (задача 1 плана 2026-12-02).
function pn_client_fixture(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
    return (int) ClientAuth::findOrCreate('+79655002918')['id'];
}
function pn_client_enter(string $token): ?array { $_COOKIE['pn_client'] = $token; ClientAuth::reset(); return ClientAuth::current(); }

pn_t('клиент: один на номер', function () {
    pn_test_db();
    $a = ClientAuth::findOrCreate('+79655002918'); $b = ClientAuth::findOrCreate('+79655002918');
    pn_eq($a['id'], $b['id']);
    pn_eq((int) pn_db()->query('select count(*) from clients')->fetchColumn(), 1);
    pn_eq($a['phone'], '+79655002918');
});
pn_t('сессия: токен в cookie, в базе только sha256', function () {
    $id = pn_client_fixture();
    $t = ClientAuth::issueSession($id, 'test');
    pn_eq(strlen($t), 43, 'base64url от 32 байт');
    pn_eq($GLOBALS['PN_COOKIES']['pn_client']['value'], $t);
    pn_eq($GLOBALS['PN_COOKIES']['pn_client']['maxAge'], 90 * 86400);
    pn_eq(pn_db()->query('select token_hash from client_sessions')->fetchColumn(), hash('sha256', $t));
    pn_eq(pn_client_enter($t)['id'], $id);
    pn_eq(pn_client_enter('чужой')['id'] ?? null, null, 'неизвестный токен');
});
pn_t('сессия: 90 дней с последнего визита', function () {
    $id = pn_client_fixture();
    $t = ClientAuth::issueSession($id);
    $GLOBALS['PN_NOW'] += 89 * 86400; pn_eq(pn_client_enter($t)['id'] ?? null, $id, 'через 89 дней — вход есть');
    $GLOBALS['PN_NOW'] += 89 * 86400; pn_eq(pn_client_enter($t)['id'] ?? null, $id, 'визит продлил срок');
    $GLOBALS['PN_NOW'] += 91 * 86400; pn_eq(pn_client_enter($t), null, '91 день без визитов');
});
pn_t('выход: текущий и на всех устройствах', function () {
    $id = pn_client_fixture();
    $t1 = ClientAuth::issueSession($id, 'телефон'); $t2 = ClientAuth::issueSession($id, 'ноутбук');
    pn_client_enter($t1); ClientAuth::logout();
    pn_eq(pn_client_enter($t1), null, 'текущая сессия закрыта');
    pn_eq(pn_client_enter($t2)['id'] ?? null, $id, 'вторая жива');
    pn_ok($GLOBALS['PN_COOKIES']['pn_client']['maxAge'] < 0, 'cookie удалена');
    ClientAuth::issueSession($id, 'планшет'); pn_client_enter($t2); ClientAuth::logout(true);
    pn_eq((int) pn_db()->query('select count(*) from client_sessions')->fetchColumn(), 0);
});
pn_t('удалённый клиент не входит', function () {
    $id = pn_client_fixture();
    $t = ClientAuth::issueSession($id);
    pn_db()->prepare('update clients set deleted_at = ? where id = ?')->execute(['2026-12-02 10:00:00', $id]);
    pn_eq(pn_client_enter($t), null);
});
pn_t('CSRF кабинета привязан к сессии', function () {
    $id = pn_client_fixture();
    $t1 = ClientAuth::issueSession($id); $t2 = ClientAuth::issueSession($id);
    pn_client_enter($t1); $c1 = ClientAuth::csrf();
    pn_eq(strlen($c1), 32); pn_eq(ClientAuth::checkCsrf($c1), true); pn_eq(ClientAuth::checkCsrf('x'), false); pn_eq(ClientAuth::checkCsrf(null), false);
    pn_client_enter($t2); pn_eq(ClientAuth::checkCsrf($c1), false, 'токен другой сессии');
    pn_client_enter(''); pn_eq(ClientAuth::csrf(), ''); pn_eq(ClientAuth::checkCsrf(''), false, 'без входа');
});
pn_t('requirePage без входа → 302 с next', function () {
    pn_client_fixture();
    try { ClientAuth::requirePage('/kabinet/'); pn_ok(false, 'должно быть исключение'); }
    catch (PnHttp $e) { pn_eq($e->status, 302); pn_eq($e->headers['Location'], '/kabinet/vhod/?next=%2Fkabinet%2F'); }
});
pn_t('секрет приложения и настройки: создаётся один раз, хранится как JSON', function () {
    pn_test_db();
    $s = pn_app_secret(); pn_eq(strlen($s), 64); pn_eq(pn_app_secret(), $s, 'второй вызов — тот же');
    pn_eq(pn_hmac('x'), hash_hmac('sha256', 'x', $s));
    pn_setting_set('tg_bot_name', 'platforma_bot'); pn_eq(pn_setting_get('tg_bot_name'), 'platforma_bot');
    pn_eq(Repo::settingsAll()['tg_bot_name'], 'platforma_bot', 'читается обычным путём');
    pn_eq(pn_setting_get('нет такой'), null);
    pn_ok(!array_key_exists('app_secret', Repo::settings()), 'секрет не уходит в публичные настройки');
});
