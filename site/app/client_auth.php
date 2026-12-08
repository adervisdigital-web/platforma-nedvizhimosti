<?php
// Личный кабинет: аккаунт клиента по телефону, сессии в базе (cookie pn_client, 90 дней с последнего визита), CSRF кабинета.

// Одна настройка: значения в таблице settings хранятся в JSON (как их пишет админка).
function pn_setting_get(string $key) {
    $st = pn_db()->prepare('select value from settings where key = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false || $v === null || $v === '' ? null : json_decode((string) $v, true);
}
function pn_setting_set(string $key, $value): void {
    pn_db()->prepare('insert into settings(key, value) values (?, ?) on conflict(key) do update set value = excluded.value')
        ->execute([$key, pn_json_enc($value)]);
}

// Секрет приложения для HMAC (коды входа, CSRF кабинета). Создаётся один раз; наружу не попадает (не в PN_PUBLIC_SETTINGS).
function pn_app_secret(): string {
    $v = pn_setting_get('app_secret');
    if (!is_string($v) || strlen($v) < 64) {
        pn_db()->prepare('insert or ignore into settings(key, value) values (?, ?)')->execute(['app_secret', pn_json_enc(bin2hex(random_bytes(32)))]);
        $v = pn_setting_get('app_secret');
    }
    return (string) $v;
}
function pn_hmac(string $data): string { return hash_hmac('sha256', $data, pn_app_secret()); }

// Cookie: в CLI (тесты) — в $GLOBALS['PN_COOKIES'], иначе обычный setcookie. Отрицательный срок — удалить.
function pn_set_cookie(string $name, string $value, int $maxAge, bool $httpOnly = true): void {
    if (PHP_SAPI === 'cli') { $GLOBALS['PN_COOKIES'][$name] = ['value' => $value, 'maxAge' => $maxAge, 'httponly' => $httpOnly]; return; }
    setcookie($name, $value, ['expires' => $maxAge > 0 ? time() + $maxAge : 1, 'path' => '/', 'secure' => pn_https(), 'httponly' => $httpOnly, 'samesite' => 'Lax']);
}

final class ClientAuth {
    const TTL = 90 * 86400, COOKIE = 'pn_client', TOUCH = 60;
    // Метка «вошёл» для скриптов сайта: без неё kbsync.js и lead.js не спрашивают api/me/me (у гостя — ни запроса, ни 401 в консоли).
    // Ничего не открывает: сервер узнаёт клиента только по pn_client.
    const MARK = 'pn_in';
    private static function mark(bool $on): void {
        if ($on) { if (($_COOKIE[self::MARK] ?? '') !== '1') pn_set_cookie(self::MARK, '1', self::TTL, false); }
        elseif (isset($_COOKIE[self::MARK])) pn_set_cookie(self::MARK, '', -1, false);
    }   // продлевать срок не чаще раза в минуту — меньше записей в базу
    private static ?array $cur = null;
    private static bool $loaded = false;

    public static function reset(): void { self::$cur = null; self::$loaded = false; }

    // Клиент по нормализованному телефону (+7XXXXXXXXXX); нет — создаётся. Удалённые не находятся: их телефон обезличен.
    public static function findOrCreate(string $phone): array {
        $db = pn_db();
        $db->prepare('insert or ignore into clients(phone) values (?)')->execute([$phone]);
        $st = $db->prepare('select * from clients where phone = ? and deleted_at is null');
        $st->execute([$phone]);
        return $st->fetch();
    }

    // Новая сессия: сырой токен — только в cookie, в базе — sha256. Возвращает токен.
    public static function issueSession(int $clientId, string $ua = ''): string {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = pn_now();
        pn_db()->prepare('insert into client_sessions(client_id, token_hash, created_at, last_seen_at, expires_at, ua) values (?,?,?,?,?,?)')
            ->execute([$clientId, hash('sha256', $token), $now, $now, $now + self::TTL, mb_substr($ua, 0, 200)]);
        pn_db()->prepare('update clients set last_login_at = ? where id = ?')->execute([gmdate('Y-m-d H:i:s', $now), $clientId]);
        pn_set_cookie(self::COOKIE, $token, self::TTL);
        pn_set_cookie(self::MARK, '1', self::TTL, false);
        $_COOKIE[self::COOKIE] = $token; self::reset();                     // в этом же запросе клиент уже вошёл
        return $token;
    }

    // Текущий клиент по cookie (или null). В ответе есть _sid — номер сессии.
    public static function current(): ?array {
        if (self::$loaded) return self::$cur;
        self::$loaded = true;
        $t = (string) ($_COOKIE[self::COOKIE] ?? '');
        $cur = self::find($t);
        self::mark($cur !== null);
        return self::$cur = $cur;
    }
    private static function find(string $t): ?array {
        if ($t === '' || strlen($t) > 100) return null;
        $st = pn_db()->prepare('select s.id as _sid, s.last_seen_at as _seen, s.expires_at as _exp, c.* from client_sessions s join clients c on c.id = s.client_id where s.token_hash = ?');
        $st->execute([hash('sha256', $t)]);
        $r = pn_row($st);
        $now = pn_now();
        if (!$r) return null;
        if ((int) $r['_exp'] <= $now) {
            pn_db()->prepare('delete from client_sessions where id = ?')->execute([$r['_sid']]);
            return null;
        }
        if ($r['deleted_at'] !== null) return null;
        if ($now - (int) $r['_seen'] > self::TOUCH)
            pn_db()->prepare('update client_sessions set last_seen_at = ?, expires_at = ? where id = ?')->execute([$now, $now + self::TTL, $r['_sid']]);
        $r['_sid'] = (int) $r['_sid']; unset($r['_seen'], $r['_exp']);
        return $r;
    }

    // Страница кабинета без входа — на вход, с возвратом.
    public static function requirePage(string $next): array {
        $c = self::current();
        if (!$c) throw new PnHttp(302, ['Location' => '/kabinet/vhod/?next=' . rawurlencode($next)]);
        return $c;
    }

    public static function logout(bool $everywhere = false): void {
        $c = self::current();
        if ($c) {
            if ($everywhere) {                                                 // и телефоны: потерянному больше не придут уведомления
                foreach (['client_sessions', 'devices', 'push_subscriptions'] as $t) pn_db()->prepare("delete from $t where client_id = ?")->execute([$c['id']]);
            }
            else pn_db()->prepare('delete from client_sessions where id = ?')->execute([$c['_sid']]);
        }
        pn_set_cookie(self::COOKIE, '', -1);
        pn_set_cookie(self::MARK, '', -1, false);
        unset($_COOKIE[self::COOKIE], $_COOKIE[self::MARK]); self::reset();
    }

    // CSRF кабинета: HMAC номера сессии — свой у каждой сессии, без хранения.
    public static function csrf(): string {
        $c = self::current();
        return $c ? substr(pn_hmac('kb-csrf|' . $c['_sid']), 0, 32) : '';
    }
    public static function checkCsrf(?string $v): bool {
        $t = self::csrf();
        return $t !== '' && is_string($v) && hash_equals($t, $v);
    }

    // Удаление аккаунта по просьбе клиента. 'request' — есть действующая сделка: договор и документы компания хранит,
    // поэтому сразу не удаляем, а отправляем заявку менеджеру. 'deleted' — удалены сессии, избранное, push-подписки,
    // устройства, уведомления и коды входа; телефон заменён на deleted:<id>, имя, почта и Telegram стёрты.
    // Заявки и сделки остаются у компании. Тот же номер потом входит как новый клиент.
    public static function delete(int $clientId, int $now): string {
        $db = pn_db();
        $st = $db->prepare('select * from clients where id = ? and deleted_at is null'); $st->execute([$clientId]);
        $c = $st->fetch();
        if (!$c) return 'deleted';
        $st = $db->prepare("select count(*) from deals where client_id = ? and status = 'active'"); $st->execute([$clientId]);
        if ((int) pn_val($st) > 0) { client_delete_request($c, $now); return 'request'; }
        $mine = (int) (self::current()['id'] ?? 0) === $clientId;
        $db->beginTransaction();
        try {
            foreach (['client_sessions', 'favorites', 'push_subscriptions', 'devices', 'notifications', 'saved_searches', 'chat_messages'] as $t)
                $db->prepare("delete from $t where client_id = ?")->execute([$clientId]);
            $db->prepare('delete from login_tokens where client_id = ? or phone = ?')->execute([$clientId, $c['phone']]);
            // подборки на этот номер остаются у компании, но закрепляются за удалённым аккаунтом: номер могут отдать другому человеку
            try { $db->prepare('update selections set client_id = ? where client_id is null and phone = ?')->execute([$clientId, $c['phone']]); } catch (PDOException $e) {}   // до миграции 022
            $db->prepare('update clients set phone = ?, name = null, email = null, tg_user_id = null, tg_chat_id = null, notify_tg = 0, notify_push = 0, deleted_at = ? where id = ?')
                ->execute(['deleted:' . $clientId, gmdate('Y-m-d H:i:s', $now), $clientId]);
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        if ($mine) { pn_set_cookie(self::COOKIE, '', -1); unset($_COOKIE[self::COOKIE]); }
        self::reset();
        return 'deleted';
    }
}

// Просьба удалить аккаунт при действующей сделке — заявка «Перезвонить» менеджеру (одна, пока не закрыта).
function client_delete_request(array $c, int $now): void {
    $want = 'Удаление аккаунта';
    $st = pn_db()->prepare("select count(*) from leads where client_id = ? and kind = 'callback' and want = ? and status <> 'closed'");
    $st->execute([$c['id'], $want]);
    if ((int) pn_val($st) > 0) return;
    pn_db()->prepare("insert into leads(created_at, kind, want, name, phone, client_id) values (?, 'callback', ?, ?, ?, ?)")
        ->execute([gmdate('Y-m-d H:i:s', $now), $want, (string) ($c['name'] ?? ''), $c['phone'], $c['id']]);
    $id = (int) pn_db()->lastInsertId();
    if (function_exists('deliver_lead')) { try { deliver_lead($id); } catch (Throwable $e) { /* заявка в базе; повтор — leads:retry */ } }
}

// Профиль: имя (без тегов, пробелы схлопнуты, до 80 знаков) и каналы уведомлений. Меняется только то, что пришло.
function client_profile_save(int $clientId, array $post): array {
    $set = []; $args = [];
    if (array_key_exists('name', $post)) {
        $n = preg_replace('~[\x00-\x1F\x7F]+~u', ' ', strip_tags((string) $post['name']));
        $set[] = 'name = ?'; $args[] = trim(mb_substr(trim(preg_replace('~\s+~u', ' ', $n)), 0, 80));
    }
    foreach (['notify_tg', 'notify_push'] as $k)
        if (array_key_exists($k, $post)) { $set[] = "$k = ?"; $args[] = !empty($post[$k]) ? 1 : 0; }
    $topics = array_filter(array_keys($post), fn($k) => is_string($k) && str_starts_with($k, 'topic_') && isset(PN_NOTIFY_TOPICS[substr($k, 6)]));
    if ($topics) {                                                              // уведомления по темам: topic_<ключ> = 0 — выключить, 1 — включить
        $st = pn_db()->prepare('select notify_off from clients where id = ?'); $st->execute([$clientId]); $off = pn_notify_off($st->fetchColumn()); $st->closeCursor();
        foreach ($topics as $k) { $t = substr($k, 6); $off = !empty($post[$k]) ? array_values(array_diff($off, [$t])) : array_values(array_unique([...$off, $t])); }
        $set[] = 'notify_off = ?'; $args[] = json_encode(array_values($off));
    }
    if ($set) { $args[] = $clientId; pn_db()->prepare('update clients set ' . implode(', ', $set) . ' where id = ?')->execute($args); ClientAuth::reset(); }
    $st = pn_db()->prepare('select name, notify_tg, notify_push, notify_off from clients where id = ?'); $st->execute([$clientId]);
    $r = $st->fetch();
    return ['name' => (string) ($r['name'] ?? ''), 'notify_tg' => (int) $r['notify_tg'], 'notify_push' => (int) $r['notify_push'], 'off' => pn_notify_off($r['notify_off'] ?? null)];
}
