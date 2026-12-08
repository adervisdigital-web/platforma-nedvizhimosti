<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';   // pn_auth_fixture(): boss (admin) / mgr
// 05.12, план улучшений №13: вход в админку с одноразовым кодом из приложения-аутентификатора (TOTP, RFC 6238) — вторым шагом после пароля,
// включает каждый сам в «Пароль и вход» (QR-код), сбрасывает администратор в «Менеджерах» или командой user:totp-off.
const PN_TOTP_RFC = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';   // «12345678901234567890» в base32 — секрет из примеров RFC 6238
function pn_totp_on(string $login, string $secret = PN_TOTP_RFC): void { pn_db()->prepare('update users set totp_secret = ?, totp_last = 0 where login = ?')->execute([$secret, $login]); }

pn_t('TOTP: коды из примеров RFC 6238 (SHA-1, 30 с, 6 цифр), base32 туда и обратно', function () {
    pn_eq(pn_base32_encode('12345678901234567890'), PN_TOTP_RFC);
    pn_eq(pn_base32_decode(strtolower(PN_TOTP_RFC) . ' '), '12345678901234567890', 'регистр и пробелы не мешают');
    pn_eq([pn_totp_code(PN_TOTP_RFC, intdiv(59, 30)), pn_totp_code(PN_TOTP_RFC, intdiv(1111111109, 30)), pn_totp_code(PN_TOTP_RFC, intdiv(1234567890, 30))],
        ['287082', '081804', '005924']);
    $s = pn_totp_secret(); pn_eq(strlen($s), 32); pn_ok(preg_match('~^[A-Z2-7]{32}$~', $s) === 1, $s);
    pn_ok(str_starts_with(pn_totp_uri('artem', $s), 'otpauth://totp/') && str_contains(pn_totp_uri('artem', $s), 'secret=' . $s), 'ссылка для приложения');
});

pn_t('TOTP: пароль верный → нужен код; верный код (и соседний шаг) впускает, тот же код второй раз — нет', function () {
    pn_auth_fixture(); pn_totp_on('boss'); $GLOBALS['PN_NOW'] = 1_800_000_000; $step = intdiv(1_800_000_000, 30);
    pn_eq(Auth::login('boss', 'Верный-пароль-1'), false);
    pn_ok(Auth::needCode(), 'второй шаг'); pn_eq(Auth::user(), null, 'до кода — не вошёл');
    pn_eq(Auth::loginCode('000000' === pn_totp_code(PN_TOTP_RFC, $step) ? '111111' : '000000'), false);
    pn_eq(Auth::lastError(), 'Неверный код');
    pn_eq(Auth::loginCode(pn_totp_code(PN_TOTP_RFC, $step - 1)), true, 'код прошлого шага (часы телефона отстают)');
    pn_eq(Auth::user()['login'], 'boss');
    Auth::logout(); Auth::login('boss', 'Верный-пароль-1');
    pn_eq(Auth::loginCode(pn_totp_code(PN_TOTP_RFC, $step - 1)), false, 'тот же код повторно');
    pn_eq(Auth::loginCode(pn_totp_code(PN_TOTP_RFC, $step)), true, 'следующий код');
    Auth::logout(); pn_eq(Auth::loginCode(pn_totp_code(PN_TOTP_RFC, $step + 1)), false, 'код без пароля не впускает');
    Auth::logout(); pn_eq(Auth::login('mgr', 'пароль-менеджера'), true, 'без TOTP — вход как раньше');
});

pn_t('TOTP: 5 неверных кодов — пароль заново и 15 минут ожидания; второй шаг живёт 5 минут', function () {
    pn_auth_fixture(); pn_totp_on('boss'); $GLOBALS['PN_NOW'] = 1_800_000_000; $good = pn_totp_code(PN_TOTP_RFC, intdiv(1_800_000_000, 30));
    Auth::login('boss', 'Верный-пароль-1');
    for ($i = 0; $i < 5; $i++) pn_eq(Auth::loginCode($good === '123456' ? '654321' : '123456'), false);
    pn_eq(Auth::needCode(), false, 'второй шаг сброшен');
    pn_eq(Auth::login('boss', 'Верный-пароль-1'), false); pn_eq(Auth::lastError(), 'Слишком много попыток, попробуйте через 15 минут');
    pn_auth_fixture(); pn_totp_on('boss'); $GLOBALS['PN_NOW'] = 1_800_000_000;
    Auth::login('boss', 'Верный-пароль-1'); $GLOBALS['PN_NOW'] += 301;
    pn_eq(Auth::loginCode(pn_totp_code(PN_TOTP_RFC, intdiv($GLOBALS['PN_NOW'], 30))), false, 'через 5 минут — заново');
    pn_eq(Auth::lastError(), 'Время вышло — введите пароль ещё раз');
});

