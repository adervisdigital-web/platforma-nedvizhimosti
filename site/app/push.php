<?php
// Web Push без сторонних библиотек. Push уходит без содержимого: сервер только будит телефон, сервис-воркер сам берёт
// последнее непрочитанное из /api/me/notifications (cookie кабинета). Подпись VAPID — JWT ES256 через openssl.
// Ключи — настройки vapid_public (base64url, 65 байт) и vapid_private (PEM); создаёт `php app/cli.php push:keys`,
// на страницы закрытый ключ не попадает (его нет в PN_PUBLIC_SETTINGS). Подписки привязаны к адресу сайта:
// после смены домена клиенты подписываются заново.
const PN_PUSH_TTL = 86400;                 // push-сервис хранит пробуждение сутки, если телефон не в сети
const PN_PUSH_PER_CLIENT = 10;             // устройств на клиента; старые подписки уходят
// Хосты push-сервисов браузеров. С точкой в начале — любой поддомен (Safari: web.push.apple.com, Edge: wns2-….notify.windows.com).
const PN_PUSH_HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'push.yandex.ru', '.push.apple.com', '.notify.windows.com'];

function pn_b64u(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function pn_b64u_dec(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

// ---- Ключи VAPID ----
function push_keys(): array {
    $pub = (string) (pn_setting_get('vapid_public') ?? ''); $priv = (string) (pn_setting_get('vapid_private') ?? '');
    return $pub !== '' && $priv !== '' ? ['public' => $pub, 'private_pem' => $priv] : [];
}
// Создаёт пару один раз. $new — новая пара (например, при смене домена); подписки под старый ключ удаляются.
function push_keys_create(bool $new = false): array {
    if (!$new && ($k = push_keys())) return $k;
    $o = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048];
    $key = @openssl_pkey_new($o);
    if ($key === false) { $o['config'] = pn_openssl_cnf(); $key = openssl_pkey_new($o); }   // PHP под Windows без openssl.cnf ключ не создаёт
    if ($key === false || !openssl_pkey_export($key, $pem, null, $o)) throw new RuntimeException('openssl: не удалось создать ключи VAPID');
    while (openssl_error_string() !== false);                                    // очередь ошибок пробной попытки
    $ec = openssl_pkey_get_details($key)['ec'];
    $pub = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    pn_setting_set('vapid_public', pn_b64u($pub)); pn_setting_set('vapid_private', $pem);
    if ($new) pn_db()->exec('delete from push_subscriptions');
    return push_keys();
}
function pn_openssl_cnf(): string {
    $f = sys_get_temp_dir() . '/pn-openssl.cnf';
    if (!is_file($f)) file_put_contents($f, "[req]\ndefault_bits = 2048\ndistinguished_name = dn\n[dn]\n");
    return $f;
}

// ---- Подпись ----
// JWT для заголовка Authorization: aud — источник адреса подписки, exp — 12 часов, sub — почта для связи или адрес сайта.
function push_jwt(string $audience, int $now): string {
    $k = push_keys();
    if (!$k) throw new RuntimeException('Нет ключей VAPID: php app/cli.php push:keys');
    $s = Repo::settingsAll(); $mail = '';
    foreach (preg_split('~[\s,;]+~u', (string) ($s['mail_to'] ?? '')) as $m) if (filter_var($m, FILTER_VALIDATE_EMAIL)) { $mail = $m; break; }
    $h = pn_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $p = pn_b64u(json_encode(['aud' => $audience, 'exp' => $now + 43200, 'sub' => $mail !== '' ? 'mailto:' . $mail : rtrim(pn_site_url($s), '/')], JSON_UNESCAPED_SLASHES));
    if (!openssl_sign("$h.$p", $der, $k['private_pem'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('openssl_sign: подпись не получилась');
    return "$h.$p." . pn_b64u(push_der_to_raw($der));
}
// Подпись ECDSA из DER (SEQUENCE { INTEGER r, INTEGER s }) в r‖s по 32 байта, как требует JWT.
function push_der_to_raw(string $der): string {
    $o = 0; $len = strlen($der);
    if ($len < 8 || ord($der[$o++]) !== 0x30) throw new InvalidArgumentException('DER: нет SEQUENCE');
    $l = ord($der[$o++]); if ($l & 0x80) $o += $l & 0x7f;                  // длинная форма длины
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        if ($o + 2 > $len || ord($der[$o++]) !== 0x02) throw new InvalidArgumentException('DER: нет INTEGER');
        $n = ord($der[$o++]); $v = ltrim(substr($der, $o, $n), "\0"); $o += $n;
        if (strlen($v) > 32) throw new InvalidArgumentException('DER: число длиннее 32 байт');
        $out .= str_pad($v, 32, "\0", STR_PAD_LEFT);
    }
    return $out;
}

// ---- Отправка ----
// Пробуждение одной подписки. Ответ push-сервиса: 201 — принято; 404/410 — подписки больше нет (удаляем); иначе — сбой.
function push_send(array $sub, int $now): int {
    $k = push_keys();
    if (!$k) return 0;
    $u = parse_url((string) $sub['endpoint']);
    [$code] = pn_http('POST', (string) $sub['endpoint'], ['TTL: ' . PN_PUSH_TTL, 'Urgency: normal', 'Content-Length: 0',
        'Authorization: vapid t=' . push_jwt($u['scheme'] . '://' . $u['host'], $now) . ', k=' . $k['public']], '');
    $db = pn_db();
    if ($code === 404 || $code === 410) $db->prepare('delete from push_subscriptions where id = ?')->execute([$sub['id']]);
    elseif ($code >= 200 && $code < 300) $db->prepare('update push_subscriptions set last_ok_at = ?, failed = 0 where id = ?')->execute([gmdate('Y-m-d H:i:s', $now), $sub['id']]);
    else $db->prepare('update push_subscriptions set failed = failed + 1 where id = ?')->execute([$sub['id']]);
    return $code;
}
// Канал push для notify_send(): Web Push (браузеры, Android) и APNs (приложение для iPhone — ему нужен текст: $n — уведомление).
// 1 — хоть одно устройство приняло; 2 — ключей или устройств нет (все устарели); 0 — сбой, повтор по cron.
function pn_push_client(int $clientId, array $n = []): int {
    $ok = false; $fail = false; $now = pn_now();
    if (push_keys()) {
        $st = pn_db()->prepare('select id, endpoint from push_subscriptions where client_id = ? order by id'); $st->execute([$clientId]);
        foreach ($st->fetchAll() as $sub) {
            $code = push_send($sub, $now);
            if ($code >= 200 && $code < 300) $ok = true; elseif ($code !== 404 && $code !== 410) $fail = true;
        }
    }
    if (isset($n['title']) && apns_config()) {
        $st = pn_db()->prepare("select token from devices where client_id = ? and platform = 'ios' order by id"); $st->execute([$clientId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $token) {
            $code = apns_send((string) $token, (string) $n['title'], (string) ($n['body'] ?? ''), (string) ($n['link'] ?? ''));
            if ($code >= 200 && $code < 300) $ok = true;
            elseif ($code === 0 || $code === 403 || $code === 429 || $code >= 500) $fail = true;     // 400/410 — устройство удалено или запрос не исправить повтором
        }
    }
    return $ok ? 1 : ($fail ? 0 : 2);
}

// ---- Подписки ----
// Только https и известные push-сервисы: иначе сервер стал бы слать запросы на любой адрес, который пришлёт браузер.
function push_endpoint_ok(string $url): bool {
    if ($url === '' || strlen($url) > 2048) return false;
    $u = parse_url($url);
    if (!$u || ($u['scheme'] ?? '') !== 'https' || empty($u['host']) || isset($u['user']) || isset($u['pass']) || isset($u['port'])) return false;
    $host = strtolower($u['host']);
    foreach (PN_PUSH_HOSTS as $h)
        if ($h[0] === '.' ? str_ends_with($host, $h) && strlen($host) > strlen($h) : $host === $h) return true;
    return false;
}
// Тот же браузер после входа под другим номером — подписка переходит к новому клиенту.
function push_subscribe(int $clientId, string $endpoint, string $ua): bool {
    if (!push_endpoint_ok($endpoint)) return false;
    $db = pn_db();
    $db->prepare('insert into push_subscriptions(client_id, endpoint, ua) values (?, ?, ?)
        on conflict(endpoint) do update set client_id = excluded.client_id, ua = excluded.ua, failed = 0')->execute([$clientId, $endpoint, mb_substr($ua, 0, 300)]);
    $db->prepare('delete from push_subscriptions where client_id = ? and id not in (select id from push_subscriptions where client_id = ? order by id desc limit ' . PN_PUSH_PER_CLIENT . ')')
        ->execute([$clientId, $clientId]);
    return true;
}
function push_unsubscribe(int $clientId, string $endpoint): void {
    pn_db()->prepare('delete from push_subscriptions where client_id = ? and endpoint = ?')->execute([$clientId, $endpoint]);
}

// ---- Приложение для iPhone: устройства и APNs ----
// Токен устройства приходит из приложения (Capacitor, POST /api/me/devices). Чужой токен не перезаписывается:
// на том же телефоне другой клиент сможет его привязать, когда прежний выйдет (приложение снимает токен при выходе).
function device_register(int $clientId, string $platform, string $token): string {
    $token = strtolower(trim($token));
    if ($platform !== 'ios' || !preg_match('~^[0-9a-f]{64,200}$~', $token)) return 'bad';
    $st = pn_db()->prepare('select client_id from devices where token = ?'); $st->execute([$token]);
    $owner = $st->fetchColumn();
    if ($owner !== false && (int) $owner !== $clientId) {                      // прежний владелец без живых сессий (вышел, сессии истекли) — телефон уже не его
        $st = pn_db()->prepare('select count(*) from client_sessions where client_id = ? and expires_at > ?'); $st->execute([$owner, pn_now()]);
        if ((int) pn_val($st) > 0) return 'taken';
        pn_db()->prepare('update devices set client_id = ? where token = ?')->execute([$clientId, $token]);
        return 'ok';
    }
    if ($owner !== false) return 'ok';
    pn_db()->prepare('insert into devices(client_id, platform, token) values (?, ?, ?)')->execute([$clientId, $platform, $token]);
    return 'ok';
}
function device_remove(int $clientId, string $token): void {
    pn_db()->prepare('delete from devices where client_id = ? and token = ?')->execute([$clientId, strtolower(trim($token))]);
}

// Настройки APNs (раздел «Приложения»): bundle id, Team ID, Key ID и ключ .p8. Не всё задано — null (канала нет).
function apns_config(): ?array {
    $s = Repo::settingsAll();
    $pem = apns_p8_pem((string) ($s['apns_p8'] ?? ''));
    $c = ['bundle' => trim((string) ($s['ios_bundle_id'] ?? '')), 'team' => trim((string) ($s['apns_team_id'] ?? '')), 'kid' => trim((string) ($s['apns_key_id'] ?? '')),
        'pem' => $pem, 'host' => !empty($s['apns_sandbox']) ? 'api.sandbox.push.apple.com' : 'api.push.apple.com'];
    return $c['bundle'] !== '' && $c['team'] !== '' && $c['kid'] !== '' && $pem !== null ? $c : null;
}
// Файл .p8 вставляют в поле одной строкой — переносы теряются. Достаём base64 между заголовками и собираем PEM заново.
function apns_p8_pem(string $v): ?string {
    if (!preg_match('~-----BEGIN PRIVATE KEY-----(.+?)-----END PRIVATE KEY-----~s', $v, $m)) return null;
    $b64 = preg_replace('~\s+~', '', $m[1]);
    if ($b64 === '' || base64_decode($b64, true) === false) return null;
    return "-----BEGIN PRIVATE KEY-----\n" . chunk_split($b64, 64, "\n") . "-----END PRIVATE KEY-----\n";
}
// JWT для APNs (ES256, kid — Key ID, iss — Team ID). Apple не разрешает менять токен чаще раза в 20 минут, живёт он час —
// храним готовый в настройках и обновляем раз в 50 минут.
function apns_jwt(int $now): string {
    $c = apns_config();
    if (!$c) throw new RuntimeException('APNs не настроен: раздел «Приложения» в настройках');
    $cache = pn_setting_get('apns_jwt_cache');
    if (is_array($cache) && ($cache['kid'] ?? '') === $c['kid'] && ($cache['iss'] ?? '') === $c['team'] && $now >= (int) $cache['iat'] && $now - (int) $cache['iat'] < 3000)
        return (string) $cache['jwt'];
    $h = pn_b64u(json_encode(['alg' => 'ES256', 'kid' => $c['kid']]));
    $p = pn_b64u(json_encode(['iss' => $c['team'], 'iat' => $now]));
    if (!openssl_sign("$h.$p", $der, $c['pem'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('Ключ APNs (.p8) не подошёл для подписи');
    $jwt = "$h.$p." . pn_b64u(push_der_to_raw($der));
    pn_setting_set('apns_jwt_cache', ['jwt' => $jwt, 'iat' => $now, 'kid' => $c['kid'], 'iss' => $c['team']]);
    return $jwt;
}
// Уведомление на iPhone через APNs (HTTP/2). Ответ: 200 — принято; 410 или неверный токен — устройство удаляется.
function apns_send(string $token, string $title, string $body, string $link): int {
    $c = apns_config();
    if (!$c) return 0;
    $now = pn_now();
    $payload = json_encode(['aps' => ['alert' => ['title' => $title, 'body' => $body], 'sound' => 'default'], 'link' => $link], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    [$code, $resp] = pn_http('POST', "https://{$c['host']}/3/device/$token", ['authorization: bearer ' . apns_jwt($now), 'apns-topic: ' . $c['bundle'],
        'apns-push-type: alert', 'apns-priority: 10', 'apns-expiration: ' . ($now + PN_PUSH_TTL), 'content-type: application/json'],
        $payload, [CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0]);
    $reason = (string) (json_decode((string) $resp, true)['reason'] ?? '');
    if ($code === 410 || ($code === 400 && in_array($reason, ['BadDeviceToken', 'DeviceTokenNotForTopic'], true)))
        pn_db()->prepare('delete from devices where token = ?')->execute([$token]);
    if ($code === 403 && in_array($reason, ['ExpiredProviderToken', 'InvalidProviderToken'], true)) pn_setting_set('apns_jwt_cache', null);
    return $code;
}
