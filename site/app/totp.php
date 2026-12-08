<?php
// Одноразовые коды из приложения-аутентификатора (TOTP, RFC 6238: SHA-1, шаг 30 с, 6 цифр — так считают Google Authenticator,
// Яндекс Ключ, Microsoft Authenticator и др.) — второй шаг входа в админку (05.12, план улучшений №13). Включает каждый сам
// в «Пароль и вход», сбрасывает администратор («Менеджеры») или команда `cli.php user:totp-off <логин>`.
const PN_TOTP_STEP = 30, PN_TOTP_WINDOW = 1, PN_TOTP_PRE_TTL = 300;   // ±1 шаг на расхождение часов; на ввод кода после пароля — 5 минут
const PN_B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function pn_base32_encode(string $bin): string {
    $bits = ''; foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = ''; foreach (str_split($bits, 5) as $chunk) $out .= PN_B32[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}
function pn_base32_decode(string $s): string {
    $s = strtoupper(preg_replace('~[\s=-]~', '', $s)); $bits = '';
    foreach (str_split($s) as $c) { $i = strpos(PN_B32, $c); if ($i === false) return ''; $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT); }
    $out = ''; foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b));
    return $out;
}
function pn_totp_secret(): string { return pn_base32_encode(random_bytes(20)); }   // 160 бит — 32 символа base32
function pn_totp_code(string $secret, int $step): string {
    $h = hash_hmac('sha1', pack('J', $step), pn_base32_decode($secret), true);
    $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
// Шаг, которому соответствует код (±1 к текущему), если он новее $after; иначе null. Повтор того же кода не проходит — шаг пишут в users.totp_last.
function pn_totp_match(string $secret, string $code, int $now, int $after = 0): ?int {
    $code = preg_replace('~\D~', '', $code);
    if (strlen($code) !== 6 || $secret === '') return null;
    $cur = intdiv($now, PN_TOTP_STEP);
    for ($s = $cur - PN_TOTP_WINDOW; $s <= $cur + PN_TOTP_WINDOW; $s++) if ($s > $after && hash_equals(pn_totp_code($secret, $s), $code)) return $s;
    return null;
}
// Ссылка для приложения (её и кодирует QR): «Платформа (логин)», издатель — «Платформа».
function pn_totp_uri(string $login, string $secret): string {
    return 'otpauth://totp/' . rawurlencode('Платформа') . ':' . rawurlencode($login) . '?secret=' . $secret . '&issuer=' . rawurlencode('Платформа');   // 6 цифр и 30 с — значения по умолчанию
}
// Код верный и новее последнего — запомнить шаг (одной записью: два одновременных входа с одним кодом не пройдут оба).
function pn_totp_use(int $uid, string $code): bool {
    $st = pn_db()->prepare('select totp_secret, totp_last from users where id = ?'); $st->execute([$uid]); $r = $st->fetch(); $st->closeCursor();
    if (!$r || (string) $r['totp_secret'] === '') return false;
    $step = pn_totp_match((string) $r['totp_secret'], $code, pn_now(), (int) $r['totp_last']);
    if ($step === null) return false;
    $up = pn_db()->prepare('update users set totp_last = ? where id = ? and coalesce(totp_last, 0) < ?'); $up->execute([$step, $uid, $step]);
    return $up->rowCount() === 1;
}
// Команда user:totp-off: выключить код входа (потерян телефон у единственного администратора).
function pn_user_totp_off(string $login): bool {
    $st = pn_db()->prepare('update users set totp_secret = null, totp_last = 0 where login = ?'); $st->execute([trim($login)]);
    return $st->rowCount() === 1;
}
