<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
// 04.12, к запуску: подтверждение сайта в Яндекс Вебмастере и Google Search Console — код из их кабинета вписывают в админке
// (Настройки → «Поисковики»), сайт выводит метатеги на страницах сайта (не в кабинете и админке). Только безопасные символы.
function pn_wm_fixture(): void { pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }

pn_t('поисковики: коды из настроек — метатеги на страницах сайта; пусто — нет; кабинет — нет', function () {
    pn_wm_fixture();
    pn_ok(!str_contains(pn_route('GET', '/')[2], 'yandex-verification'), 'пусто — нет');
    pn_setting_set('yandex_verification', 'a1b2c3d4e5f60718'); pn_setting_set('google_verification', 'Abc_DEF-123xyz');
    foreach (['/', '/kvartiry/'] as $p) {
        $h = pn_route('GET', $p)[2];
        pn_ok(str_contains($h, '<meta name="yandex-verification" content="a1b2c3d4e5f60718">'), "Яндекс: $p");
        pn_ok(str_contains($h, '<meta name="google-site-verification" content="Abc_DEF-123xyz">'), "Google: $p");
    }
    pn_ok(!str_contains(pn_route('GET', '/kabinet/vhod/')[2], 'verification'), 'кабинет — нет');
    pn_setting_set('yandex_verification', '"><script>alert(1)</script>');
    pn_ok(!str_contains(pn_route('GET', '/')[2], '<script>alert'), 'мусор не выводится');
});
pn_t('поисковики: в админке — код или весь метатег (берём content), мусор — ошибка', function () {
    pn_wm_fixture();
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['wmb', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
    $_SESSION = []; Auth::login('wmb', 'Верный-пароль-1');
    $post = ['do' => 'save', 'phone' => '+7 965 500-29-18', 'renovation_prices' => '20000;45000;80000', 'mortgage_programs' => 'Семейная | 6', '_csrf' => csrf_token()];
    pn_route('POST', '/admin/settings', $post + ['yandex_verification' => '<meta name="yandex-verification" content="a1b2c3d4e5f60718" />', 'google_verification' => ' Abc_DEF-123xyz ']);
    pn_eq([(string) pn_setting_get('yandex_verification'), (string) pn_setting_get('google_verification')], ['a1b2c3d4e5f60718', 'Abc_DEF-123xyz'], 'из метатега — код');
    [, , $h] = pn_route('POST', '/admin/settings', $post + ['yandex_verification' => 'код с пробелами!']);
    pn_ok(str_contains($h, 'Код подтверждения — латиница, цифры'), 'ошибка');
});
pn_t('поисковики: код с сервера (cli webmaster:set yandex|google) — код или весь метатег, мусор — ошибка, в журнал', function () {
    pn_wm_fixture();
    pn_eq(pn_verification_set('bing', 'abc123def'), 'Поисковик: yandex или google');
    pn_eq(pn_verification_set('yandex', '<script>'), 'Код подтверждения — латиница, цифры, «-» и «_»: скопируйте его из content="…"');
    pn_eq(pn_verification_set('yandex', '<meta name="yandex-verification" content="a1b2c3d4e5f60718" />'), '');
    pn_eq(Repo::settingsAll()['yandex_verification'], 'a1b2c3d4e5f60718');
    pn_ok(str_contains(pn_route('GET', '/')[2], '<meta name="yandex-verification" content="a1b2c3d4e5f60718">'), 'метатег на главной');
    pn_eq((int) pn_db()->query("select count(*) from audit where action = 'verification'")->fetchColumn(), 1, 'журнал');
});