// Проверка 06.12: пароль знают — открывают много вторых шагов параллельно и в каждом пробуют код. Попытка списывается до сравнения:
// больше 5 сравнений за 15 минут не будет, сколько бы сессий ни открыли.
pn_t('TOTP: много вторых шагов после одного пароля — не больше 5 попыток кода на всех', function () {
    pn_auth_fixture(); pn_totp_on('boss'); $GLOBALS['PN_NOW'] = 1_800_000_000; $good = pn_totp_code(PN_TOTP_RFC, intdiv(1_800_000_000, 30));
    $bad = $good === '123456' ? '654321' : '123456';
    $pres = [];
    for ($i = 0; $i < 8; $i++) { Auth::logout(); Auth::login('boss', 'Верный-пароль-1'); $pres[] = $_SESSION; }
    for ($i = 0; $i < 5; $i++) { $_SESSION = $pres[$i]; pn_eq(Auth::loginCode($bad), false); }
    $_SESSION = $pres[5]; pn_eq(Auth::loginCode($good), false, 'шестая попытка из другой сессии — даже верный код не принимается');
    pn_eq(Auth::lastError(), 'Слишком много попыток, попробуйте через 15 минут');
    pn_eq(Auth::user(), null);
    $GLOBALS['PN_NOW'] += 15 * 60 + 1; $good2 = pn_totp_code(PN_TOTP_RFC, intdiv($GLOBALS['PN_NOW'], 30));
    Auth::logout(); Auth::login('boss', 'Верный-пароль-1');
    pn_eq(Auth::loginCode($good2), true, 'через 15 минут верный код впускает: отклонённые попытки ожидание не продлевают');
});
pn_t('TOTP: пароль сбросили, пока ждали код, — второй шаг недействителен', function () {
    pn_auth_fixture(); pn_totp_on('boss'); $GLOBALS['PN_NOW'] = 1_800_000_000; $good = pn_totp_code(PN_TOTP_RFC, intdiv(1_800_000_000, 30));
    Auth::login('boss', 'Верный-пароль-1'); pn_ok(Auth::needCode());
    pn_db()->prepare('update users set password_hash = ? where login = ?')->execute([password_hash('Новый-пароль-77', PASSWORD_DEFAULT), 'boss']);
    pn_eq(Auth::loginCode($good), false, 'старый второй шаг после сброса пароля'); pn_eq(Auth::user(), null);
    pn_auth_fixture(); pn_totp_on('boss'); Auth::login('boss', 'Верный-пароль-1');
    pn_totp_on('boss', pn_totp_secret());                                   // код сбросили и включили заново
    pn_eq(Auth::loginCode($good), false, 'старый второй шаг после смены секрета');
});

pn_t('TOTP: форма входа — после пароля поле кода, код → в админку', function () {
    pn_auth_fixture(); pn_totp_on('boss'); $GLOBALS['PN_NOW'] = time();
    [$c, , $h] = pn_route('POST', '/admin/login', ['login' => 'boss', 'password' => 'Верный-пароль-1', '_csrf' => csrf_token()]);
    pn_eq($c, 200); pn_ok(str_contains($h, 'Код из приложения') && str_contains($h, 'name="code"') && str_contains($h, 'autocomplete="one-time-code"'), 'поле кода');
    pn_ok(!str_contains($h, 'name="password"'), 'пароль второй раз не спрашиваем');
    [$c, $hd] = pn_route('POST', '/admin/login', ['code' => pn_totp_code(PN_TOTP_RFC, intdiv(time(), 30)), '_csrf' => csrf_token()]);
    pn_eq([$c, $hd['Location'] ?? ''], [302, '/admin/']);
});

