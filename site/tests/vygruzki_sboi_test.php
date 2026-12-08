<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/feeds_test.php';          // feed_fake_fetch, feed_test_setup, feed_apt (файл идёт раньше по алфавиту)
// 08.12: выгрузка не загружается 3 дня — её квартиры снимаются с сайта (старые цены не показываем), в Telegram — одно сообщение;
// загрузилась — квартиры возвращаются сами, тоже с сообщением. После неудачи — новая попытка через 3 часа, а не через 20.

const VS_T0 = 1_800_000_000;
const VS_ALERT = '-1001111111111';
const VS_LEADS = '-1002222222222';
function vs_setup(array $tg = ['tg_token' => 'T', 'tg_chat_id' => VS_LEADS, 'tg_alert_chat' => VS_ALERT], int $code = 200): int {
    $fid = feed_test_setup();
    foreach ($tg as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) use ($code) {
        $GLOBALS['PN_HTTP_LOG'][] = [basename((string) $url), json_decode((string) $body, true)];
        return [$code, $code === 200 ? '{"ok":true,"result":{"message_id":5}}' : '{"ok":false,"description":"Bad Request: chat not found"}'];
    };
    $GLOBALS['PN_NOW'] = VS_T0;
    return $fid;
}
function vs_done(): void { unset($GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_LOG'], $GLOBALS['PN_NOW']); }
// Сообщения в Telegram с последнего вызова: [[chat_id, text], …]
function vs_sent(): array {
    $o = array_values(array_map(fn($x) => [$x[1]['chat_id'] ?? '', $x[1]['text'] ?? ''], array_filter($GLOBALS['PN_HTTP_LOG'], fn($x) => $x[0] === 'sendMessage')));
    $GLOBALS['PN_HTTP_LOG'] = [];
    return $o;
}
function vs_pub(string $ext): int { return (int) feed_apt($ext)['published']; }
function vs_feed(int $fid): array { return pn_db()->query("select * from feeds where id = $fid")->fetch(); }
function vs_run_at(int $fid, int $at, bool $ok): array {
    $GLOBALS['PN_NOW'] = $at;
    feed_fake_fetch(null, $ok ? [] : ['feed.test']);
    return pn_feed_import($fid);
}
// 101 — обычная квартира проверенного застройщика; 102 — менеджер сам снял с сайта; 103 — непроверенный застройщик, но менеджер сам включил.
function vs_manual(): void {
    $db = pn_db();
    $db->prepare("update apartments set feed_manual = 1, published = 0 where external_id like '%:102'")->execute();
    $db->prepare("update apartments set feed_manual = 1, published = 1 where external_id like '%:103'")->execute();
}

pn_t('выгрузки, сбой: 3 дня без загрузки — квартиры сняты, одно сообщение; загрузилась — вернулись', function () {
    try {
        $fid = vs_setup();
        vs_run_at($fid, VS_T0, true); vs_manual();
        pn_eq([vs_pub('101'), vs_pub('102'), vs_pub('103')], [1, 0, 1]);
        vs_sent();
        foreach ([1, 2] as $d) {
            $s = vs_run_at($fid, VS_T0 + $d * 86400, false);
            pn_ok($s['error'] !== null, 'загрузка падает');
            pn_eq([vs_pub('101'), vs_pub('103')], [1, 1], "день $d — квартиры ещё на сайте");
        }
        pn_eq(vs_sent(), [], 'до 3 дней — молчим');
        pn_eq(vs_feed($fid)['stale_at'], null);

        $s = vs_run_at($fid, VS_T0 + 3 * 86400 + 600, false);
        pn_eq($s['stale'], 'hid');
        pn_eq([vs_pub('101'), vs_pub('102'), vs_pub('103')], [0, 0, 0], 'все сняты, в том числе включённая менеджером');
        $f = vs_feed($fid);
        pn_ok($f['stale_at'] !== null, 'отметка снятия'); pn_eq((int) $f['stale_told'], 1);
        pn_ok(str_starts_with($f['last_status'], 'Ошибка: ') && str_contains($f['last_status'], 'Квартиры выгрузки сняты с сайта'), $f['last_status']);
        $m = vs_sent();
        pn_eq(count($m), 1); pn_eq($m[0][0], VS_ALERT, 'в чат для сбоев');
        pn_ok(str_contains($m[0][1], '«Тестовый фид»') && str_contains($m[0][1], 'не загружается 3 дня') && str_contains($m[0][1], '(2)')
            && str_contains($m[0][1], 'HTTP 404'), $m[0][1]);

        vs_run_at($fid, VS_T0 + 3 * 86400 + 4 * 3600, false);
        pn_eq(vs_sent(), [], 'повторно не пишем');
        pn_eq(vs_pub('101'), 0);
        pn_feed_visibility();
        pn_eq(vs_pub('101'), 0, 'пересчёт видимости (смена застройщика, настроек) не возвращает квартиры');

        $s = vs_run_at($fid, VS_T0 + 4 * 86400, true);
        pn_eq($s['error'], null); pn_eq($s['stale'], 'back');
        pn_eq([vs_pub('101'), vs_pub('102'), vs_pub('103')], [1, 0, 1], 'вернулись как были: снятая менеджером — снята, включённая им — на сайте');
        $f = vs_feed($fid);
        pn_eq([$f['stale_at'], (int) $f['stale_told']], [null, 0]);
        pn_ok(str_contains($f['last_status'], 'квартиры вернулись на сайт'), $f['last_status']);
        pn_eq((int) pn_db()->query("select count(*) from apartments where feed_stale_hid = 1")->fetchColumn(), 0);
        $m = vs_sent();
        pn_eq(count($m), 1); pn_ok(str_contains($m[0][1], 'снова загружается') && str_contains($m[0][1], '(2)'), $m[0][1]);

        vs_run_at($fid, VS_T0 + 5 * 86400, true);
        pn_eq(vs_sent(), [], 'дальше обычные загрузки — без сообщений');
    } finally { vs_done(); }
});

pn_t('выгрузки, сбой: сообщение не ушло — повторяем при следующей попытке', function () {
    try {
        $fid = vs_setup(code: 400);
        vs_run_at($fid, VS_T0, true);
        vs_run_at($fid, VS_T0 + 3 * 86400 + 60, false);
        pn_eq(vs_pub('101'), 0, 'квартиры сняты, даже если Telegram не ответил');
        pn_eq((int) vs_feed($fid)['stale_told'], 0);
        pn_eq(count(vs_sent()), 1);
        $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = [basename((string) $url), json_decode((string) $body, true)]; return [200, '{"ok":true,"result":{"message_id":6}}']; };
        $s = vs_run_at($fid, VS_T0 + 3 * 86400 + 4 * 3600, false);
        pn_eq($s['stale'], 'retell');
        $m = vs_sent(); pn_eq(count($m), 1); pn_ok(str_contains($m[0][1], 'не загружается 3 дня'), $m[0][1]);
        pn_eq((int) vs_feed($fid)['stale_told'], 1);
        vs_run_at($fid, VS_T0 + 3 * 86400 + 8 * 3600, false);
        pn_eq(vs_sent(), []);
    } finally { vs_done(); }
});

pn_t('выгрузки, сбой: чат для сбоев не задан — пишем в чат заявок; бота нет — молча, но квартиры снимаем', function () {
    try {
        $fid = vs_setup(['tg_token' => 'T', 'tg_chat_id' => '1002222222222', 'tg_alert_chat' => '']);
        vs_run_at($fid, VS_T0, true);
        vs_run_at($fid, VS_T0 + 3 * 86400 + 60, false);
        $m = vs_sent(); pn_eq(count($m), 1); pn_eq($m[0][0], VS_LEADS, 'chat_id без минуса исправлен');

        $fid = vs_setup(['tg_token' => '', 'tg_chat_id' => VS_LEADS, 'tg_alert_chat' => VS_ALERT]);
        vs_run_at($fid, VS_T0, true);
        vs_run_at($fid, VS_T0 + 3 * 86400 + 60, false);
        pn_eq(vs_sent(), []); pn_eq(vs_pub('101'), 0);
    } finally { vs_done(); }
});

pn_t('выгрузки, сбой: ни разу не загружалась — не «зависшая»; выключенную и без сбоя не трогаем', function () {
    try {
        $fid = vs_setup();
        $s = vs_run_at($fid, VS_T0 + 10 * 86400, false);
        pn_eq($s['stale'], null); pn_eq(vs_feed($fid)['stale_at'], null); pn_eq(vs_sent(), []);
        vs_run_at($fid, VS_T0 + 11 * 86400, true);
        $s = vs_run_at($fid, VS_T0 + 11 * 86400 + 2 * 86400, true);
        pn_eq($s['stale'], null, 'загрузки без ошибок — не зависла, как бы редко ни шли');
        pn_eq(vs_pub('101'), 1);
    } finally { vs_done(); }
});

pn_t('выгрузки, сбой: после неудачи — новая попытка через 3 часа, после удачи — через 20', function () {
    try {
        $fid = vs_setup();
        vs_run_at($fid, VS_T0, true);
        $GLOBALS['PN_NOW'] = VS_T0 + 4 * 3600;
        pn_eq(array_keys(pn_feeds_run()['feeds']), [], 'удачно 4 часа назад — ждём');
        $GLOBALS['PN_NOW'] = VS_T0 + 21 * 3600; feed_fake_fetch(null, ['feed.test']);
        pn_eq(array_keys(pn_feeds_run()['feeds']), [$fid], 'через 21 час — загружаем (и падаем)');
        $GLOBALS['PN_NOW'] = VS_T0 + 23 * 3600;
        pn_eq(array_keys(pn_feeds_run()['feeds']), [], 'через 2 часа после сбоя — рано');
        $GLOBALS['PN_NOW'] = VS_T0 + 24 * 3600 + 60;
        pn_eq(array_keys(pn_feeds_run()['feeds']), [$fid], 'через 3 часа после сбоя — снова');
    } finally { vs_done(); }
});

pn_t('выгрузки, сбой: менеджер сам включил квартиру во время сбоя — его решение важнее', function () {
    try {
        $fid = vs_setup();
        vs_run_at($fid, VS_T0, true); vs_manual();
        vs_run_at($fid, VS_T0 + 3 * 86400 + 60, false);
        pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['vsboss', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
        $_SESSION = []; pn_eq(Auth::login('vsboss', 'Верный-пароль-1'), true);
        $id3 = (int) feed_apt('103')['id']; $id1 = (int) feed_apt('101')['id'];
        pn_eq(pn_route('POST', "/admin/apartments/$id3", ['do' => 'unpublish', '_csrf' => csrf_token()])[0], 302);
        pn_eq(pn_route('POST', "/admin/apartments/$id1", ['do' => 'publish', '_csrf' => csrf_token()])[0], 302);
        pn_eq((int) feed_apt('103')['feed_stale_hid'], 0);
        vs_run_at($fid, VS_T0 + 3 * 86400 + 4 * 3600, false);
        pn_eq([vs_pub('101'), vs_pub('103')], [1, 0], 'во время сбоя — как решил менеджер');
        vs_run_at($fid, VS_T0 + 4 * 86400, true);
        pn_eq([vs_pub('101'), vs_pub('103')], [1, 0], 'снятая менеджером во время сбоя — не возвращается');
        $_SESSION = [];
    } finally { vs_done(); }
});

pn_t('выгрузки, сбой: «Обзор» админки и список выгрузок', function () {
    try {
        pn_test_db();
        pn_eq(pn_admin_feeds_check(), [], 'выгрузок нет — пункта нет');
        $fid = vs_setup();
        vs_run_at($fid, VS_T0, true);
        pn_eq(pn_admin_feeds_check()[0][1], true);
        vs_run_at($fid, VS_T0 + 3 * 86400 + 60, false);
        [$lab, $ok, $hint] = pn_admin_feeds_check()[0];
        pn_eq($ok, false); pn_ok(str_contains($hint, '«Тестовый фид»'), $hint);
        pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['vsadm', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
        $_SESSION = []; pn_eq(Auth::login('vsadm', 'Верный-пароль-1'), true);
        [$code, , $h] = pn_route('GET', '/admin/feeds');
        pn_eq($code, 200); pn_ok(str_contains($h, 'квартиры сняты'), 'метка в списке выгрузок');
        [$code, , $h] = pn_route('GET', '/admin/overview');
        pn_eq($code, 200); pn_ok(str_contains($h, 'Выгрузки квартир загружаются') && str_contains($h, 'Не загружаются 3 дня'), 'пункт в «Обзоре»');
        $_SESSION = [];
    } finally { vs_done(); }
});
