<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Кириллический домен (платформа.com, адреса в .рф): в настройку можно вписать как есть или в punycode.
// Для адресов (ссылки, sitemap, вебхук Telegram, push, почта) — ASCII (xn--…), людям (подвал, политика) — по-русски.
// Своё преобразование: расширения intl на хостинге может не быть. Эталоны — встроенный кодек idna в Python.
$GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
function pn_idn_env(array $over): array {                                       // окружение сервера для check_server, всё в порядке
    $now = 1_000_000;
    return array_replace([
        'php' => '8.3.1', 'sqlite' => '3.45.1', 'ext' => ['pdo_sqlite' => true], 'webp' => true, 'http2' => true, 'https_out' => true, 'https_site' => true,
        'writable' => ['data' => true, 'uploads' => true, 'private' => true], 'domain' => '', 'host' => null,
        'tg' => true, 'tg_bot' => false, 'vapid' => true, 'now' => $now, 'cron' => [],
    ], $over);
}

pn_t('IDN: в punycode и обратно — по эталонам', function () {
    $v = ['платформа.com' => 'xn--80aa5afjdkos.com', 'пример.рф' => 'xn--e1afmkfd.xn--p1ai', 'bücher.de' => 'xn--bcher-kva.de',
          'ёлка-дом.рф' => 'xn----7sbnvekn0m.xn--p1ai', 'недвижимость-екатеринбург.рф' => 'xn----8sbdbibgdbgvbez1ajnl7bdlwe3a8s.xn--p1ai',
          'p.forma196.ru' => 'p.forma196.ru'];
    foreach ($v as $u => $a) {
        pn_eq(pn_idn_ascii($u), $a, $u);
        pn_eq(pn_idn_unicode($a), $u, $a);
    }
    pn_eq(pn_idn_unicode('xn--мусор.com'), 'xn--мусор.com', 'битый punycode остаётся как есть');
});
pn_t('домен из настройки: регистр, https://, слеш, точка в конце; мусор — пусто', function () {
    foreach (['платформа.com', 'Платформа.COM', 'https://платформа.com/', 'платформа.com.', ' xn--80aa5afjdkos.com ', 'https://ПЛАТФОРМА.com/kabinet/'] as $in)
        pn_eq(pn_domain(['domain' => $in]), 'xn--80aa5afjdkos.com', $in);
    pn_eq(pn_domain_label(['domain' => 'xn--80aa5afjdkos.com']), 'платформа.com');
    pn_eq(pn_domain(['domain' => 'не домен']), '');
    pn_eq(pn_domain([]), '');
});
pn_t('адреса сайта — в ASCII: sitemap, robots, вебхук Telegram без intl, отправитель писем', function () {
    pn_test_db(); pn_setting_set('domain', 'платформа.com');
    pn_eq(pn_site_url(Repo::settingsAll()), 'https://xn--80aa5afjdkos.com/');
    [, , $robots] = pn_route('GET', '/robots.txt');
    pn_ok(str_contains($robots, 'Sitemap: https://xn--80aa5afjdkos.com/sitemap.xml'), $robots);
    [, , $map] = pn_route('GET', '/sitemap.xml');
    pn_ok(str_contains($map, '<loc>https://xn--80aa5afjdkos.com/') && !preg_match('~[^\x00-\x7f]~', $map), 'в sitemap только ASCII');
    pn_setting_set('tg_token', 'T0K'); $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b, $o = []) { $GLOBALS['PN_HTTP_LOG'][] = $b; return [200, '{"ok":true,"result":true}']; };
    pn_eq(tg_webhook_set()['url'], 'https://xn--80aa5afjdkos.com/tg/hook/');
    pn_eq(json_decode($GLOBALS['PN_HTTP_LOG'][0], true)['url'], 'https://xn--80aa5afjdkos.com/tg/hook/');
    unset($GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_LOG']);
    pn_eq(pn_mail_from(Repo::settingsAll()), 'noreply@xn--80aa5afjdkos.com');
});
pn_t('людям — по-русски: подвал и политика ПДн, даже если в настройке punycode', function () {
    pn_test_db(); pn_setting_set('domain', 'xn--80aa5afjdkos.com');
    pn_eq(pn_operator(Repo::settingsAll())['domain'], 'платформа.com');
    [, , $html] = pn_route('GET', '/privacy/');
    pn_ok(str_contains($html, 'платформа.com') && !str_contains($html, '>xn--'), 'в тексте политики — платформа.com');
});
pn_t('проверка сервера: сайт открыт по xn--…, в настройке кириллица — домен совпадает', function () {
    pn_test_db();
    $c = check_server(pn_idn_env(['domain' => 'платформа.com', 'host' => 'xn--80aa5afjdkos.com']));
    pn_ok(array_values(array_filter($c, fn($x) => $x['name'] === 'Домен в настройках'))[0]['ok'], 'Host от браузера — punycode');
    $c = check_server(pn_idn_env(['domain' => 'платформа.com', 'host' => 'www.xn--80aa5afjdkos.com']));
    pn_ok(array_values(array_filter($c, fn($x) => $x['name'] === 'Домен в настройках'))[0]['ok'], 'и с www');
    $rows = pn_admin_server_check(['domain' => 'Платформа.com'], 'xn--80aa5afjdkos.com', 1_000_000);
    pn_ok($rows[0][1], 'Обзор админки: совпадает');
    $rows = pn_admin_server_check(['domain' => 'платформа.com'], 'u1234567.isp.regruhosting.ru', 1_000_000);
    pn_ok(!$rows[0][1] && str_contains($rows[0][2], 'платформа.com'), 'не совпадает — в подсказке домен по-русски');
});
