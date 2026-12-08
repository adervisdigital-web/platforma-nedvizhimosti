<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Каркас кабинета: маршруты, вход, заголовки, API /api/me (задача 3 плана 2026-12-02).
function pn_kb_fixture(bool $login = false): ?int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; unset($_SERVER['HTTP_X_CSRF']);
    foreach (['tg_token' => 'T', 'tg_bot_name' => 'platforma_bot'] as $k => $v) pn_setting_set($k, $v);
    if (!$login) return null;
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    return $id;
}
function pn_kb_json(array $r): array { return json_decode($r[2], true) ?: []; }

pn_t('/kabinet → 301 /kabinet/', function () {
    pn_kb_fixture();
    $r = pn_route('GET', '/kabinet');
    pn_eq([$r[0], $r[1]['Location']], [301, '/kabinet/']);
});
pn_t('без входа: Главная и Избранное — гостевые (приложение), остальное → 302 на вход с next', function () {
    pn_kb_fixture();
    pn_eq(pn_route('GET', '/kabinet/')[0], 200);
    pn_eq(pn_route('GET', '/kabinet/izbrannoe/')[0], 200);
    $r = pn_route('GET', '/kabinet/profil/');
    pn_eq([$r[0], $r[1]['Location']], [302, '/kabinet/vhod/?next=%2Fkabinet%2Fprofil%2F']);
});
pn_t('вход: 200, поле телефона inputmode=tel, без встроенных скриптов', function () {
    pn_kb_fixture();
    [$code, $h, $html] = pn_route('GET', '/kabinet/vhod/');
    pn_eq($code, 200);
    pn_ok(str_contains($html, 'name="phone"') && str_contains($html, 'inputmode="tel"'), 'поле телефона');
    pn_ok(str_contains($html, 'name="consent"'), 'галочка согласия');
    pn_ok(str_contains($html, 'href="/privacy/"'), 'ссылка на политику');
    pn_eq(preg_match('~<script(?![^>]*\bsrc=)(?![^>]*type="speculationrules")~i', $html), 0, 'встроенных скриптов нет (CSP)');
    pn_ok(str_contains($html, '/assets/js/kabinet.js'), 'скрипт кабинета');
    pn_ok(str_contains($html, 'noindex'), 'noindex');
    pn_kb_fixture(true);
    pn_eq(pn_route('GET', '/kabinet/vhod/')[1]['Location'] ?? '', '/kabinet/', 'уже вошёл — сразу в кабинет');
});
pn_t('после входа: главная 200, нижнее меню, номер замаскирован', function () {
    pn_kb_fixture(true);
    [$code, , $html] = pn_route('GET', '/kabinet/');
    pn_eq($code, 200);
    pn_ok(str_contains($html, '<nav class="wt" id="tabbar"'), 'нижнее меню телефона — общее с сайтом (2026-12-03)');
    pn_ok(str_contains($html, '+7 912 •••-••-89'), 'номер замаскирован');
    pn_ok(!str_contains($html, '+79123456789') && !str_contains($html, '912 345'), 'полного номера клиента на странице нет');
    pn_ok(str_contains($html, 'data-csrf="' . ClientAuth::csrf() . '"'), 'CSRF для скриптов');
    pn_eq(pn_route('GET', '/kabinet/net-takoy/')[0], 404);
});
pn_t('API без входа → 401 {"ok":false,"error":"auth"}', function () {
    pn_kb_fixture();
    $r = pn_route('GET', '/api/me/me');
    pn_eq($r[0], 401); pn_eq(pn_kb_json($r), ['ok' => false, 'error' => 'auth']);
    pn_ok(str_contains($r[1]['Content-Type'], 'json'));
});
pn_t('API POST без X-CSRF → 403', function () {
    pn_kb_fixture(true);
    $r = pn_route('POST', '/api/me/logout', []);
    pn_eq($r[0], 403); pn_eq(pn_kb_json($r)['error'], 'csrf');
    pn_eq((int) pn_db()->query('select count(*) from client_sessions')->fetchColumn(), 1, 'сессия цела');
});
pn_t('API me: имя, замаскированный номер, csrf', function () {
    pn_kb_fixture(true);
    $j = pn_kb_json(pn_route('GET', '/api/me/me'));
    pn_eq([$j['ok'], $j['phone_masked'], $j['csrf']], [true, '+7 912 •••-••-89', ClientAuth::csrf()]);
});
pn_t('API входа: start → ссылка, status → pending, ошибки с текстом', function () {
    pn_kb_fixture(); $_SERVER['HTTP_X_CSRF'] = '';                                // страница входа шлёт заголовок X-CSRF (пусть пустой)
    $j = pn_kb_json(pn_route('POST', '/api/me/login/start', ['phone' => '+7 965 500-29-18', 'consent' => '1']));
    pn_eq($j['ok'], true); pn_ok(str_starts_with($j['link'], 'https://t.me/platforma_bot?start='), 'ссылка');
    pn_eq(pn_kb_json(pn_route('GET', '/api/me/login/status?t=' . $j['token']))['state'], 'pending');
    $e = pn_route('POST', '/api/me/login/start', ['phone' => '123', 'consent' => '1']);
    pn_eq($e[0], 400); pn_eq(pn_kb_json($e)['error'], 'phone'); pn_ok(pn_kb_json($e)['message'] !== '', 'текст ошибки');
    pn_eq(pn_kb_json(pn_route('POST', '/api/me/login/code', ['phone' => '+7 965 500-29-18', 'code' => '12', 'consent' => '1']))['error'], 'code');
});
// Аудит 2026-12-04, S9: вход с чужого сайта (форма → наш /api/me/login/code с номером и кодом злоумышленника) не проходит:
// нужен заголовок X-CSRF, а его чужая страница без разрешения CORS не поставит. Иначе посетитель «вошёл» бы в чужой кабинет.
pn_t('API входа: без заголовка X-CSRF (обычная форма с чужого сайта) — 403', function () {
    pn_kb_fixture(); unset($_SERVER['HTTP_X_CSRF']);
    foreach (['start', 'send-code', 'code'] as $p) {
        $r = pn_route('POST', '/api/me/login/' . $p, ['phone' => '+7 965 500-29-18', 'code' => '123456', 'consent' => '1']);
        pn_eq([$r[0], pn_kb_json($r)['error']], [403, 'csrf'], $p);
    }
    pn_eq(pn_route('GET', '/api/me/login/status?t=x')[0], 200, 'опрос статуса (GET) — без заголовка');
    $_SERVER['HTTP_X_CSRF'] = '';
    pn_eq(pn_route('POST', '/api/me/login/start', ['phone' => '+7 965 500-29-18', 'consent' => '1'])[0], 200, 'с заголовком — как раньше');
    unset($_SERVER['HTTP_X_CSRF']);
});
pn_t('заголовки кабинета: CSP script-src self, no-store, noindex', function () {
    foreach (['/kabinet/', '/kabinet/vhod/', '/api/me/me'] as $p) {
        $h = pn_security_headers($p, true);
        pn_ok(str_contains($h['Content-Security-Policy'] ?? '', "script-src 'self'"), "CSP $p");
        pn_eq($h['Cache-Control'] ?? '', 'no-store', "no-store $p");
        pn_ok(str_contains($h['X-Robots-Tag'] ?? '', 'noindex'), "noindex $p");
        pn_eq($h['X-Frame-Options'], 'DENY', "рамки $p");
    }
    $site = pn_security_headers('/kvartiry/', true); pn_ok(!str_contains($site['Content-Security-Policy'], 'default-src') && !isset($site['Cache-Control']), 'сайт: без default-src (тайлы карты, фото) и кэшируется — строгая политика только у кабинета');
});
pn_t('выход: POST logout с CSRF → сессий 0, cookie очищена', function () {
    pn_kb_fixture(true);
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    $r = pn_route('POST', '/api/me/logout', []);
    pn_eq([$r[0], pn_kb_json($r)['ok']], [200, true]);
    pn_eq((int) pn_db()->query('select count(*) from client_sessions')->fetchColumn(), 0);
    pn_ok($GLOBALS['PN_COOKIES']['pn_client']['maxAge'] < 0, 'cookie очищена');
    unset($_SERVER['HTTP_X_CSRF']);
});
pn_t('шапка и подвал рабочего сайта ведут в кабинет kabinet/', function () {
    pn_kb_fixture();
    $html = pn_route('GET', '/')[2];
    pn_ok(str_contains($html, 'href="kabinet/"'), 'ссылка на настоящий кабинет');
    pn_ok(!str_contains($html, 'href="kabinet.html"'), 'на рабочем сайте нет ссылок на демо');
});
