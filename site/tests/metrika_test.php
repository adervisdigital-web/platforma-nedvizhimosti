<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
// 04.12, подготовка к запуску: Яндекс Метрика включается номером счётчика в админке (Настройки → «Аналитика»).
// Только на страницах сайта (не в кабинете и админке), не в витрине; скрипт — своим файлом metrika.js (CSP без встроенных скриптов),
// адрес mc.yandex.ru — в script-src только когда счётчик включён. Цели: lead и lead_<вид> (заявка ушла), phone, messenger.
function pn_ym_fixture(string $id = ''): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    pn_setting_set('metrika_id', $id);
}

pn_t('Метрика выключена (пусто): ни скрипта, ни mc.yandex.ru в CSP', function () {
    pn_ym_fixture('');
    pn_eq(pn_metrika_id(), '');
    pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'metrika.js'), 'страница');
    pn_ok(!str_contains(pn_security_headers('/kvartiry/', true)['Content-Security-Policy'], 'mc.yandex'), 'CSP');
});

pn_t('Метрика включена: скрипт со счётчиком на страницах сайта и mc.yandex.ru в CSP; в кабинете и админке — нет', function () {
    pn_ym_fixture('98765432');
    pn_eq(pn_metrika_id(), '98765432');
    foreach (['/', '/kvartiry/', '/doma/', '/ipoteka/', '/privacy/'] as $p)
        pn_ok(preg_match('~<script src="assets/js/metrika\.js(\?v=[0-9a-f]+)?" data-ym="98765432" defer></script>~', pn_route('GET', $p)[2]) === 1, "скрипт: $p");
    pn_ok(str_contains(pn_security_headers('/kvartiry/', true)['Content-Security-Policy'], "script-src 'self' https://mc.yandex.ru"), 'CSP сайта');
    foreach (['/kabinet/vhod/', '/admin/login'] as $p) {
        pn_ok(!str_contains(pn_route('GET', $p)[2], 'metrika'), "нет на $p");
        pn_ok(!str_contains(pn_security_headers($p, true)['Content-Security-Policy'], 'mc.yandex'), "CSP $p");
    }
    $GLOBALS['PN_DEMO'] = true; $GLOBALS['PN_CONFIG_RESET'] = true;
    pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'metrika.js'), 'в витрине — нет');
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
});

pn_t('Метрика: номер счётчика — только цифры (в админке ошибка), мусор в базе не попадает на страницу', function () {
    pn_ym_fixture('12345<script>');
    pn_eq(pn_metrika_id(), '', 'не цифры — выключено');
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['ymboss', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
    $_SESSION = []; Auth::login('ymboss', 'Верный-пароль-1');
    $post = ['do' => 'save', 'phone' => '+7 965 500-29-18', 'renovation_prices' => '20000;45000;80000', 'mortgage_programs' => 'Семейная | 6', '_csrf' => csrf_token()];
    [, , $h] = pn_route('POST', '/admin/settings', $post + ['metrika_id' => 'abc']);
    pn_ok(str_contains($h, 'Номер счётчика — только цифры'), 'ошибка в форме');
    pn_route('POST', '/admin/settings', $post + ['metrika_id' => ' 98 765 432 ']);
    pn_eq((string) pn_setting_get('metrika_id'), '98765432', 'пробелы убраны');
});

pn_t('Метрика: цели — заявка ушла (PN.send → pn:goal), звонок, мессенджер; уведомление о cookies со ссылкой на политику', function () {
    $root = pn_config()['root'] . '/public/assets/js/';
    $d = file_get_contents($root . 'data.js');
    pn_ok(str_contains($d, "new CustomEvent('pn:goal'"), 'data.js: событие после успешной заявки');
    $m = file_get_contents($root . 'metrika.js');
    foreach (["reachGoal", "'lead_' +", "'phone'", "'messenger'", 'href^="tel:"', 'https://mc.yandex.ru/metrika/tag.js', 'pn_cookie_ok', 'privacy/', 'webvisor: false']
        as $s) pn_ok(str_contains($m, $s), "metrika.js: $s");
});

pn_t('«Обзор» админки: пункт «Яндекс Метрика подключена»', function () {
    pn_ym_fixture('');
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['ymb2', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
    $_SESSION = []; Auth::login('ymb2', 'Верный-пароль-1');
    pn_ok(str_contains(pn_route('GET', '/admin/overview')[2], 'Яндекс Метрика подключена'), 'есть пункт');
});
pn_t('Метрика: номер с сервера (cli metrika:set) — только цифры; пусто — выключить; в журнал действий', function () {
    pn_ym_fixture();
    pn_eq(pn_metrika_set('11487960x'), 'Номер счётчика — только цифры, например 98765432');
    pn_eq(pn_metrika_id(), '', 'неверный — не записан');
    pn_eq(pn_metrika_set(' 114879600 '), '');
    pn_eq(pn_metrika_id(), '114879600');
    pn_ok(str_contains(pn_security_headers('/kvartiry/', true)['Content-Security-Policy'], 'https://mc.yandex.ru'), 'CSP');
    pn_eq((int) pn_db()->query("select count(*) from audit where action = 'metrika' and entity = 'settings'")->fetchColumn(), 1, 'журнал');
    pn_eq(pn_metrika_set(''), '');
    pn_eq(pn_metrika_id(), '', 'выключена');
});
