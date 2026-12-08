<?php
// Вход клиента в кабинет. Основной путь: телефон на сайте → Telegram-бот, «Поделиться номером» подтверждает номер →
// бот присылает код, его вводят на сайте: ссылка на бота, присланная мошенником, сама по себе никого не впустит.
// Галочка «быстрый вход» в настройках — без кода: страница входит сама (login_status).
// Коды: в Telegram (бот уже знает номер), от менеджера (24 ч), постоянный — для проверяющих магазинов.
const PN_CONSENT_VER = '2026-12-04';                       // редакция согласия на обработку ПДн (templates/consent_text.php, /soglasie/)
// Что записываем в согласие заявки и клиента: редакции согласия и политики — «2026-12-04/2026-12-02».
function pn_consent_ver(): string { return PN_CONSENT_VER . '/' . PN_PRIVACY_VER; }
const PN_PRIVACY_VER = '2026-12-04';                       // версия политики ПДн, на которую клиент дал согласие
const PN_LOGIN_TTL_TG = 600, PN_LOGIN_TTL_CODE = 600, PN_LOGIN_TTL_MANAGER = 86400;
const PN_LOGIN_TRIES = 5, PN_LOGIN_PER_PHONE = 5, PN_LOGIN_PER_IP = 20, PN_LOGIN_FAILS_PER_IP = 30;

