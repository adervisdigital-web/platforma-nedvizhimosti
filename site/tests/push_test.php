<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Web Push и PWA: ключи VAPID, подпись ES256, отправка без содержимого, подписки, манифест, сервис-воркер (задача 7 плана 2026-12-02).
function pn_ps_fixture(bool $keys = true): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    pn_setting_set('domain', 'p.example.ru'); pn_setting_set('tg_token', '');
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 201;
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = ['method' => $m, 'url' => $u, 'headers' => $h, 'body' => $b]; return [$GLOBALS['PN_HTTP_CODE'], '']; };
    if ($keys) push_keys_create();
    return (int) ClientAuth::findOrCreate('+79123456789')['id'];
}
function pn_ps_subs(int $cid): array {
    $st = pn_db()->prepare('select endpoint from push_subscriptions where client_id = ? order by id'); $st->execute([$cid]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}
function pn_ps_header(array $h, string $name): ?string {
    foreach ($h as $line) if (stripos($line, $name . ':') === 0) return trim(substr($line, strlen($name) + 1));
    return null;
}
// raw r‖s (64 байта) → DER, чтобы проверить подпись штатным openssl_verify
function pn_ps_raw_to_der(string $raw): string {
    $int = function (string $v) { $v = ltrim($v, "\0"); if ($v === '' || ord($v[0]) & 0x80) $v = "\0" . $v; return "\x02" . chr(strlen($v)) . $v; };
    $body = $int(substr($raw, 0, 32)) . $int(substr($raw, 32, 32));
    return "\x30" . chr(strlen($body)) . $body;
}

pn_t('VAPID: ключи создаются один раз; публичный — 65 байт', function () {
    pn_ps_fixture(false);
    pn_eq(push_keys(), [], 'до push:keys ключей нет');
    $k1 = push_keys_create(); $k2 = push_keys_create();
    pn_eq($k1, $k2, 'повторный вызов не меняет ключи');
    pn_eq(push_keys(), $k1);
    $pub = pn_b64u_dec($k1['public']);
    pn_eq([strlen($pub), ord($pub[0])], [65, 4], 'несжатая точка P-256');
    pn_ok(str_starts_with($k1['private_pem'], '-----BEGIN'), 'закрытый ключ — PEM');
    pn_ok(!array_key_exists('vapid_private', pn_public_settings(Repo::settingsAll())), 'закрытый ключ не уходит на страницы');
    $c = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    push_subscribe($c, 'https://fcm.googleapis.com/fcm/send/abc', 'ua');
    $k3 = push_keys_create(true);
    pn_ok($k3['public'] !== $k1['public'], '--new создаёт новую пару');
    pn_eq(pn_ps_subs($c), [], 'подписки под старый ключ удалены');
});
pn_t('JWT: подпись проверяется openssl_verify после перевода raw → DER', function () {
    pn_ps_fixture();
    pn_setting_set('mail_to', 'не почта, sales@p.example.ru');
    $jwt = push_jwt('https://fcm.googleapis.com', 1_000_000);
    [$h, $p, $s] = explode('.', $jwt);
    pn_eq(json_decode(pn_b64u_dec($h), true), ['typ' => 'JWT', 'alg' => 'ES256']);
    pn_eq(json_decode(pn_b64u_dec($p), true), ['aud' => 'https://fcm.googleapis.com', 'exp' => 1_000_000 + 43200, 'sub' => 'mailto:sales@p.example.ru']);
    $raw = pn_b64u_dec($s);
    pn_eq(strlen($raw), 64, 'подпись r‖s — 64 байта');
    $pubPem = openssl_pkey_get_details(openssl_pkey_get_private(push_keys()['private_pem']))['key'];
    pn_eq(openssl_verify("$h.$p", pn_ps_raw_to_der($raw), $pubPem, OPENSSL_ALGO_SHA256), 1, 'подпись верна');
    pn_setting_set('mail_to', '');
    pn_eq(json_decode(pn_b64u_dec(explode('.', push_jwt('https://web.push.apple.com', 1_000_000))[1]), true)['sub'], 'https://p.example.ru', 'без почты — адрес сайта из настройки domain');
    // DER: r с ведущим нулём (33 байта) и короткий s (31 байт) → ровно 32 + 32
    $r = "\x00" . str_repeat("\x81", 32); $sv = str_repeat("\x11", 31);
    $der = "\x30" . chr(4 + 33 + 31) . "\x02\x21" . $r . "\x02\x1f" . $sv;
    pn_eq(bin2hex(push_der_to_raw($der)), str_repeat('81', 32) . '00' . str_repeat('11', 31));
});
pn_t('push_send: Authorization vapid, TTL 86400, пустое тело', function () {
    $c = pn_ps_fixture();
    push_subscribe($c, 'https://fcm.googleapis.com/fcm/send/abc', 'ua');
    $sub = pn_db()->query('select * from push_subscriptions')->fetch();
    pn_eq(push_send($sub, 1_000_000), 201);
    $r = $GLOBALS['PN_HTTP_LOG'][0];
    pn_eq([$r['method'], $r['url'], $r['body']], ['POST', 'https://fcm.googleapis.com/fcm/send/abc', '']);
    pn_eq([pn_ps_header($r['headers'], 'TTL'), pn_ps_header($r['headers'], 'Urgency')], ['86400', 'normal']);
    pn_ok(preg_match('~^vapid t=([\w-]+\.[\w-]+\.[\w-]+), k=([\w-]+)$~', (string) pn_ps_header($r['headers'], 'Authorization'), $m) === 1, 'заголовок vapid t=…, k=…');
    pn_eq($m[2], push_keys()['public']);
    pn_eq(json_decode(pn_b64u_dec(explode('.', $m[1])[1]), true)['aud'], 'https://fcm.googleapis.com', 'aud — источник адреса подписки');
    pn_ok(pn_db()->query('select last_ok_at from push_subscriptions')->fetchColumn() !== null, 'успех записан');
});
pn_t('подписка: http и чужие хосты отклоняются', function () {
    $c = pn_ps_fixture();
    foreach (['https://evil.example/x', 'http://fcm.googleapis.com/fcm/send/abc', 'https://fcm.googleapis.com.evil.com/x', 'https://evilpush.apple.com/x',
              'https://push.apple.com.evil.ru/x', 'https://user@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x', 'javascript:alert(1)', '',
              'https://fcm.googleapis.com/' . str_repeat('a', 2100)] as $bad)
        pn_ok(!push_subscribe($c, $bad, 'ua'), "отклонено: $bad");
    foreach (['https://fcm.googleapis.com/fcm/send/abc', 'https://web.push.apple.com/QGx', 'https://updates.push.services.mozilla.com/wpush/v2/x',
              'https://wns2-par02p.notify.windows.com/w/?token=x', 'https://push.yandex.ru/x'] as $ok)
        pn_ok(push_subscribe($c, $ok, 'ua'), "принято: $ok");
    pn_eq(count(pn_ps_subs($c)), 5);
    $c2 = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    push_subscribe($c2, 'https://fcm.googleapis.com/fcm/send/abc', 'ua');                     // тот же браузер, другой вход — подписка переходит
    pn_eq([count(pn_ps_subs($c)), pn_ps_subs($c2)], [4, ['https://fcm.googleapis.com/fcm/send/abc']]);
    // API: POST с CSRF; плохой адрес — 422; отписка удаляет только свою
    ClientAuth::issueSession($c2, 'test');
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    pn_eq(pn_route('POST', '/api/me/push/subscribe', ['endpoint' => 'https://web.push.apple.com/new'])[0], 200);
    pn_eq(pn_route('POST', '/api/me/push/subscribe', ['endpoint' => 'https://evil.example/x'])[0], 422);
    pn_eq(pn_route('POST', '/api/me/push/unsubscribe', ['endpoint' => 'https://web.push.apple.com/QGx'])[0], 200);
    pn_eq(count(pn_ps_subs($c)), 4, 'чужую подписку не удалить');
    pn_eq(pn_route('POST', '/api/me/push/unsubscribe', ['endpoint' => 'https://web.push.apple.com/new'])[0], 200);
    pn_eq(pn_ps_subs($c2), ['https://fcm.googleapis.com/fcm/send/abc']);
    unset($_SERVER['HTTP_X_CSRF']);
    pn_eq(pn_route('POST', '/api/me/push/subscribe', ['endpoint' => 'https://web.push.apple.com/new'])[0], 403, 'без CSRF');
});
pn_t('ответ 410 → подписка удалена', function () {
    $c = pn_ps_fixture();
    foreach (['https://fcm.googleapis.com/fcm/send/a', 'https://fcm.googleapis.com/fcm/send/b', 'https://fcm.googleapis.com/fcm/send/c'] as $e) push_subscribe($c, $e, 'ua');
    $subs = pn_db()->query('select * from push_subscriptions order by id')->fetchAll();
    $GLOBALS['PN_HTTP_CODE'] = 410; pn_eq(push_send($subs[0], 1_000_000), 410);
    $GLOBALS['PN_HTTP_CODE'] = 404; push_send($subs[1], 1_000_000);
    $GLOBALS['PN_HTTP_CODE'] = 500; push_send($subs[2], 1_000_000);
    pn_eq(pn_ps_subs($c), ['https://fcm.googleapis.com/fcm/send/c'], '404 и 410 — удалены, 500 — остаётся');
    pn_eq((int) pn_db()->query('select failed from push_subscriptions')->fetchColumn(), 1);
});
pn_t('notify_send: push по всем подпискам при notify_push=1', function () {
    $c = pn_ps_fixture();
    push_subscribe($c, 'https://fcm.googleapis.com/fcm/send/a', 'ua'); push_subscribe($c, 'https://web.push.apple.com/b', 'ua');
    $id = notify($c, 'doc', 'Новый документ', 'Смета', '/kabinet/sdelka/1/', 1_000_000);
    pn_eq(array_column($GLOBALS['PN_HTTP_LOG'], 'url'), ['https://fcm.googleapis.com/fcm/send/a', 'https://web.push.apple.com/b'], 'по всем подпискам, Telegram не подключён');
    pn_eq((int) pn_db()->query("select sent_push from notifications where id = $id")->fetchColumn(), 1);
    pn_ok(!str_contains(implode('', array_column($GLOBALS['PN_HTTP_LOG'], 'body')), 'Смета'), 'содержимое не уходит в push-сервис');
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP_CODE'] = 500;
    $id = notify($c, 'doc', 'Ещё', '', '/kabinet/', 1_000_000);
    pn_eq(pn_db()->query("select sent_push, attempts from notifications where id = $id")->fetch(PDO::FETCH_NUM), [0, 1], 'не дошло — повтор по cron');
    $GLOBALS['PN_HTTP_CODE'] = 201; notify_pending();
    pn_eq((int) pn_db()->query("select sent_push from notifications where id = $id")->fetchColumn(), 1, 'cron дослал');
    $GLOBALS['PN_HTTP_LOG'] = [];
    pn_db()->exec("update clients set notify_push = 0 where id = $c");
    $id = notify($c, 'doc', 'Выключено', '', '/kabinet/', 1_000_000);
    pn_eq([(int) pn_db()->query("select sent_push from notifications where id = $id")->fetchColumn(), count($GLOBALS['PN_HTTP_LOG'])], [2, 0], 'выключено в профиле');
    $c2 = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    pn_eq((int) pn_db()->query('select sent_push from notifications where id = ' . notify($c2, 'doc', 'X', '', '/kabinet/', 1_000_000))->fetchColumn(), 2, 'нет подписок');
    pn_db()->exec("delete from settings where key in ('vapid_public', 'vapid_private')");
    pn_db()->exec("update clients set notify_push = 1 where id = $c"); $GLOBALS['PN_HTTP_LOG'] = [];
    $id = notify($c, 'doc', 'Без ключей', '', '/kabinet/', 1_000_000);
    pn_eq([(int) pn_db()->query("select sent_push from notifications where id = $id")->fetchColumn(), count($GLOBALS['PN_HTTP_LOG'])], [2, 0], 'нет ключей VAPID — канала нет');
});
pn_t('манифест: start_url /kabinet/?src=pwa, scope /, иконки 192 и 512 maskable, ярлыки', function () {
    $pub = dirname(__DIR__) . '/public';
    $m = json_decode((string) file_get_contents("$pub/manifest.webmanifest"), true);
    pn_ok(is_array($m), 'манифест — JSON');
    pn_eq([$m['name'], $m['short_name'], $m['start_url'], $m['scope'], $m['display'], $m['lang']],
        ['Платформа недвижимости', 'Платформа', '/kabinet/?src=pwa', '/', 'standalone', 'ru']);
    pn_eq([$m['theme_color'], $m['background_color']], ['#0E0E0F', '#0E0E0F']);
    $have = [];
    foreach ($m['icons'] as $i) {
        [$w, $h] = getimagesize($pub . $i['src']);
        pn_eq("{$w}x{$h}", $i['sizes'], $i['src']);
        $have[] = $i['sizes'] . ' ' . $i['purpose'];
    }
    foreach (['192x192 any', '192x192 maskable', '512x512 any', '512x512 maskable'] as $need) pn_ok(in_array($need, $have, true), "иконка $need");
    pn_eq(array_column($m['shortcuts'], 'name'), ['Избранное', 'Записи']);
    pn_eq(array_column($m['shortcuts'], 'url'), ['/kabinet/izbrannoe/?src=pwa', '/kabinet/zapisi/?src=pwa']);
    foreach ($m['shortcuts'] as $s) pn_ok(is_file($pub . $s['icons'][0]['src']), 'иконка ярлыка');
});
pn_t('sw.js не кэширует /api/me/, /kabinet/fajl/, /admin/', function () {
    pn_ps_fixture(false);
    [$code, $h, $js] = pn_route('GET', '/sw.js');
    pn_eq($code, 200);
    pn_ok(str_starts_with($h['Content-Type'], 'application/javascript'), 'тип — скрипт');
    pn_eq($h['Cache-Control'] ?? '', 'no-cache', 'браузер проверяет обновление каждый раз');
    pn_ok(preg_match("~NO_CACHE = (\[.*?\]);~", $js, $m) === 1, 'список исключений');
    $no = json_decode($m[1], true);
    foreach (['/api/', '/kabinet/fajl/', '/admin'] as $p) pn_ok(in_array($p, $no, true), "не кэшируется $p");
    pn_ok(preg_match("~SHELL = (\[.*?\]);~", $js, $m) === 1, 'список оболочки');
    $shell = json_decode($m[1], true);
    foreach (['/offline.html', '/manifest.webmanifest'] as $f) pn_ok(in_array($f, $shell, true), "в оболочке $f");
    foreach (['/assets/css/kabinet.css', '/assets/js/kabinet.js', '/assets/js/pwa.js'] as $f)                 // те же адреса с версией, что и на страницах
        pn_ok(in_array(pn_asset_v($f), $shell, true) && str_contains(pn_asset_v($f), '?v='), "в оболочке $f с версией");
    foreach ($shell as $f) pn_ok(!preg_match('~^/(api|admin|kabinet)/~', $f), "в оболочке нет личных страниц: $f");
    pn_ok(preg_match("~VERSION = '([0-9a-f]{12})'~", $js, $v) === 1, 'версия кэша — хеш');
    pn_eq(pn_sw_version(), $v[1], 'версия стабильна');
    $tmp = __DIR__ . '/_tmp/sw-shell.css'; @mkdir(dirname($tmp), 0777, true);
    file_put_contents($tmp, 'a{}'); $a = pn_sw_hash([$tmp], '');
    file_put_contents($tmp, 'b{}'); pn_ok(pn_sw_hash([$tmp], '') !== $a, 'файл оболочки изменился — версия новая');
    pn_ok(pn_sw_hash([$tmp], '+7 900') !== pn_sw_hash([$tmp], '+7 901'), 'телефон на экране «Нет сети» входит в версию');
    unlink($tmp);
    [$code, $h, $html] = pn_route('GET', '/offline.html');
    pn_eq($code, 200);
    pn_ok(str_contains($html, 'Нет сети') && str_contains($html, 'tel:'), 'экран без сети: заголовок и звонок');
    pn_eq(preg_match_all('~<script~i', $html), 1, 'один встроенный скрипт — список сохранённых экранов'); pn_ok(!preg_match('~<script[^>]+src=~i', $html), 'без внешних скриптов');
});
pn_t('head: на сайте /manifest.webmanifest и pwa.js; в витрине — прежний манифест', function () {
    pn_ps_fixture(false);
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    try {
        $html = pn_route('GET', '/')[2];
        pn_ok(str_contains($html, '<link rel="manifest" href="manifest.webmanifest">'), 'манифест в корне (путь относительный — через <base>, как у всего сайта)');
        pn_eq(substr_count($html, 'name="theme-color"'), 1, 'theme-color один (у сайта свой светлый — из SEO-шапки)');
        pn_ok(str_contains($html, 'assets/js/pwa.js'), 'pwa.js');
        pn_ok(!str_contains($html, 'site.webmanifest'), 'старый манифест не подключён');
        pn_ok(preg_match('~href="assets/css/site\.css\?v=[0-9a-f]{8}"~', $html) === 1, 'стили сайта — с версией по содержимому');
        pn_ok(!preg_match('~(?:href|src)="[^"?]*assets/(?:css|js)/[^"?]+\.(?:css|js)"~', $html), 'нет стилей и скриптов без версии');
        $kb = pn_route('GET', '/kabinet/vhod/')[2];
        pn_ok(preg_match('~src="/assets/js/kabinet\.js\?v=([0-9a-f]{8})"~', $kb, $v) === 1 && $v[1] === substr(md5_file(dirname(__DIR__) . '/public/assets/js/kabinet.js'), 0, 8), 'скрипт кабинета — версия = хеш файла');
        pn_ok(str_contains($kb, '<link rel="manifest" href="/manifest.webmanifest">') && str_contains($kb, '/assets/js/pwa.js'), 'кабинет — тоже');
        $csp = pn_security_headers('/kabinet/', true)['Content-Security-Policy'];
        pn_ok(str_contains($csp, "manifest-src 'self'") && str_contains($csp, "worker-src 'self'"), 'CSP кабинета разрешает манифест и сервис-воркер');
        $GLOBALS['PN_DEMO'] = true; $GLOBALS['PN_CONFIG_RESET'] = true;
        $demo = pn_route('GET', '/')[2];
        pn_ok(str_contains($demo, 'assets/icons/site.webmanifest'), 'витрина — прежний манифест');
        pn_ok(!str_contains($demo, 'pwa.js') && !str_contains($demo, '"manifest.webmanifest"'), 'в витрине нет сервис-воркера');
    } finally { $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }
});
