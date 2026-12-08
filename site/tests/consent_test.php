<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12, подготовка к запуску: по 152-ФЗ (с 01.09.2025) согласие на обработку ПДн — отдельный документ, а не ссылка на политику.
// Страница /soglasie/ (черновик до проверки юристом), галочки во всех формах ведут на неё и на политику,
// у заявки и клиента записываются редакции обоих документов («согласие/политика»).
function pn_cs_fixture(): void { pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }

pn_t('согласие: страница /soglasie/ — оператор, данные, цели, действия, кому передаём, срок, отзыв, редакция; черновик до юриста', function () {
    pn_cs_fixture();
    [$code, , $h] = pn_route('GET', '/soglasie/');
    pn_eq($code, 200);
    foreach (['<h1>Согласие на обработку персональных данных', 'ИНН', 'Какие данные', 'Зачем', 'Что мы делаем с данными', 'Кому передаём',
              'трансграничн', 'Сколько действует согласие', 'Как отозвать', 'Удалить аккаунт', 'privacy/', 'data-ver="' . PN_CONSENT_VER . '"'] as $s)
        pn_ok(str_contains($h, $s), "есть: $s");
    pn_ok(str_contains($h, 'Черновик'), 'пока юрист не проверил — пометка');
    pn_setting_set('privacy_approved', true);
    pn_ok(!str_contains(pn_route('GET', '/soglasie/')[2], 'pv-draft'), 'проверено — без пометки');
    pn_eq(pn_route('GET', '/soglasie')[0], 200, 'без слеша');
});

pn_t('согласие: галочки всех форм ведут на /soglasie/ и политику; подвалы сайта и кабинета — тоже', function () {
    pn_cs_fixture();
    $root = pn_config()['root'];
    $want = 'Даю <a href="soglasie/" target="_blank">согласие на обработку персональных данных</a> и принимаю <a href="privacy/" target="_blank">политику</a>';
    foreach (['app/templates/header.php', 'app/templates/sections/lead.php', 'public/assets/js/lead.js', 'src/js/23-zapis-na-prosmotr-v-demo-dom.js'] as $f)
        pn_ok(str_contains(file_get_contents("$root/$f"), $want), "форма: $f");
    pn_ok(str_contains(file_get_contents("$root/app/templates/kabinet/vhod.php"), str_replace(['"soglasie/"', '"privacy/"'], ['"/soglasie/"', '"/privacy/"'], $want)), 'вход в кабинет');
    pn_ok(!preg_match('~Согласен на <a href="/?privacy/~', implode('', array_map(fn($f) => file_get_contents("$root/$f"),
        ['app/templates/header.php', 'app/templates/sections/lead.php', 'public/assets/js/lead.js', 'src/js/23-zapis-na-prosmotr-v-demo-dom.js', 'app/templates/kabinet/vhod.php']))), 'старых формулировок нет');
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], 'href="soglasie/"'), 'подвал сайта');
    pn_ok(str_contains(pn_route('GET', '/kabinet/vhod/')[2], 'href="/soglasie/"'), 'подвал кабинета');
});

pn_t('согласие: у заявки и клиента записаны редакции согласия и политики', function () {
    pn_cs_fixture();
    pn_eq(pn_consent_ver(), PN_CONSENT_VER . '/' . PN_PRIVACY_VER);
    $r = lead_accept(['kind' => 'callback', 'name' => 'Тест', 'phone' => '+7 912 000-00-01', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30], '9.9.9.9', 1_000_000);
    pn_eq((string) pn_db()->query('select consent_ver from leads where id = ' . (int) $r['id'])->fetchColumn(), pn_consent_ver(), 'заявка');
    $code = login_manager_code('+7 912 000-00-02', 1, 1_000_000)['code'];
    pn_eq(login_check_code('+7 912 000-00-02', $code, true, '5.5.5.5', 1_000_000)['ok'] ?? false, true);
    pn_eq((string) pn_db()->query("select consent_ver from clients where phone = '+79120000002'")->fetchColumn(), pn_consent_ver(), 'клиент');
});

pn_t('черновики для юриста собираются из тех же шаблонов, что страницы сайта: «что проверить» + текст', function () {
    pn_cs_fixture();
    $d = pn_legal_docs(Repo::settingsAll());
    pn_eq(array_keys($d), ['ПОЛИТИКА_ПДН_черновик.md', 'СОГЛАСИЕ_ПДН_черновик.md']);
    $c = $d['СОГЛАСИЕ_ПДН_черновик.md'];
    pn_ok(str_starts_with($c, '# Согласие на обработку персональных данных — черновик для юриста'), 'заголовок');
    foreach (['## Что проверить юристу', '## Какие данные', '- имя и номер телефона;', '## Как отозвать', 'PN_CONSENT_VER'] as $s) pn_ok(str_contains($c, $s), "согласие: $s");
    pn_ok(!preg_match('~<[a-z/][^>]*>~i', $c) && !str_contains($c, '&quot;') && !str_contains($c, '&nbsp;'), 'без HTML и сущностей');
    $p = $d['ПОЛИТИКА_ПДН_черновик.md'];
    foreach (['## Кто обрабатывает данные', 'soglasie', 'Яндекс Метрика'] as $s) pn_ok(str_contains($p, $s), "политика: $s");
});
pn_t('черновики: без лишних пустых строк (шаблоны с CRLF), жирное — **жирным**', function () {
    pn_cs_fixture();
    $p = pn_legal_docs(Repo::settingsAll())['ПОЛИТИКА_ПДН_черновик.md'];
    pn_ok(!str_contains($p, "\n\n\n") && !str_contains($p, "\r"), 'не больше одной пустой строки подряд');
    pn_ok(str_contains($p, '- **Зачем:**'), 'жирное');
});
