<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
// Аудит 2026-12-04, S11a/S11c. IP посетителя за прокси хостинга: если сайт видит только адрес прокси, все посетители для него —
// один человек (лимит «5 заявок в час с IP» стал бы лимитом на весь сайт). Заголовкам прокси верим, только когда запрос
// пришёл от него самого (локальный/частный адрес или адрес сервера); прямой публичный адрес — как есть, заголовки не смотрим.

pn_t('IP: напрямую — REMOTE_ADDR, заголовки от посетителя не принимаются', function () {
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '95.1.2.3', 'HTTP_X_REAL_IP' => '1.1.1.1', 'HTTP_X_FORWARDED_FOR' => '2.2.2.2']), '95.1.2.3');
    pn_eq(pn_ip_from([]), 'cli');
});
pn_t('IP: за прокси хостинга — последний адрес X-Forwarded-For (его дописал прокси), без него — X-Real-IP', function () {
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '95.1.2.4']), '95.1.2.4');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 95.1.2.5']), '95.1.2.5', 'первый адрес мог подставить посетитель');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '10.0.0.7', 'HTTP_X_REAL_IP' => '95.1.2.6']), '95.1.2.6', 'частная сеть хостинга');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '::1', 'HTTP_X_REAL_IP' => '2a00:1450::1']), '2a00:1450::1', 'IPv6');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '31.31.196.134', 'SERVER_ADDR' => '31.31.196.134', 'HTTP_X_REAL_IP' => '95.1.2.7']), '95.1.2.7', 'прокси на том же сервере');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => 'мусор']), '127.0.0.1', 'не адрес — остаётся прокси');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '127.0.0.1']), '127.0.0.1', 'прокси без заголовков');
});
pn_t('IP: pn_ip() — по $_SERVER; «Обзор» админки показывает, видит ли сайт настоящий адрес', function () {
    $keep = $_SERVER;
    try {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_X_REAL_IP'] = '95.1.2.8';
        pn_eq(pn_ip(), '95.1.2.8');
        [$row] = pn_admin_ip_check($_SERVER);
        pn_ok($row[1] && str_contains($row[0], '95.1.2.8'), 'через прокси, адрес есть: ' . $row[0]);
        unset($_SERVER['HTTP_X_REAL_IP']);
        [$row] = pn_admin_ip_check($_SERVER);
        pn_ok(!$row[1] && str_contains($row[2], 'прокси'), 'только адрес прокси — предупреждение: ' . $row[2]);
        [$row] = pn_admin_ip_check(['REMOTE_ADDR' => '95.1.2.9']);
        pn_ok($row[1] && str_contains($row[0], '95.1.2.9'), 'напрямую');
        pn_eq(pn_admin_ip_check([]), [], 'в консоли — строки нет');
    } finally { $_SERVER = $keep; }
});

