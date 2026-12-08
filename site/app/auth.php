<?php
// Вход в админку: сессия, роли, блокировка после 5 ошибок на 15 минут, журнал действий.
final class PnHttp extends Exception {
    public function __construct(public int $status, public array $headers = [], string $msg = '') { parent::__construct($msg ?: "HTTP $status"); }
}
function pn_now(): int { return $GLOBALS['PN_NOW'] ?? time(); }
// IP посетителя. За прокси хостинга (Reg.ru: nginx → Apache на том же сервере) REMOTE_ADDR — адрес прокси, а настоящий — последним
// в X-Forwarded-For: nginx Reg.ru дописывает его сам ($proxy_add_x_forwarded_for), а X-Real-IP не ставит — его мог прислать посетитель,
// поэтому X-Real-IP — только если X-Forwarded-For нет (другие хостинги). Заголовкам верим, только когда запрос пришёл от своего прокси
// (локальный или частный адрес, адрес самого сервера); прямой публичный адрес — как есть: заголовки мог прислать посетитель.
function pn_ip_trusted_proxy(string $ip, array $server): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
    if ($ip === (string) ($server['SERVER_ADDR'] ?? '')) return true;
    return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);   // 127.x, 10.x, 192.168.x, ::1 …
}
function pn_ip_from(array $server): string {
    $ra = (string) ($server['REMOTE_ADDR'] ?? 'cli');
    if (!pn_ip_trusted_proxy($ra, $server)) return $ra;
    if (!empty($server['HTTP_X_FORWARDED_FOR'])) { $p = explode(',', (string) $server['HTTP_X_FORWARDED_FOR']); $real = trim((string) end($p)); }
    else $real = trim((string) ($server['HTTP_X_REAL_IP'] ?? ''));
    return filter_var($real, FILTER_VALIDATE_IP) ? $real : $ra;
}
function pn_ip(): string { return pn_ip_from($_SERVER); }
// Строка «Обзора» админки: видит ли сайт настоящий IP (иначе лимиты заявок и входа общие для всех посетителей). В консоли — ничего.
function pn_admin_ip_check(array $server): array {
    if (empty($server['REMOTE_ADDR'])) return [];
    $ip = pn_ip_from($server); $ra = (string) $server['REMOTE_ADDR'];
    $local = (bool) preg_match('~^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$~', (string) ($server['HTTP_HOST'] ?? ''));   // запуск на своём компьютере
    $ok = $ip !== $ra || !pn_ip_trusted_proxy($ra, $server) || $local;
    return [['Сайт видит настоящий IP посетителей' . ($ok ? " (ваш — $ip)" : ''), $ok,
        "Сайт видит только адрес прокси хостинга ($ra): лимиты заявок и входа общие для всех посетителей. Попросите поддержку хостинга передавать заголовок X-Forwarded-For", '']];
}

