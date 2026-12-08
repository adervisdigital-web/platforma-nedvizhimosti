<?php
require_once __DIR__ . '/../app/bootstrap.php';
// До запуска сайт на настоящем домене скрыт от поисковиков (галочка в настройках): демо-квартиры не попадают в Яндекс и Google.
$GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;

pn_t('«Скрыть от поисковиков»: robots.txt закрыт, у всех ответов X-Robots-Tag noindex; без галочки — как обычно', function () {
    pn_test_db(); pn_setting_set('domain', 'платформа.com'); pn_setting_set('site_noindex', true);
    [, $h, $robots] = pn_route('GET', '/robots.txt');
    pn_eq(trim($robots), "User-agent: *\nDisallow: /");
    foreach (['/', '/kvartiry/', '/privacy/', '/sitemap.xml'] as $p) {
        [$code, $h] = pn_route('GET', $p);
        pn_eq([$code, $h['X-Robots-Tag'] ?? ''], [200, 'noindex, nofollow'], $p);
    }
    pn_setting_set('site_noindex', false);
    [, , $robots] = pn_route('GET', '/robots.txt');
    pn_ok(str_contains($robots, 'Disallow: /admin/') && str_contains($robots, 'Sitemap: https://xn--80aa5afjdkos.com/sitemap.xml'), $robots);
    [, $h] = pn_route('GET', '/');
    pn_ok(!isset($h['X-Robots-Tag']), 'после запуска главная индексируется');
});
pn_t('галочка есть в настройках админки', function () {
    pn_ok((pn_settings_fields()['site_noindex']['type'] ?? '') === 'bool');
});
