<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';
// 04.12, после разговора «что улучшить»: у каждой заявки — источник (метки utm, Директ/Google или сайт-источник). Видно в админке,
// в Telegram и в CSV — понятно, какая реклама приводит записи на просмотр. Браузер запоминает последний не прямой заход на 30 дней (data.js).
pn_t('источник заявки: метки, Директ, сайты-источники по-русски; мусор и длина обрезаны; прямой заход — пусто', function () {
    pn_eq(lead_source_text(['source' => 'yandex', 'medium' => 'cpc', 'campaign' => 'ekb_novostroyki', 'yclid' => 1]), 'Реклама: yandex / cpc / ekb_novostroyki · Директ');
    pn_eq(lead_source_text(['source' => 'vk', 'medium' => 'social']), 'Реклама: vk / social');
    pn_eq(lead_source_text(['ref' => 'yandex.ru']), 'Переход: Яндекс');
    pn_eq(lead_source_text(['ref' => 'www.google.com']), 'Переход: Google');
    pn_eq(lead_source_text(['ref' => 'm.avito.ru']), 'Переход: Авито');
    pn_eq(lead_source_text(['ref' => 'some-blog.ru']), 'Переход: some-blog.ru');
    pn_eq(lead_source_text(['source' => '<script>x</script>' . str_repeat('a', 200)]), 'Реклама: scriptx/script' . str_repeat('a', 46));
    pn_eq(lead_source_text(null), ''); pn_eq(lead_source_text([]), ''); pn_eq(lead_source_text('строка'), '');
});
pn_t('источник заявки: сохраняется, виден в Telegram, админке и CSV', function () {
    pn_test_db();
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001', 'mail_to' => ''] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = $body; return [200, '{"ok":true,"result":{"message_id":7}}']; };
    $r = lead_accept(['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 912 000-00-05', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30,
        'src' => ['source' => 'yandex', 'medium' => 'cpc', 'campaign' => 'vesna']], '9.9.9.9', 1_000_000);
    pn_eq((string) pn_db()->query('select source from leads where id = ' . (int) $r['id'])->fetchColumn(), 'Реклама: yandex / cpc / vesna');
    pn_ok(str_contains(implode(' ', $GLOBALS['PN_HTTP_LOG']), 'Источник: Реклама: yandex / cpc / vesna'), 'Telegram');
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['lsb', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
    $_SESSION = []; Auth::login('lsb', 'Верный-пароль-1');
    pn_ok(str_contains(pn_route('GET', '/admin/leads')[2], 'Реклама: yandex / cpc / vesna'), 'админка');
    $csv = pn_route('GET', '/admin/leads/csv')[2];
    pn_ok(str_contains($csv, 'Источник') && str_contains($csv, 'Реклама: yandex / cpc / vesna'), 'CSV');
});
pn_t('источник заявки: браузер запоминает метки и сайт-источник, PN.send отправляет их с заявкой', function () {
    $d = file_get_contents(pn_config()['root'] . '/public/assets/js/data.js');
    pn_ok(str_contains($d, "'pn_src'") && str_contains($d, 'utm_source') && str_contains($d, 'document.referrer') && str_contains($d, 'src: srcGet()'), 'data.js');
});