function pn_session(): void {
    if (PHP_SAPI === 'cli') { $_SESSION ??= []; return; }
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');   // чужой id сессии из ссылки не принимается
    session_name('pn_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => pn_https()]);
    session_start();
}

final class Auth {
    const MAX_FAILS = 5, LOCK = 15 * 60, IDLE = 2 * 3600, MAX_AGE = 12 * 3600;   // выход после 2 ч бездействия и не позже 12 ч после входа
    // Блокировка за 15 минут: 5 ошибок на пару «логин + IP» (посторонний не запрёт менеджера), 10 — с одного IP по любым логинам,
    // 50 — на логин со всех адресов (перебор с многих адресов).
    const FAILS_IP = 10, FAILS_LOGIN = 50;
    private static string $err = '';
    public static function lastError(): string { return self::$err; }
    // Второй шаг: пароль верный, у пользователя включён код из приложения (app/totp.php) — ждём код не дольше PN_TOTP_PRE_TTL.
    public static function needCode(): bool { pn_session(); return !empty($_SESSION['pre']) && pn_now() - (int) $_SESSION['pre']['at'] <= PN_TOTP_PRE_TTL; }

    private static function locked(string $key, int $max): bool {
        $st = pn_db()->prepare('select count(*) from login_attempts where key = ? and at > ?');
        $st->execute([$key, pn_now() - self::LOCK]);
        return (int) $st->fetchColumn() >= $max;
    }
    public static function login(string $login, string $pass): bool {
        pn_session(); self::$err = '';
        $l = mb_strtolower(trim($login)); $ip = substr(hash_hmac('sha256', pn_ip(), pn_app_secret()), 0, 20);   // IP — только хешем
        pn_db()->prepare('delete from login_attempts where at < ?')->execute([pn_now() - 86400]);              // журнал — не дольше суток
        $keys = ['pair:' . $l . '|' . $ip => self::MAX_FAILS, 'ip:' . $ip => self::FAILS_IP, 'login:' . $l => self::FAILS_LOGIN];
        $pairKey = array_key_first($keys); $loginKey = array_key_last($keys);
        foreach ($keys as $k => $max) {
            // 50 ошибок на логин со всех адресов запирают только адреса, с которых по этому логину уже ошибались: перебор с многих адресов
            // остановлен, а менеджер со своего чистого адреса входит (иначе посторонний мог бы запирать его каждые 15 минут)
            if ($k === $loginKey && !self::locked($pairKey, 1)) continue;
            if (self::locked($k, $max)) { self::$err = 'Слишком много попыток, попробуйте через 15 минут'; return false; }
        }
        $st = pn_db()->prepare('select * from users where login = ?');
        $st->execute([trim($login)]);
        $u = pn_row($st);
        if (!$u || !password_verify($pass, $u['password_hash'])) {
            $ins = pn_db()->prepare('insert into login_attempts(key, at) values (?, ?)');
            foreach (array_keys($keys) as $k) $ins->execute([$k, pn_now()]);
            self::$err = 'Неверный логин или пароль';
            return false;
        }
        $weak = pn_password_weak($pass, (string) $u['login']);
        if ((string) ($u['totp_secret'] ?? '') !== '') {                       // код из приложения: ошибки с адреса не забываем до верного кода
            if (self::locked('totp:' . $u['id'], self::MAX_FAILS)) { self::$err = 'Слишком много попыток, попробуйте через 15 минут'; return false; }
            if (PHP_SAPI !== 'cli') session_regenerate_id(true);
            $_SESSION = ['pre' => ['uid' => (int) $u['id'], 'at' => pn_now(), 'weak' => $weak, 'keys' => array_keys($keys),
                'pw' => self::pwMark((string) $u['password_hash'], (string) $u['totp_secret'])]];   // пароль или код сменят до ввода кода — шаг недействителен
            return false;
        }
        pn_db()->prepare('delete from login_attempts where key = ?')->execute([array_key_first($keys)]);   // свои ошибки с этого адреса — забыты
        self::start($u, $weak);
        return true;
    }
    private static function start(array $u, bool $weak): void {
        if (PHP_SAPI !== 'cli') session_regenerate_id(true);
        $_SESSION = ['uid' => (int) $u['id'], 'since' => pn_now(), 'seen' => pn_now(), 'pw' => self::pwMark((string) $u['password_hash'], (string) ($u['totp_secret'] ?? '')),
            'weak' => $weak];                                                       // weak — напомнить сменить пароль
    }
    // Второй шаг входа: код из приложения. Неверный — как неверный пароль (те же счётчики) плюс 5 на пользователя за 15 минут.
    public static function loginCode(string $code): bool {
        pn_session(); self::$err = '';
        if (empty($_SESSION['pre'])) { self::$err = 'Введите логин и пароль'; return false; }
        $pre = $_SESSION['pre'];
        if (pn_now() - (int) $pre['at'] > PN_TOTP_PRE_TTL) { $_SESSION = []; self::$err = 'Время вышло — введите пароль ещё раз'; return false; }
        $st = pn_db()->prepare('select * from users where id = ?'); $st->execute([(int) $pre['uid']]); $u = $st->fetch(); $st->closeCursor();
        if (!$u || (string) $u['totp_secret'] === ''
            || !hash_equals(self::pwMark((string) $u['password_hash'], (string) $u['totp_secret']), (string) ($pre['pw'] ?? ''))) {
            $_SESSION = []; self::$err = 'Введите логин и пароль'; return false;   // пароль сбросили или код сменили, пока ждали код
        }
        // Попытка списывается до сравнения одной записью: после одного пароля можно открыть сколько угодно вторых шагов, и проверка
        // «после неудачи» пропустила бы по сравнению из каждого. Так на всех — не больше MAX_FAILS сравнений за 15 минут.
        $tk = 'totp:' . $u['id']; $db = pn_db();
        $db->prepare('insert into login_attempts(key, at) values (?, ?)')->execute([$tk, pn_now()]); $mine = (int) $db->lastInsertId();
        if (self::locked($tk, self::MAX_FAILS + 1)) {
            $db->prepare('delete from login_attempts where rowid = ?')->execute([$mine]);   // отклонённая попытка ожидание не продлевает
            $_SESSION = []; self::$err = 'Слишком много попыток, попробуйте через 15 минут'; return false;
        }
        if (!pn_totp_use((int) $u['id'], $code)) {
            $ins = $db->prepare('insert into login_attempts(key, at) values (?, ?)');
            foreach ($pre['keys'] as $k) $ins->execute([$k, pn_now()]);
            if (self::locked($tk, self::MAX_FAILS)) { $_SESSION = []; self::$err = 'Слишком много попыток, попробуйте через 15 минут'; return false; }
            self::$err = 'Неверный код'; return false;
        }
        $db->prepare('delete from login_attempts where key in (?, ?)')->execute([$pre['keys'][0], $tk]);
        self::start($u, (bool) $pre['weak']);
        return true;
    }
    // Отпечаток хеша пароля (и секрета кода из приложения) в сессии: пароль сменили или сбросили, код включили, выключили или сбросили —
    // все прежние сессии этого пользователя недействительны. Без кода отпечаток прежний (сессии при выкладке не выходят).
    public static function pwMark(string $hash, string $totp = ''): string { return substr(hash_hmac('sha256', $totp === '' ? $hash : $hash . '|' . $totp, pn_app_secret()), 0, 32); }
    public static function logout(): void { pn_session(); $_SESSION = []; if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) session_destroy(); }
    public static function user(): ?array {
        pn_session();
        if (empty($_SESSION['uid'])) return null;
        $now = pn_now();
        if ($now - (int) ($_SESSION['seen'] ?? 0) > self::IDLE || $now - (int) ($_SESSION['since'] ?? 0) > self::MAX_AGE) { self::logout(); return null; }
        $st = pn_db()->prepare('select id, login, role, password_hash, totp_secret from users where id = ?');
        $st->execute([$_SESSION['uid']]);
        $u = $st->fetch();
        // пользователя удалили, пароль сменили (или сессия старше отпечатков) — выход; продлеваем только живую сессию
        if (!$u || !hash_equals(self::pwMark((string) $u['password_hash'], (string) $u['totp_secret']), (string) ($_SESSION['pw'] ?? ''))) { self::logout(); return null; }
        $_SESSION['seen'] = $now;
        $u['totp'] = (string) $u['totp_secret'] !== '';
        unset($u['password_hash'], $u['totp_secret']);
        return $u;
    }
    // Без входа — 302 на страницу входа; не та роль — 403.
    public static function require(string $role = 'manager'): array {
        $u = self::user();
        if (!$u) throw new PnHttp(302, ['Location' => '/admin/login']);
        if ($role === 'admin' && $u['role'] !== 'admin') throw new PnHttp(403, [], 'Раздел доступен только администратору');
        return $u;
    }
}

function audit(string $action, string $entity, ?int $id, array $diff = []): void {
    $u = $_SESSION['uid'] ?? null;
    pn_db()->prepare('insert into audit(user_id, action, entity, entity_id, diff) values (?,?,?,?,?)')
        ->execute([$u, $action, $entity, $id, $diff ? pn_json_enc($diff) : null]);
}
