<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12, к запуску 10.12: запуск — одной командой. launch:check — что ещё не готово; launch:go — без --yes только план,
// с --yes: демо-квартиры сняты с сайта, демо-отзывы и пометка «демо» выключены, сайт открыт поисковикам. Без настоящих квартир — отказ.
function pn_ln_fixture(): void {
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    foreach (['site_noindex' => true, 'demo_data' => true, 'show_demo_reviews' => true, 'domain' => 'платформа.com'] as $k => $v) pn_setting_set($k, $v);
    pn_db()->exec("update apartments set description = 'Описание демонстрационное.', published = 1");
}
function pn_ln_item(array $st, string $name): array { foreach ($st as $i) if ($i['name'] === $name) return $i; throw new RuntimeException("нет пункта $name"); }

pn_t('launch:check — пункты готовности: демо, поисковики, заявки, Метрика, Вебмастер, юрист', function () {
    pn_ln_fixture();
    $st = pn_launch_status();
    foreach (['Демо-квартиры сняты с сайта', 'На сайте есть настоящие квартиры', 'Демо-отзывы не показываются', 'Снята пометка «демо-данные»',
              'Сайт открыт поисковикам', 'Заявки уходят в Telegram', 'Копия заявок на почту', 'Яндекс Метрика', 'Яндекс Вебмастер', 'Политика и согласие проверены юристом'] as $n)
        pn_ok(isset(pn_ln_item($st, $n)['ok']), $n);
    pn_ok(!pn_ln_item($st, 'Демо-квартиры сняты с сайта')['ok'] && !pn_ln_item($st, 'На сайте есть настоящие квартиры')['ok'], 'сейчас — демо');
    pn_ok(!pn_ln_item($st, 'Сайт открыт поисковикам')['ok'], 'закрыт');
});

pn_t('launch:go без --yes — только план; без настоящих квартир — отказ; с настоящими — запуск', function () {
    pn_ln_fixture();
    $plan = pn_launch_go(false);
    pn_ok(!$plan['done'] && $plan['steps'] && str_contains(implode(' ', $plan['steps']), 'поисковикам'), 'план');
    pn_ok(!empty(pn_setting_get('site_noindex')), 'ничего не изменилось');
    $r = pn_launch_go(true);
    pn_ok(!$r['done'] && str_contains($r['error'], 'настоящих квартир'), 'отказ: ' . ($r['error'] ?? ''));
    pn_ok(!empty(pn_setting_get('site_noindex')), 'и ничего не изменилось');
    pn_db()->exec("update apartments set description = 'Настоящая квартира' where id = (select min(id) from apartments)");
    $r = pn_launch_go(true);
    pn_ok($r['done'], 'запущено');
    pn_eq((int) pn_db()->query("select count(*) from apartments where published = 1 and description like '%демонстрационное%'")->fetchColumn(), 0, 'демо сняты');
    pn_eq((int) pn_db()->query("select count(*) from apartments where published = 1")->fetchColumn(), 1, 'настоящая на сайте');
    pn_ok(empty(pn_setting_get('site_noindex')) && empty(pn_setting_get('demo_data')) && empty(pn_setting_get('show_demo_reviews')), 'флаги');
    [, $h, $robots] = pn_route('GET', '/robots.txt');
    pn_ok(!str_contains($robots, "Disallow: /\n") && str_contains($robots, 'Sitemap: https://xn--80aa5afjdkos.com/sitemap.xml'), $robots);
    pn_ok(!isset(pn_route('GET', '/')[1]['X-Robots-Tag']), 'без noindex');
    pn_ok((int) pn_db()->query("select count(*) from audit where action = 'launch'")->fetchColumn() === 1, 'в журнале действий');
    pn_ok(pn_ln_item(pn_launch_status(), 'Сайт открыт поисковикам')['ok'], 'после запуска — открыт');
    $src = file_get_contents(pn_config()['root'] . '/app/cli.php');
    pn_ok(str_contains($src, "case 'launch:check'") && str_contains($src, "case 'launch:go'"), 'команды в cli.php');
});
pn_t('launch:check — пункт «Сообщения о сбоях в Telegram»: без технического чата о падении сайта после запуска никто не узнает', function () {
    pn_ln_fixture();
    $it = pn_ln_item(pn_launch_status(), 'Сообщения о сбоях в Telegram');
    pn_ok(!$it['ok'] && str_contains($it['todo'], '/chatid'), $it['todo']);
    pn_setting_set('tg_alert_chat', '5551234');
    pn_ok(pn_ln_item(pn_launch_status(), 'Сообщения о сбоях в Telegram')['ok']);
});