// S11c: 5 ошибок на логин блокировали его для всех — посторонний мог не пускать менеджера в админку. Теперь: 5 ошибок на пару
// «логин + IP», 10 — с одного IP по любым логинам, 50 — на логин со всех адресов (перебор с многих адресов).
pn_t('админка: чужие попытки с другого IP не блокируют вход; с одного IP — 10 ошибок по любым логинам; 50 на логин — со всех', function () {
    pn_auth_fixture(); $keep = $_SERVER['REMOTE_ADDR'] ?? null; $GLOBALS['PN_NOW'] = 5_000_000;
    try {
        $_SERVER['REMOTE_ADDR'] = '6.6.6.6';
        for ($i = 0; $i < 5; $i++) pn_eq(Auth::login('mgr', 'не тот'), false);
        pn_eq(Auth::login('mgr', 'пароль-менеджера'), false, 'с этого IP — блок');
        pn_eq(Auth::lastError(), 'Слишком много попыток, попробуйте через 15 минут');
        $_SERVER['REMOTE_ADDR'] = '95.1.1.1';
        pn_eq(Auth::login('mgr', 'пароль-менеджера'), true, 'менеджер со своего IP входит');
        Auth::logout();
        $_SERVER['REMOTE_ADDR'] = '6.6.6.6';
        for ($i = 0; $i < 5; $i++) Auth::login('boss', 'не тот-' . $i);
        pn_eq(Auth::login('nobody', 'x'), false); pn_eq(Auth::lastError(), 'Слишком много попыток, попробуйте через 15 минут', '10 ошибок с IP — блок по любым логинам');
        for ($i = 0; $i < 50; $i++) { $_SERVER['REMOTE_ADDR'] = '7.7.' . intdiv($i, 4) . '.' . $i; Auth::login('boss', 'перебор'); }
        $_SERVER['REMOTE_ADDR'] = '7.7.0.1';
        pn_eq(Auth::login('boss', 'Верный-пароль-1'), false, '50 ошибок на логин со всех адресов — блок для адресов, с которых ошибались');
        $_SERVER['REMOTE_ADDR'] = '95.1.1.2';
        pn_eq(Auth::login('boss', 'Верный-пароль-1'), true, 'чистый адрес — входит (проверка 04.12 №4)'); Auth::logout();
        $_SERVER['REMOTE_ADDR'] = '7.7.0.1'; $GLOBALS['PN_NOW'] += 15 * 60 + 1;
        pn_eq(Auth::login('boss', 'Верный-пароль-1'), true, 'через 15 минут — можно');
    } finally { if ($keep === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $keep; unset($GLOBALS['PN_NOW']); }
});
pn_t('админка: в журнале попыток IP — только хешем, строки старше суток удаляются', function () {
    pn_auth_fixture(); $keep = $_SERVER['REMOTE_ADDR'] ?? null; $GLOBALS['PN_NOW'] = 6_000_000;
    try {
        $_SERVER['REMOTE_ADDR'] = '95.4.4.4';
        Auth::login('mgr', 'не тот');
        $keys = pn_db()->query('select key from login_attempts')->fetchAll(PDO::FETCH_COLUMN);
        pn_ok($keys && !array_filter($keys, fn($k) => str_contains($k, '95.4.4.4')), 'IP открытым текстом нет: ' . implode(', ', $keys));
        $GLOBALS['PN_NOW'] += 86400 + 1; $_SERVER['REMOTE_ADDR'] = '95.4.4.5';
        Auth::login('boss', 'не тот');
        pn_eq((int) pn_db()->query('select count(*) from login_attempts where at < ' . ($GLOBALS['PN_NOW'] - 86400))->fetchColumn(), 0, 'старые удалены');
    } finally { if ($keep === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $keep; unset($GLOBALS['PN_NOW']); }
});
pn_t('«Обзор»: локальный запуск (localhost) — без ложного предупреждения про прокси', function () {
    [$row] = pn_admin_ip_check(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => '127.0.0.1:8098']);
    pn_ok($row[1], 'локально — ок');
    [$row] = pn_admin_ip_check(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'xn--80aa5afjdkos.com']);
    pn_ok(!$row[1], 'на домене без заголовка — предупреждение');
});
pn_t('«Обзор» админки: строка про IP посетителей выводится', function () {
    pn_auth_fixture(); $keep = $_SERVER;
    try {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_X_REAL_IP'] = '95.3.3.3'; $_SERVER['HTTP_HOST'] = 'xn--80aa5afjdkos.com';
        pn_eq(Auth::login('boss', 'Верный-пароль-1'), true);
        $h = pn_route('GET', '/admin/overview')[2];
        pn_ok(str_contains($h, 'Сайт видит настоящий IP посетителей (ваш — 95.3.3.3)'), 'строка в «Перед запуском»');
    } finally { $_SERVER = $keep; }
});
// Reg.ru (проверено по конфигурации nginx 04.12): прокси дописывает адрес в X-Forwarded-For ($proxy_add_x_forwarded_for),
// а X-Real-IP не ставит — значит, X-Real-IP мог прислать сам посетитель. Главный — последний адрес X-Forwarded-For.
pn_t('IP: есть и X-Forwarded-For, и X-Real-IP — верим X-Forwarded-For (его дописал прокси), X-Real-IP — только без него', function () {
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '6.6.6.6', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 95.1.2.10']), '95.1.2.10');
    pn_eq(pn_ip_from(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '95.1.2.11']), '95.1.2.11', 'без X-Forwarded-For');
});