function login_fail(string $e): array { return ['ok' => false, 'error' => $e]; }
// «Chrome, Android» — для сообщения бота: человек видит, с какого устройства начат вход.
function pn_ua_label(string $ua): string {
    $b = match (true) {
        str_contains($ua, 'YaBrowser') => 'Яндекс Браузер', str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera',
        str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => '' };
    $o = match (true) {
        str_contains($ua, 'Android') => 'Android', (bool) preg_match('~iPhone|iPad|iPod~', $ua) => 'iOS', str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS X') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => '' };
    return implode(', ', array_filter([$b, $o])) ?: 'неизвестное устройство';
}
// Проверка лимита и запись — одной транзакцией: параллельные запросы не проскочат между подсчётом и вставкой.
function login_tx(callable $fn) {
    $db = pn_db();
    if ($db->inTransaction()) return $fn();
    $db->exec('BEGIN IMMEDIATE');
    try { $r = $fn(); $db->exec('COMMIT'); return $r; }
    catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
}
// Новый код гасит прежние: у номера всегда не больше одного действующего кода (попытки не множатся).
// Каналы кодов: code — кнопка «Прислать код в Telegram», confirm — бот после «Поделиться номером», manager — продиктовал менеджер.
const PN_LOGIN_CODE_CHANNELS = "('code','confirm','manager')";
function login_expire_codes(string $phone): void {
    pn_db()->prepare("update login_tokens set state = 'expired' where phone = ? and channel in " . PN_LOGIN_CODE_CHANNELS . " and state = 'pending'")->execute([$phone]);
}
// Быстрый вход (без кода после «Поделиться номером») — только если его включили в настройках; по умолчанию код обязателен.
function login_tg_quick(): bool { return !empty(Repo::settingsAll()['login_tg_quick']); }
function login_ip_hash(string $ip): string { return pn_hmac('ip|' . $ip); }
function login_code_hash(string $phone, string $code): string { return pn_hmac('code|' . $phone . '|' . $code); }
function login_random_token(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
function login_random_code(): string { return sprintf('%06d', random_int(0, 999999)); }

function login_client(string $phone): ?array {
    $st = pn_db()->prepare('select * from clients where phone = ? and deleted_at is null');
    $st->execute([$phone]);
    return $st->fetch() ?: null;
}
// Бот для входа — тот же, что присылает заявки (tg_token); для ссылки нужно его имя (tg_bot_name).
function login_bot(): ?array {
    $s = Repo::settingsAll();
    $token = trim((string) ($s['tg_token'] ?? '')); $name = ltrim(trim((string) ($s['tg_bot_name'] ?? '')), '@');
    return $token !== '' && $name !== '' ? ['token' => $token, 'name' => $name] : null;
}
// Запуски входа (ссылка в Telegram и код в Telegram) за последний час: на номер и на IP.
function login_rate_ok(string $phone, string $ipHash, int $now): bool {
    $n = function (string $col, string $v) use ($now): int {
        $st = pn_db()->prepare("select count(*) from login_tokens where $col = ? and channel in ('tg','code') and created_at > ?");
        $st->execute([$v, $now - 3600]);
        return (int) $st->fetchColumn();
    };
    return $n('phone', $phone) < PN_LOGIN_PER_PHONE && $n('ip_hash', $ipHash) < PN_LOGIN_PER_IP;
}
// Согласие — при каждом входе: если спрашивать только новых, ответ «нужно согласие» выдаёт, что номер не клиент (а «ок» — что клиент).
// Заодно у клиента обновляется версия политики, на которую он согласился.
function login_needs_consent(?array $c, bool $consent): bool { return !$consent; }

// Вход состоялся: согласие (если дали сейчас) и сессия.
function login_finish(int $clientId, bool $consent, int $now): array {
    if ($consent) pn_db()->prepare('update clients set consent_at = ?, consent_ver = ? where id = ?')->execute([gmdate('Y-m-d H:i:s', $now), pn_consent_ver(), $clientId]);
    $st = pn_db()->prepare('select phone from clients where id = ?'); $st->execute([$clientId]);
    client_link_leads($clientId, (string) pn_val($st));
    ClientAuth::issueSession($clientId, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    return ['ok' => true, 'next' => '/kabinet/'];
}

// Старт входа через Telegram: ссылка t.me/<бот>?start=<токен>. «Прислать код в Telegram» доступна всем: незнакомому номеру ничего не уйдёт.
function login_start(string $phoneRaw, bool $consent, string $ip, int $now): array {
    $phone = phone_norm($phoneRaw);
    if (!$phone) return login_fail('phone');
    $c = login_client($phone);
    if (login_needs_consent($c, $consent)) return login_fail('consent');
    $bot = login_bot();
    if (!$bot) return login_fail('bot');
    $ih = login_ip_hash($ip);
    $token = login_random_token();
    $ok = login_tx(function () use ($phone, $ih, $now, $token, $consent) {
        if (!login_rate_ok($phone, $ih, $now)) return false;
        pn_db()->prepare('insert into login_tokens(phone, channel, token, state, ip_hash, consent, created_at, expires_at, ua) values (?,?,?,?,?,?,?,?,?)')
            ->execute([$phone, 'tg', $token, 'pending', $ih, $consent ? 1 : 0, $now, $now + PN_LOGIN_TTL_TG, pn_ua_label((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))]);
        return true;
    });
    if (!$ok) return login_fail('rate');
    // без признака «бот уже знает номер»: по нему было видно, что номер — наш клиент (аудит 2026-12-04)
    return ['ok' => true, 'token' => $token, 'link' => 'https://t.me/' . $bot['name'] . '?start=' . $token];
}

// Опрос со страницы входа. Сессия выдаётся один раз: confirmed → used одной записью.
function login_status(string $token, int $now): array {
    $st = pn_db()->prepare("select * from login_tokens where token = ? and channel = 'tg'");
    $st->execute([$token]);
    $t = pn_row($st);
    if (!$t) return ['state' => 'unknown'];
    if ($t['state'] === 'pending') {
        if ((int) $t['expires_at'] > $now) return ['state' => 'pending'];
        pn_db()->prepare("update login_tokens set state = 'expired' where id = ?")->execute([$t['id']]);
        return ['state' => 'expired'];
    }
    if ($t['state'] === 'expired') return ['state' => 'expired'];
    if ($t['state'] === 'code') return ['state' => 'code'];                     // номер подтверждён, бот прислал код — сессию даёт только код
    if ($t['state'] !== 'confirmed' || (int) $t['expires_at'] + PN_LOGIN_TTL_TG <= $now) return ['state' => 'unknown'];
    $up = pn_db()->prepare("update login_tokens set state = 'used' where id = ? and state = 'confirmed'");
    $up->execute([$t['id']]);
    if ($up->rowCount() !== 1) return ['state' => 'unknown'];
    return ['state' => 'ok', 'next' => login_finish((int) $t['client_id'], (bool) $t['consent'], $now)['next']];
}

// Код в Telegram — тем, чей номер бот уже знает. Не дошло — код сразу недействителен.
function login_send_code(string $phoneRaw, string $ip, int $now): array {
    $phone = phone_norm($phoneRaw);
    if (!$phone) return login_fail('phone');
    if (!login_bot()) return login_fail('bot');
    $c = login_client($phone);
    $ih = login_ip_hash($ip);
    $code = login_random_code();
    $id = login_tx(function () use ($phone, $ih, $now, $code, $c) {
        if (!login_rate_ok($phone, $ih, $now)) return 0;
        if (!$c || empty($c['tg_chat_id'])) {   // бот номера не знает: ответ как при отправке (не выдаём, клиент ли это), попытка считается в лимит
            pn_db()->prepare("insert into login_tokens(phone, channel, state, ip_hash, created_at, expires_at) values (?, 'code', 'expired', ?, ?, ?)")
                ->execute([$phone, $ih, $now, $now]);
            return -1;
        }
        login_expire_codes($phone);
        pn_db()->prepare('insert into login_tokens(phone, channel, code_hash, state, client_id, ip_hash, created_at, expires_at) values (?,?,?,?,?,?,?,?)')
            ->execute([$phone, 'code', login_code_hash($phone, $code), 'pending', $c['id'], $ih, $now, $now + PN_LOGIN_TTL_CODE]);
        return (int) pn_db()->lastInsertId();
    });
    if (!$id) return login_fail('rate');
    if ($id < 0) return ['ok' => true];
    if (!tg_send($c['tg_chat_id'], "Код для входа в кабинет «Платформы недвижимости»: $code\nНикому его не сообщайте: менеджеры код не спрашивают.")) {
        pn_db()->prepare("update login_tokens set state = 'expired' where id = ?")->execute([$id]);
        return login_fail('bot');
    }
    return ['ok' => true];
}

// Код после «Поделиться номером» (вебхук бота): гасит прежние коды номера и уходит в тот же чат.
// Не дошёл — код сразу недействителен; на сайте есть «Прислать код в Telegram» (номер бот теперь знает).
function login_confirm_code(array $t, int $clientId, int|string $chat, int $now): bool {
    $code = login_random_code();
    login_tx(function () use ($t, $clientId, $now, $code) {
        login_expire_codes($t['phone']);
        pn_db()->prepare('insert into login_tokens(phone, channel, code_hash, state, client_id, ip_hash, created_at, expires_at) values (?,?,?,?,?,?,?,?)')
            ->execute([$t['phone'], 'confirm', login_code_hash($t['phone'], $code), 'pending', $clientId, $t['ip_hash'], $now, $now + PN_LOGIN_TTL_CODE]);
        pn_db()->prepare("update login_tokens set state = 'code', client_id = ? where id = ?")->execute([$clientId, $t['id']]);
    });
    $ua = htmlspecialchars((string) ($t['ua'] ?: 'устройство не определено'), ENT_QUOTES);
    $text = "Номер подтверждён. Код для входа:\n\n<code>$code</code>\n\n"
        . "Введите его на сайте, на странице входа ($ua). Код действует 10 минут.\n\n"
        . "Никому не сообщайте код: менеджеры его не спрашивают. Если вход начинали не вы — ничего не делайте.";
    if (tg_send($chat, $text, ['parse_mode' => 'HTML', 'reply_markup' => ['remove_keyboard' => true]])) return true;
    pn_db()->prepare("update login_tokens set state = 'expired' where phone = ? and channel = 'confirm' and state = 'pending'")->execute([$t['phone']]);
    return false;
}

// Проверка кода (из Telegram или от менеджера; постоянный — для номера проверяющих). Неверный код списывает попытку свежего кода.
function login_check_code(string $phoneRaw, string $code, bool $consent, string $ip, int $now): array {
    $phone = phone_norm($phoneRaw);
    if (!$phone) return login_fail('phone');
    $code = (string) preg_replace('~\D~', '', $code);
    if (strlen($code) !== 6) return login_fail('code');
    $c = login_client($phone);
    if (login_needs_consent($c, $consent)) return login_fail('consent');
    $ih = login_ip_hash($ip);
    if (login_fails($ih, $now) >= PN_LOGIN_FAILS_PER_IP) return login_fail('rate');
    $fail = function (string $e) use ($ih, $now): array { login_fail_note($ih, $now); return login_fail($e); };
    $s = Repo::settingsAll();
    $rc = (string) ($s['review_code'] ?? '');
    $review = !empty($s['review_enabled']) && $rc !== '' && phone_norm((string) ($s['review_phone'] ?? '')) === $phone;
    if ($review) {                                                              // постоянный код: не больше 10 ошибок в час
        $lock = pn_setting_get('review_fail');
        if (is_array($lock) && $now - (int) ($lock['t'] ?? 0) < 3600 && (int) ($lock['n'] ?? 0) >= 10) return login_fail('rate');
        if (hash_equals($rc, $code)) return login_finish((int) ClientAuth::findOrCreate($phone)['id'], $consent, $now);
    }
    $st = pn_db()->prepare("select * from login_tokens where phone = ? and channel in " . PN_LOGIN_CODE_CHANNELS . " and state = 'pending' and expires_at > ? order by id desc limit 1");
    $st->execute([$phone, $now]);
    $t = pn_row($st);
    if (!$t) { if ($review) login_review_fail($now); return $fail('code'); }   // «кода нет» = «неверный код»: не выдаём, что код выдан
    // попытка списывается до сравнения одной записью: параллельные запросы не обойдут лимит
    $up = pn_db()->prepare("update login_tokens set attempts = attempts + 1 where id = ? and state = 'pending' and attempts < ?");
    $up->execute([$t['id'], PN_LOGIN_TRIES]);
    if ($up->rowCount() !== 1) return $fail('attempts');
    if (hash_equals((string) $t['code_hash'], login_code_hash($phone, $code))) {
        $up = pn_db()->prepare("update login_tokens set state = 'used' where id = ? and state = 'pending'");
        $up->execute([$t['id']]);
        if ($up->rowCount() !== 1) return login_fail('expired');
        return login_finish((int) ($t['client_id'] ?: ClientAuth::findOrCreate($phone)['id']), $consent, $now);
    }
    if ($review) login_review_fail($now);
    $st = pn_db()->prepare('select attempts from login_tokens where id = ?'); $st->execute([$t['id']]);
    if ((int) pn_val($st) < PN_LOGIN_TRIES) return $fail('code');
    pn_db()->prepare("update login_tokens set state = 'expired' where id = ? and state = 'pending'")->execute([$t['id']]);
    return $fail('attempts');
}
// Ошибки проверки кода с одного IP за час (по любым номерам) — от подбора кода с перебором номеров.
function login_fails(string $ipHash, int $now): int {
    $st = pn_db()->prepare('select count(*) from login_fails where ip_hash = ? and at > ?');
    $st->execute([$ipHash, $now - 3600]);
    return (int) $st->fetchColumn();
}
function login_fail_note(string $ipHash, int $now): void {
    pn_db()->prepare('insert into login_fails(ip_hash, at) values (?, ?)')->execute([$ipHash, $now]);
    if (random_int(1, 50) === 1) pn_db()->prepare('delete from login_fails where at < ?')->execute([$now - 86400]);
}
function login_review_fail(int $now): void {
    $lock = pn_setting_get('review_fail');
    $lock = is_array($lock) && $now - (int) ($lock['t'] ?? 0) < 3600 ? $lock : ['n' => 0, 't' => $now];
    $lock['n'] = (int) $lock['n'] + 1;
    pn_setting_set('review_fail', $lock);
}

// Код от менеджера (для тех, у кого нет Telegram): 24 часа; клиент создаётся по номеру.
function login_manager_code(string $phoneRaw, int $userId, int $now): array {
    $phone = phone_norm($phoneRaw);
    if (!$phone) return login_fail('phone');
    $c = ClientAuth::findOrCreate($phone);
    $code = login_random_code();
    login_expire_codes($phone);
    pn_db()->prepare('insert into login_tokens(phone, channel, code_hash, state, client_id, created_at, expires_at) values (?,?,?,?,?,?,?)')
        ->execute([$phone, 'manager', login_code_hash($phone, $code), 'pending', $c['id'], $now, $now + PN_LOGIN_TTL_MANAGER]);
    audit('login_code', 'clients', (int) $c['id'], ['by' => $userId]);
    return ['ok' => true, 'code' => $code, 'client_id' => (int) $c['id']];
}
