<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Аудит 2026-12-04, S3/S6/S10: скачивание фидов и картинок по ссылкам из чужого фида.
// S6 — ссылки на внутренние адреса (127.0.0.1, 10.x, 169.254.169.254 — метаданные облака, localhost) не скачиваем, в том числе через редирект.
// S3 — «бомба» сжатия: считаем распакованные байты, а не только пришедшие по сети.
// S10 — без LIBXML_PARSEHUGE, фид с DOCTYPE (сущности, «миллиард смешков») не принимается.

pn_t('скачивание: внутренние и служебные адреса отклоняются, внешние — закрепляются за проверенным IP', function () {
    $GLOBALS['PN_RESOLVE'] = fn(string $host) => ['localhost' => ['127.0.0.1'], 'evil.test' => ['93.184.216.34', '10.0.0.7'],
        'ok.test' => ['93.184.216.34'], 'meta.test' => ['169.254.169.254'], 'none.test' => []][$host] ?? (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : []);
    try {
        foreach (['http://127.0.0.1/feed.xml', 'http://localhost:8080/', 'http://10.1.2.3/a.jpg', 'http://192.168.0.1/', 'http://172.16.5.5/',
                  'http://169.254.169.254/latest/meta-data/', 'http://meta.test/', 'http://0.0.0.0/', 'http://[::1]/', 'http://evil.test/x.jpg',
                  'http://100.64.0.1/', 'http://none.test/', 'ftp://ok.test/', 'http:///x', 'http://user@127.0.0.1@ok.test/'] as $u) {
            $err = '';
            try { pn_fetch_target($u); } catch (Throwable $e) { $err = $e->getMessage(); }
            pn_ok($err !== '', "отклонён: $u");
        }
        pn_eq(pn_fetch_target('https://ok.test/feed.xml'), ['host' => 'ok.test', 'port' => 443, 'ip' => '93.184.216.34'], 'внешний адрес');
        pn_eq(pn_fetch_target('http://ok.test:8081/a.jpg')['port'], 8081, 'порт');
    } finally { unset($GLOBALS['PN_RESOLVE']); }
});

pn_t('скачивание: распакованные байты считаются — сжатая «бомба» обрывается на пределе', function () {
    $f = tempnam(sys_get_temp_dir(), 'pnw'); $fh = fopen($f, 'wb'); $n = 0;
    $w = pn_fetch_writer($fh, 1000, $n);
    pn_eq($w(null, str_repeat('a', 600)), 600, 'первый кусок записан');
    pn_eq($w(null, str_repeat('a', 600)), 0, 'перебор предела — 0, curl обрывает загрузку');
    fclose($fh); pn_eq(filesize($f), 600, 'лишнее не записано'); @unlink($f);
    $src = file_get_contents(pn_config()['root'] . '/app/feeds.php');
    pn_ok(str_contains($src, 'CURLOPT_WRITEFUNCTION') && !str_contains($src, 'CURLOPT_FILE =>'), 'запись — через счётчик');
    pn_ok(str_contains($src, 'CURLOPT_FOLLOWLOCATION => false') && str_contains($src, 'CURLOPT_RESOLVE'), 'редиректы — вручную, с проверкой каждого адреса');
});

pn_t('фид: DOCTYPE не принимается, LIBXML_PARSEHUGE не используется', function () {
    $f = tempnam(sys_get_temp_dir(), 'pnx');
    file_put_contents($f, '<?xml version="1.0"?><!DOCTYPE realty-feed [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]>'
        . '<realty-feed><offer internal-id="1"><type>продажа</type><category>квартира</category><description>&b;</description></offer></realty-feed>');
    $err = '';
    try { foreach (pn_feed_iter($f) as $x) {} } catch (Throwable $e) { $err = $e->getMessage(); }
    @unlink($f);
    pn_ok(str_contains($err, 'DOCTYPE'), 'ошибка про DOCTYPE: ' . $err);
    pn_ok(!str_contains(file_get_contents(pn_config()['root'] . '/app/feeds.php'), 'LIBXML_PARSEHUGE'), 'без PARSEHUGE');
});

pn_t('скачивание: пробелы и обратные слеши в адресе — отклоняются (curl и PHP поняли бы адрес по-разному)', function () {
    $GLOBALS['PN_RESOLVE'] = fn(string $h) => ['93.184.216.34'];
    try {
        foreach (["http://ok.test\\@127.0.0.1/", "http://ok.test\\127.0.0.1/", "http://ok.test /a.jpg", "http://ok.test/a b.jpg"] as $u) {
            $err = ''; try { pn_fetch_target($u); } catch (Throwable $e) { $err = $e->getMessage(); }
            pn_ok($err !== '', 'отклонён: ' . $u);
        }
    } finally { unset($GLOBALS['PN_RESOLVE']); }
});
