<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Политика обработки ПДн (черновик до проверки юристом) и версия согласия (задача 10 плана 2026-12-02).
$GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;

pn_t('/privacy/: разделы «Личный кабинет», «Telegram», «Уведомления», версия', function () {
    pn_test_db();
    pn_setting_set('address', 'ул. Амундсена, 136'); pn_setting_set('phone', '+7 900 000-00-01'); pn_setting_set('phone_tel', '+79000000001');
    pn_setting_set('domain', 'p.example.ru');
    [$code, , $html] = pn_route('GET', '/privacy/');
    pn_eq($code, 200);
    foreach (['Кто обрабатывает данные', 'Заявки с сайта', 'Личный кабинет', 'Telegram', 'Уведомления', 'Сделка и документы', 'Cookies',
              'Кому передаём данные', 'Сколько храним', 'Ваши права', 'Изменения политики'] as $h)
        pn_ok(preg_match('~<h2[^>]*>[^<]*' . preg_quote($h, '~') . '~u', $html) === 1, "раздел «{$h}»");
    pn_ok(str_contains($html, 'Редакция от 4 декабря 2026') && str_contains($html, 'data-ver="' . PN_PRIVACY_VER . '"'), 'версия');
    pn_ok(str_contains($html, 'ИП Сафоев Шерзод Рустамович') && str_contains($html, '661709849922') && str_contains($html, '326965800115079'), 'оператор и реквизиты');
    pn_ok(str_contains($html, 'ул. Амундсена, 136') && str_contains($html, 'href="tel:+79000000001"'), 'адрес и телефон — из настроек');
    pn_ok(str_contains($html, 'p.example.ru') && !str_contains($html, 'forma196'), 'адрес сайта — из настройки domain');
    pn_ok(str_contains($html, 'Черновик'), 'пометка «черновик», пока не проверено юристом');
    pn_setting_set('privacy_approved', 1); pn_setting_set('inn', '000000000001');
    $html = pn_route('GET', '/privacy/')[2];
    pn_ok(!str_contains($html, 'Черновик'), 'после проверки юристом — без пометки');
    pn_ok(str_contains($html, '000000000001') && !str_contains($html, '661709849922'), 'реквизиты меняются в настройках');
});
pn_t('согласие при входе записывает consent_at и consent_ver', function () {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
    $code = login_manager_code('+79123456789', 1, 1_000_000)['code'];
    pn_eq(login_check_code('+79123456789', $code, false, '127.0.0.1', 1_000_000)['error'] ?? '', 'consent', 'новый клиент без согласия не входит');
    pn_ok(login_check_code('+79123456789', $code, true, '127.0.0.1', 1_000_000)['ok'] ?? false, 'с согласием — входит');
    $c = pn_db()->query("select consent_at, consent_ver from clients where phone = '+79123456789'")->fetch();
    pn_eq([$c['consent_at'], $c['consent_ver']], [gmdate('Y-m-d H:i:s', 1_000_000), pn_consent_ver()]);   // с 04.12 — «согласие/политика»
    pn_eq(PN_PRIVACY_VER, '2026-12-04');   // 04.12 — чат с менеджером и сохранённые поиски
});
pn_t('подвал: реквизиты, телефон и домен — из настроек; «демо-данные» — только по настройке', function () {
    pn_test_db();
    pn_setting_set('phone', '+7 900 000-00-01'); pn_setting_set('phone_tel', '+79000000001'); pn_setting_set('domain', 'p.example.ru');
    pn_setting_set('demo_data', 0);
    $html = pn_route('GET', '/')[2];
    pn_ok(str_contains($html, 'ИП Сафоев Шерзод Рустамович · ИНН 661709849922 · ОГРНИП 326965800115079'), 'реквизиты как раньше');
    pn_ok(str_contains($html, 'href="tel:+79000000001"') && str_contains($html, '>p.example.ru<'), 'телефон и домен из настроек');
    pn_ok(!str_contains($html, 'forma196'), 'домен нигде не зашит');
    pn_ok(!str_contains($html, 'Пример сайта'), 'без пометки «демо» на рабочем сайте');
    pn_setting_set('demo_data', 1);
    pn_ok(str_contains(pn_route('GET', '/')[2], 'Пример сайта'), 'пометка — когда включена в настройках');
});
pn_t('ссылка на политику — в подвале каждой страницы сайта и кабинета (152-ФЗ: свободный доступ к политике)', function () {
    pn_test_db();
    foreach (['/', '/kvartiry/', '/doma/', '/remont/', '/ipoteka/', '/rieltoram/', '/zastroyshchikam/', '/net-takoy/', '/kabinet/vhod/'] as $p) {
        $html = pn_route('GET', $p)[2];
        $foot = substr($html, (int) strrpos($html, '<footer'));
        pn_ok(preg_match('~<a[^>]+href="[^"]*privacy/"[^>]*>Политика обработки персональных данных</a>~u', $foot) === 1, "подвал $p");
    }
});