pn_t('TOTP: включить у себя — QR и ключ, подтверждение кодом; другие сессии выходят, эта остаётся; выключить — кодом', function () {
    pn_auth_fixture(); $GLOBALS['PN_NOW'] = time(); Auth::login('boss', 'Верный-пароль-1');
    $h = pn_route('GET', '/admin/password')[2];
    pn_ok(str_contains($h, 'Код из приложения при входе') && str_contains($h, 'Включить'), 'блок в «Пароль и вход»');
    $h = pn_route('POST', '/admin/password', ['do' => 'totp_start', '_csrf' => csrf_token()])[2];
    pn_ok(str_contains($h, '<svg') && str_contains($h, 'class="cp-qr"'), 'QR-код');
    $sec = $_SESSION['totp_new'] ?? ''; pn_ok(preg_match('~^[A-Z2-7]{32}$~', $sec) === 1, 'секрет ждёт подтверждения');
    pn_ok(str_contains($h, trim(chunk_split($sec, 4, ' '))), 'ключ для ручного ввода');
    pn_route('POST', '/admin/password', ['do' => 'totp_on', 'code' => '000000' === pn_totp_code($sec, intdiv($GLOBALS['PN_NOW'], 30)) ? '111111' : '000000', '_csrf' => csrf_token()]);
    pn_eq(pn_db()->query("select totp_secret from users where login = 'boss'")->fetchColumn(), null, 'неверный код — не включён');
    $other = $_SESSION;                                                     // «другая» сессия того же пользователя
    pn_route('POST', '/admin/password', ['do' => 'totp_on', 'code' => pn_totp_code($sec, intdiv($GLOBALS['PN_NOW'], 30)), '_csrf' => csrf_token()]);
    pn_eq(pn_db()->query("select totp_secret from users where login = 'boss'")->fetchColumn(), $sec, 'включён');
    pn_ok(Auth::user() !== null, 'эта сессия осталась');
    $mine = $_SESSION; $_SESSION = $other; pn_eq(Auth::user(), null, 'другие сессии — выход'); $_SESSION = $mine;
    pn_eq((string) pn_db()->query("select action from audit order by id desc limit 1")->fetchColumn(), 'totp_on');
    pn_route('POST', '/admin/password', ['do' => 'totp_off', 'code' => '000000' === pn_totp_code($sec, intdiv($GLOBALS['PN_NOW'], 30) + 1) ? '111111' : '000000', '_csrf' => csrf_token()]);
    pn_eq(pn_db()->query("select totp_secret from users where login = 'boss'")->fetchColumn(), $sec, 'выключить без верного кода нельзя');
    pn_route('POST', '/admin/password', ['do' => 'totp_off', 'code' => pn_totp_code($sec, intdiv($GLOBALS['PN_NOW'], 30) + 1), '_csrf' => csrf_token()]);
    pn_eq(pn_db()->query("select totp_secret from users where login = 'boss'")->fetchColumn(), null, 'выключен');
});

pn_t('TOTP: администратор сбрасывает код менеджеру (потерял телефон); команда user:totp-off', function () {
    pn_auth_fixture(); pn_totp_on('mgr'); pn_totp_on('boss');
    $GLOBALS['PN_NOW'] = 1_800_000_000; Auth::login('boss', 'Верный-пароль-1'); Auth::loginCode(pn_totp_code(PN_TOTP_RFC, intdiv(1_800_000_000, 30)));
    $mid = (int) pn_db()->query("select id from users where login = 'mgr'")->fetchColumn();
    pn_ok(str_contains(pn_route('GET', '/admin/users')[2], 'код из приложения'), 'в списке видно, у кого включено');
    pn_route('POST', '/admin/users', ['do' => 'totp_reset', 'id' => $mid, '_csrf' => csrf_token()]);
    pn_eq(pn_db()->query("select totp_secret from users where id = $mid")->fetchColumn(), null);
    pn_eq((string) pn_db()->query("select action from audit order by id desc limit 1")->fetchColumn(), 'totp_reset');
    pn_eq(pn_user_totp_off('boss'), true); pn_eq(pn_db()->query("select totp_secret from users where login = 'boss'")->fetchColumn(), null);
    pn_eq(pn_user_totp_off('нет-такого'), false);
});

pn_t('QR-код: размер по версии, три поисковых узора, тихая зона в SVG', function () {
    $uri = pn_totp_uri('artem', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567');
    $m = pn_qr_matrix($uri); $n = count($m);
    pn_ok($n >= 21 && ($n - 17) % 4 === 0, "размер $n");
    foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$y, $x]) {
        $ring = true; for ($i = 0; $i < 7; $i++) $ring = $ring && $m[$y][$x + $i] && $m[$y + 6][$x + $i] && $m[$y + $i][$x] && $m[$y + $i][$x + 6];
        pn_ok($ring && $m[$y + 3][$x + 3] && !$m[$y + 1][$x + 1], "узор $y,$x");
    }
    $svg = pn_qr_svg($uri); pn_ok(str_contains($svg, 'viewBox="0 0 ' . ($n + 8) . ' ' . ($n + 8) . '"'), 'тихая зона 4 модуля');
    pn_eq(count(pn_qr_matrix(str_repeat('a', 200))), 57, '200 байт — версия 10');
});
