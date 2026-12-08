<?php
// Запуск сайта одной командой (к 10.12.2026). На сервере:
//   /opt/php/8.4/bin/php app/cli.php launch:check      — что ещё не готово (ничего не меняет)
//   /opt/php/8.4/bin/php app/cli.php launch:go          — план запуска (ничего не меняет)
//   /opt/php/8.4/bin/php app/cli.php launch:go --yes    — запуск: демо-квартиры сняты с сайта, демо-отзывы и пометка «демо» выключены,
//                                                          сайт открыт поисковикам. Без настоящих квартир на сайте — отказ.
// Демо-квартиры — стартовые (data/seed): не из фида и с фразой «Описание демонстрационное.» (так же считает «Обзор» админки). Просто слово
// «демонстрационное» не годится: в фидах бывает «изображение демонстрационное» у настоящих квартир. Всё возвращается галочками в админке.
const PN_DEMO_APT_SQL = "(feed_id is null and description like '%Описание демонстрационное.%')";

function pn_launch_status(): array {
    $s = Repo::settingsAll(); $db = pn_db();
    $n = fn(string $sql) => (int) $db->query($sql)->fetchColumn();
    $demo = $n('select count(*) from apartments where published = 1 and ' . PN_DEMO_APT_SQL);
    $real = $n('select count(*) from apartments where published = 1 and (description is null or not ' . PN_DEMO_APT_SQL . ')');
    $demoRev = $n('select count(*) from reviews where published = 1 and is_demo = 1');
    $err = is_array($e = $s['tg_last_error'] ?? null) ? (string) ($e['desc'] ?? '') : '';
    $i = fn(string $name, bool $ok, string $todo) => ['name' => $name, 'ok' => $ok, 'todo' => $ok ? '' : $todo];
    return [
        $i('Демо-квартиры сняты с сайта', $demo === 0, "на сайте $demo демо-квартир — снимет launch:go --yes"),
        $i('На сайте есть настоящие квартиры', $real > 0, 'загрузите фид (Админка → Выгрузки) или добавьте квартиры вручную'),
        $i('Демо-отзывы не показываются', empty($s['show_demo_reviews']) || $demoRev === 0, 'выключит launch:go --yes'),
        $i('Снята пометка «демо-данные»', empty($s['demo_data']), 'выключит launch:go --yes'),
        $i('Сайт открыт поисковикам', empty($s['site_noindex']), 'откроет launch:go --yes'),
        $i('Заявки уходят в Telegram', !empty($s['tg_token']) && !empty($s['tg_chat_id']) && $err === '',
            $err !== '' ? "Telegram ответил: $err" : 'Админка → Настройки → «Заявки в Telegram»: токен и chat_id'),
        $i('Копия заявок на почту', !empty($s['mail_to']), 'Админка → Настройки: почта для заявок'),
        $i('Сообщения о сбоях в Telegram', trim((string) ($s['tg_alert_chat'] ?? '')) !== '',
            'напишите боту /chatid в личном чате → Админка → Настройки → «Чат для сообщений о сбоях»'),
        $i('Яндекс Метрика', pn_metrika_id() !== '', 'Админка → Настройки → «Аналитика»: номер счётчика (docs/МЕТРИКА.md)'),
        $i('Яндекс Вебмастер', !empty($s['yandex_verification']), 'Админка → Настройки → «Поисковики»: код подтверждения'),
        $i('Политика и согласие проверены юристом', !empty($s['privacy_approved']), 'черновики — docs/ПОЛИТИКА_ПДН_черновик.md и docs/СОГЛАСИЕ_ПДН_черновик.md'),
        $i('Домен в настройках', pn_domain($s) !== '', 'Админка → Настройки → «Домен»'),
        $i('«Что рядом» у всех ЖК на сайте', ($nb = nearby_missing()) === 0,
            "нет у $nb ЖК (школы, метро — для фильтров каталога): cron дополняет по " . PN_NEARBY_PER_RUN . ' в час, сразу — php app/cli.php nearby:update'),
    ];
}
// $apply = false — только план. Возвращает ['done' => bool, 'steps' => [...], 'error' => ''].
function pn_launch_go(bool $apply): array {
    $db = pn_db(); $s = Repo::settingsAll();
    $demo = (int) $db->query('select count(*) from apartments where published = 1 and ' . PN_DEMO_APT_SQL)->fetchColumn();
    $real = (int) $db->query('select count(*) from apartments where published = 1 and (description is null or not ' . PN_DEMO_APT_SQL . ')')->fetchColumn();
    $steps = ["снять с сайта демо-квартиры: $demo", 'выключить демо-отзывы и пометку «демо-данные»', 'открыть сайт поисковикам (robots.txt, sitemap, без noindex)'];
    if (!$apply) return ['done' => false, 'steps' => $steps, 'error' => ''];
    if ($real === 0) return ['done' => false, 'steps' => $steps, 'error' => 'на сайте нет настоящих квартир — после запуска каталог был бы пустым. Сначала загрузите фид или добавьте квартиры.'];
    $db->beginTransaction();
    try {
        $db->exec('update apartments set published = 0 where published = 1 and ' . PN_DEMO_APT_SQL);
        $db->exec('delete from apt_off where apartment_id in (select id from apartments where ' . PN_DEMO_APT_SQL . ')');   // демо не «продавали» — клиентам не сообщаем (app/pricewatch.php)
        foreach (['site_noindex', 'demo_data', 'show_demo_reviews'] as $k) pn_setting_set($k, false);
        audit('launch', 'settings', null, ['demo_apartments_hidden' => $demo, 'real_apartments' => $real]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); return ['done' => false, 'steps' => $steps, 'error' => $e->getMessage()]; }
    return ['done' => true, 'steps' => $steps, 'error' => '', 'url' => pn_site_url($s)];
}
