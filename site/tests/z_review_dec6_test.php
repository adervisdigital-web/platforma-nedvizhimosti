<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/tg_take_test.php';   // pn_tk_fixture(), pn_tk_lead(), pn_tk_calls()
// Независимая проверка 06.12 изменений с вечера 04.12 по 05.12 (три проверяющих: вход и открытые страницы, данные клиентов, серверная логика).
// Находки по входу, статьям и подборкам — в totp_test.php, stati_test.php, selection_test.php; здесь — остальные.

pn_t('напоминание «никто не взял»: сообщение с заявкой удалили в канале — напоминание уходит без ответа, остальные заявки не застревают', function () {
    pn_tk_fixture();
    for ($i = 0; $i < 21; $i++) lead_accept(["kind" => "viewing", "name" => "Анна", "phone" => "+7 912 000-01-" . sprintf("%02d", $i), "consent" => "1", "hp" => "", "t0" => pn_now() - 30], "9.9.9.$i", pn_now());
    pn_eq((int) pn_db()->query("select count(*) from leads where tg_msg_id is not null")->fetchColumn(), 21);
    $GLOBALS['PN_HTTP_LOG'] = [];
    // Telegram: ответ на удалённое сообщение без allow_sending_without_reply — 400
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) {
        $b = json_decode((string) $body, true); $GLOBALS['PN_HTTP_LOG'][] = [basename($url), $b];
        if (isset($b['reply_to_message_id']) || (isset($b['reply_parameters']) && empty($b['reply_parameters']['allow_sending_without_reply'])))
            return [400, '{"ok":false,"description":"Bad Request: message to be replied not found"}'];
        return [200, '{"ok":true,"result":{"message_id":556}}'];
    };
    $n = lead_sla_run(pn_now() + 16 * 60) + lead_sla_run(pn_now() + 21 * 60);
    pn_eq($n, 21, 'напомнили обо всех, в том числе о 21-й');
    $r = pn_tk_calls('sendMessage')[0][1];
    pn_eq([$r['reply_parameters']['message_id'] ?? null, $r['reply_parameters']['allow_sending_without_reply'] ?? null], [555, true], 'ответом на заявку, если она ещё есть');
});
pn_t('напоминание «никто не взял»: Telegram отказал навсегда (400) — заявка помечена, по кругу не шлём; сбой сети — повтор', function () {
    pn_tk_fixture(); $id = pn_tk_lead();
    $GLOBALS['PN_HTTP'] = fn() => [0, ''];
    pn_eq(lead_sla_run(pn_now() + 16 * 60), 0);
    pn_eq((int) pn_db()->query("select sla_reminded from leads where id = $id")->fetchColumn(), 0, 'сбой сети — повторим');
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url) { $GLOBALS['PN_HTTP_LOG'][] = [basename($url), []]; return [400, '{"ok":false,"description":"Bad Request: chat not found"}']; };
    lead_sla_run(pn_now() + 21 * 60); lead_sla_run(pn_now() + 26 * 60);
    pn_eq(count(pn_tk_calls('sendMessage')), 1, 'после 400 — не повторяем');
});
require_once __DIR__ . '/nearby_test.php';   // pn_nb_fixture()
pn_t('«Что рядом»: Overpass ответил 200, но с «runtime error» (тайм-аут, нехватка памяти) — неполный ответ не сохраняем, берём следующее зеркало', function () {
    [$z] = pn_nb_fixture(); $ok = $GLOBALS['PN_OVERPASS'];
    $GLOBALS['PN_HTTP'] = function ($m, $url) use ($ok) {
        $GLOBALS['PN_HTTP_LOG'][] = [$url, ''];
        if (str_contains($url, 'overpass-api.de')) return [200, json_encode(['remark' => 'runtime error: Query timed out in "query" at line 1 after 26 seconds.', 'elements' => []])];
        return [200, json_encode($ok, JSON_UNESCAPED_UNICODE)];
    };
    pn_ok(nearby_update((int) $z['id'], pn_now()), 'обновлено со второго');
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 2);
    pn_ok(str_contains((string) pn_db()->query('select nearby from complexes where id = ' . (int) $z['id'])->fetchColumn(), 'school'), 'данные зеркала');
    $GLOBALS['PN_HTTP'] = fn() => [200, json_encode(['remark' => 'runtime error: Query run out of memory using about 2048 MB of RAM.', 'elements' => []])];
    pn_db()->exec('update complexes set nearby = null, nearby_at = null where id = ' . (int) $z['id']);
    pn_eq(nearby_update((int) $z['id'], pn_now()), false, 'все с ошибкой — не обновлено');
    pn_eq(pn_db()->query('select nearby_at from complexes where id = ' . (int) $z['id'])->fetchColumn(), null, 'дата не поставлена — повторим в следующий запуск');
});
pn_t('источник заявки: Директ и Google Ads без меток utm — реклама; сайт определяется по домену второго уровня', function () {
    pn_eq(lead_source_text(['yclid' => '1', 'ref' => 'yandex.ru']), 'Реклама: Директ');
    pn_eq(lead_source_text(['gclid' => 'x']), 'Реклама: Google Ads');
    pn_eq(lead_source_text(['source' => 'yandex', 'medium' => 'cpc', 'yclid' => '1']), 'Реклама: yandex / cpc · Директ', 'с метками — как было');
    pn_eq(lead_source_text(['ref' => 'mail.yandex.ru']), 'Переход: Яндекс');
    pn_eq(lead_source_text(['ref' => 'mail.google.com']), 'Переход: Google');
    pn_eq(lead_source_text(['ref' => 'go.mail.ru']), 'Переход: Mail.ru');
    pn_eq(lead_source_text(['ref' => 't.me']), 'Переход: Telegram');
    pn_eq(lead_source_text(['ref' => 't.co']), 'Переход: t.co', 'Twitter — не Telegram');
    pn_eq(lead_source_text(['ref' => 'www.avito.ru']), 'Переход: Авито');
    pn_eq(lead_source_text(['ref' => 'yandex.com.tr']), 'Переход: Яндекс');
    pn_eq(lead_source_text(['ref' => 'm.vk.com']), 'Переход: ВКонтакте');
    pn_eq(lead_source_text([]), '');
});
pn_t('«Следить за новыми»: кнопка знает все условия поиска сервера (метро, школа, этаж, срок) — поиски с ними и без не путаются', function () {
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(preg_match('~data-ct-keys="([^"]+)"~', $h, $m) === 1, 'список условий у кнопки');
    pn_eq(explode(',', html_entity_decode($m[1])), PN_SEARCH_KEYS);
    $js = file_get_contents(pn_config()['root'] . '/public/assets/js/catalog.js');
    pn_ok(str_contains($js, 'btn.dataset.ctKeys'), 'catalog.js берёт список у кнопки');
});
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_manager()
pn_t('поиск по телефону в «Клиентах» и «Заявках»: 8 900…, +7 (900)…, часть номера с 8 — находится', function () {
    [$a] = pn_deal_fixture(); pn_as_manager();
    pn_db()->prepare("insert into leads(kind, name, phone) values ('callback', 'Олег', '+79123456789')")->execute();
    foreach (['8 912 345-67-89', '+7 (912) 345-67-89', '8 (912) 345', '912 345', '345-67-89'] as $q) {
        $_GET = ['q' => $q];
        $c = pn_route('GET', '/admin/clients?q=' . rawurlencode($q))[2];
        $l = pn_route('GET', '/admin/leads?q=' . rawurlencode($q))[2];
        $_GET = [];
        pn_ok(str_contains($c, '/admin/clients/' . $a), "клиенты: $q");
        pn_ok(str_contains($l, 'Олег'), "заявки: $q");
    }
    pn_eq(pn_phone_q('8 (912) 345'), '912345');
    pn_eq(pn_phone_q('345'), '345', 'короткое — как есть');
});
pn_t('«Мои в работе»: число на плитке и список по ней совпадают — закрытые не показываем (если статус не выбран явно)', function () {
    pn_deal_fixture(); $u = pn_as_manager();
    foreach ([['Открытая', 'work'], ['Закрытая', 'closed']] as [$n, $s])
        pn_db()->prepare("insert into leads(kind, name, phone, status, assigned_to) values ('callback', ?, '+79123456789', ?, ?)")->execute([$n, $s, (int) $u['id']]);
    $_GET = ['mine' => '1']; $h = pn_route('GET', '/admin/leads?mine=1')[2]; $_GET = [];
    pn_ok(str_contains($h, 'Открытая') && !str_contains($h, 'Закрытая'), 'в списке — только открытая');
    pn_ok(preg_match('~<b>1</b><span>Мои в работе~', $h) === 1, 'на плитке — 1');
    $_GET = ['mine' => '1', 'st' => 'closed']; $h = pn_route('GET', '/admin/leads?mine=1&st=closed')[2]; $_GET = [];
    pn_ok(str_contains($h, 'Закрытая'), 'свои закрытые — по фильтру «закрыты»');
});
require_once __DIR__ . '/launch_test.php';   // pn_ln_fixture()
pn_t('launch:go снимает только демо-квартиры (фраза «Описание демонстрационное.» и не из фида); «Изображение демонстрационное» у настоящих — остаются', function () {
    pn_ln_fixture(); $db = pn_db();
    $ids = $db->query('select id from apartments order by id limit 2')->fetchAll(PDO::FETCH_COLUMN);
    $db->exec("insert into feeds(name, url) values ('Застройщик', 'https://example.com/feed.xml')"); $fid = (int) $db->lastInsertId();
    $db->prepare("update apartments set feed_id = ?, description = 'Планировка и изображение демонстрационное, уточняйте у менеджера.' where id = ?")->execute([$fid, $ids[0]]);
    $db->prepare("update apartments set description = 'Ремонт на фото демонстрационное решение дизайнера.' where id = ?")->execute([$ids[1]]);
    $demo = (int) $db->query("select count(*) from apartments where published = 1 and description like '%Описание демонстрационное.%'")->fetchColumn();
    pn_ok($demo > 0, 'демо есть');
    $r = pn_launch_go(true);
    pn_ok($r['done'], 'запущено: ' . ($r['error'] ?? ''));
    pn_eq(array_map('intval', $db->query('select id from apartments where published = 1 order by id')->fetchAll(PDO::FETCH_COLUMN)), array_map('intval', $ids), 'на сайте — обе настоящие');
    pn_ok(pn_ln_item(pn_launch_status(), 'Демо-квартиры сняты с сайта')['ok'], 'пункт зелёный');
});
pn_t('чат заявок указан как @имя канала: «Взять в работу» срабатывает (Telegram присылает числовой id и username)', function () {
    pn_tk_fixture(); pn_setting_set('tg_chat_id', '@platforma_leads'); $id = pn_tk_lead(); $GLOBALS['PN_HTTP_LOG'] = [];
    pn_tk_click($id, "take:$id", ['id' => -1009999999999, 'username' => 'Platforma_Leads']);
    pn_eq((string) pn_db()->query("select status from leads where id = $id")->fetchColumn(), 'work');
    pn_tk_click($id, "take:$id", ['id' => -1008888888888, 'username' => 'chuzhoy_kanal']);
    pn_eq(count(pn_tk_calls('answerCallbackQuery')), 1, 'чужой канал — без ответа');
});
pn_t('чат заявок — @имя или личный чат с ботом: ответ менеджера на сообщение клиента доходит до кабинета', function () {
    foreach ([['@platforma_leads', ['id' => -1009999999999, 'username' => 'platforma_leads', 'type' => 'channel'], 'channel_post'],
              ['5551234', ['id' => 5551234, 'type' => 'private', 'first_name' => 'Артём'], 'message']] as [$setting, $chat, $upd]) {
        [$a] = pn_deal_fixture();
        foreach (['tg_token' => 'T', 'tg_chat_id' => $setting] as $k => $v) pn_setting_set($k, $v);
        $GLOBALS['PN_HTTP'] = fn($m, $url) => [200, json_encode(['ok' => true, 'result' => ['message_id' => 321, 'chat' => $chat]])];
        pn_db()->prepare("insert into chat_messages(client_id, author, text, created_at) values (?, 'client', 'Свободна?', '2026-12-06 10:00:00')")->execute([$a]);
        chat_to_managers($a, (int) pn_db()->lastInsertId(), 'Свободна?');
        pn_eq((string) pn_db()->query("select tg_chat from chat_messages where client_id = $a")->fetchColumn(), (string) $chat['id'], "$setting: числовой id из ответа Telegram");
        tg_handle_update(['update_id' => 1, $upd => ['message_id' => 322, 'chat' => $chat, 'from' => ['id' => 5551234, 'first_name' => 'Артём'], 'text' => 'Да, свободна',
            'reply_to_message' => ['message_id' => 321]]], pn_now());
        pn_eq((int) pn_db()->query("select count(*) from chat_messages where client_id = $a and author = 'manager'")->fetchColumn(), 1, "$setting: ответ дошёл");
    }
});
pn_t('уведомление: длинная ссылка сохранённого поиска (кириллица в адресе) не обрезается; совсем длинная — ссылка на «Избранное»', function () {
    [$a] = pn_deal_fixture();
    $link = '/kvartiry/rayon/akademicheskiy/?' . http_build_query(['q' => 'жк липовый сквер академический', 'pmax' => '9', 'fl' => 'nfnl', 'metro' => '1']);
    pn_ok(strlen($link) > 200, 'длиннее 200: ' . strlen($link));
    $id = notify($a, 'search', 'Новые квартиры', 'Две новые', $link, pn_now());
    pn_eq((string) pn_db()->query("select link from notifications where id = $id")->fetchColumn(), $link);
    $id = notify($a, 'search', 'Новые квартиры', 'Две новые', '/kvartiry/?q=' . str_repeat('%D0%B0', 300), pn_now());
    pn_eq((string) pn_db()->query("select link from notifications where id = $id")->fetchColumn(), '/kabinet/izbrannoe/');
});
require_once __DIR__ . '/price_drop_test.php';   // pn_pd_fixture(), pn_pd_day(), pn_pd_notes()
pn_t('«Подешевела»: цену подняли и вернули (сбой фида) — ни метки, ни уведомления; настоящее снижение относительно цены месяц назад — есть', function () {
    [$a, , $apt] = pn_pd_fixture(); $id = (int) $apt['id']; $p = (int) $apt['price'];
    fav_toggle($a, $id, true);
    pn_db()->exec('update apartments set price = ' . ($p + 2_000_000) . " where id = $id");
    favs_run(pn_pd_day(time()));                                             // подорожание обработано отдельным запуском
    pn_db()->exec("update apartments set price = $p where id = $id");
    $GLOBALS['PN_PRICE_RESET'] = true;
    pn_eq(pn_price_was(['id' => $id]), null, 'метки нет: цена как месяц назад');
    pn_eq(favs_run(pn_pd_day(time())), 0, 'уведомления нет');
    pn_db()->exec('update apartments set price = ' . ($p - 500_000) . " where id = $id");
    $GLOBALS['PN_PRICE_RESET'] = true;
    pn_eq(pn_price_was(['id' => $id]), $p, 'снижение — «было» = цена месяц назад');
    pn_eq(favs_run(pn_pd_day(time())), 1, 'уведомление');
});
pn_t('«Снята с продажи» при большом каталоге: 60 проданных за сутки из 2000 — обычные продажи, сообщаем; выключили фид (большая доля) — молчим', function () {
    [$a, , $apt] = pn_pd_fixture(); $id = (int) $apt['id']; $db = pn_db();
    fav_toggle($a, $id, true);
    $tpl = $db->query("select * from apartments where id = $id")->fetch();
    $cols = array_values(array_diff(array_keys($tpl), ['id', 'slug']));
    $ins = $db->prepare('insert into apartments(slug, ' . implode(',', $cols) . ') values (?' . str_repeat(',?', count($cols)) . ')');
    $db->beginTransaction();
    for ($i = 0; $i < 2000; $i++) $ins->execute(['big-' . $i, ...array_map(fn($c) => $tpl[$c], $cols)]);
    $db->commit();
    $day = pn_pd_day(time()); $old = gmdate('Y-m-d H:i:s', $day - 3 * 3600);
    $db->exec("update apartments set published = 0 where id = $id or id in (select id from apartments where slug like 'big-%' limit 59)");
    $db->exec("update apt_off set at = '$old'");
    pn_eq((int) $db->query('select count(*) from apt_off')->fetchColumn(), 60);
    pn_eq(favs_run($day), 1, '60 из 2000 — продажи, клиенту сообщили');
    $db->exec("update apartments set published = 1 where id = $id"); favs_run($day); $db->exec('delete from notifications');
    $db->exec("update apartments set published = 0 where id = $id or slug like 'big-1%' or slug like 'big-2%' or slug like 'big-3%'");
    $db->exec("update apt_off set at = '$old'");
    pn_eq(favs_run($day + 60), 0, 'сняли треть каталога разом — фид выключили, не сообщаем');
});
require_once __DIR__ . '/progress_test.php';   // pn_pg_zhk(), pn_pg_cid(), pn_pg_add(), PN_PG_T0
pn_t('ход стройки: дозагрузили отчёт за старый месяц после уже разосланного свежего — «новых фото» за март никто не получает', function () {
    [$a] = pn_deal_fixture(); [$z, $apt] = pn_pg_zhk(); $cid = pn_pg_cid($z);
    fav_toggle($a, (int) $apt['id'], true);
    pn_pg_add($cid, '2026-11', 'Кровля');
    pn_eq(progress_notify_run(PN_PG_T0), 1, 'свежий — сообщили');
    pn_pg_add($cid, '2025-03', 'Котлован');
    pn_eq(progress_notify_run(PN_PG_T0 + 60), 0, 'старый месяц — не сообщаем');
    pn_eq((int) pn_db()->query("select count(*) from complex_progress where notified = 0")->fetchColumn(), 0, 'отмечен, чтобы не всплыл позже');
    pn_pg_add($cid, '2026-12', 'Фасад');
    pn_eq(progress_notify_run(PN_PG_T0 + 120), 1, 'следующий месяц — сообщаем');
});
pn_t('подборки удалённого аккаунта не видны новому владельцу того же номера; у компании подборка с номером остаётся', function () {
    [$a] = pn_deal_fixture(); $db = pn_db();
    $phone = (string) $db->query("select phone from clients where id = $a")->fetchColumn();
    $db->prepare("insert into selections(token, title, note, phone, client_id, items, created_at) values ('tok1', 'Для Анны', '', ?, null, '[]', '2026-12-01 10:00:00')")->execute([$phone]);
    pn_eq(count(sel_for_client($a, $phone)), 1, 'до удаления — видна');
    pn_eq(ClientAuth::delete($a, pn_now()), 'deleted');
    $new = (int) ClientAuth::findOrCreate($phone)['id'];
    pn_ok($new !== $a, 'новый клиент');
    pn_eq(sel_for_client($new, $phone), [], 'новому владельцу номера — не видна');
    pn_eq((string) $db->query("select phone from selections where token = 'tok1'")->fetchColumn(), $phone, 'в админке номер остался');
    $db->prepare("insert into selections(token, title, note, phone, client_id, items, created_at) values ('tok2', 'Для нового', '', ?, null, '[]', '2026-12-06 10:00:00')")->execute([$phone]);
    pn_eq(array_column(sel_for_client($new, $phone), 'token'), ['tok2'], 'новая подборка на номер — видна');
});
require_once __DIR__ . '/hosting_test.php';   // pn_hs_env(), pn_hs_item()
pn_t('check:server: строки cron — без opcache у консольного PHP (на Reg.ru задачи падали из-за общей памяти)', function () {
    $w = check_server(pn_hs_env(['cron' => ['notify:run' => null]]));
    pn_ok(str_contains(pn_hs_item($w, 'cron: notify:run')['hint'], '-d opcache.enable_cli=0'), pn_hs_item($w, 'cron: notify:run')['hint']);
});
pn_t('«Перезвоним в течение 15 минут» вместо «за 30 секунд» (решение 06.12): шапка, всплывающее сообщение, текст после отправки', function () {
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($h, 'Перезвоним в течение 15 минут') && !str_contains($h, '30 секунд'), 'шапка');
    foreach (['public/assets/js/shell.js', 'src/js/43-panel-svyazi-v-menyu.js'] as $f) {
        $js = file_get_contents(pn_config()['root'] . '/' . $f);
        pn_ok(!str_contains($js, '30 секунд') && str_contains($js, 'в течение 15 минут'), $f);
        pn_ok(!str_contains($js, 'держите телефон рядом'), "$f: не обещаем звонок сразу");
    }
});
// Отложенное 06.12, сделано 07.12: в фиде нет floors-total — этажность дома неизвестна. Раньше записывали «этажей = этаж»: на сайте «7/7 эт.»
// (будто последний), фильтр «Не последний этаж» прятал квартиру. Теперь этажей = 0, показываем просто «7 эт.», фильтр её не прячет.
pn_t('фид без этажности дома: этажей = 0, на сайте «7 эт.» без «/7», фильтр «Не последний» квартиру не прячет', function () {
    $xml = new SimpleXMLElement('<offer internal-id="77"><type>продажа</type><category>квартира</category><price><value>6500000</value></price>'
        . '<area><value>40</value></area><rooms>1</rooms><floor>7</floor></offer>');
    $o = pn_feed_map($xml);
    pn_ok($o !== null, 'квартира не пропущена');
    pn_eq([$o['floor'], $o['floors']], [7, 0]);
    pn_eq(pn_floor_txt(['floor' => 7, 'floors' => 0]), '7');
    pn_eq(pn_floor_txt(['floor' => 7, 'floors' => 12]), '7/12');
    pn_eq(pn_floor_txt(['floor' => 7, 'floors' => 12], ' из '), '7 из 12');
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    $id = (int) pn_db()->query('select id from apartments where published = 1 order by id limit 1')->fetchColumn();
    pn_db()->exec("update apartments set floor = 7, floors = 0 where id = $id");
    $a = array_values(array_filter(Repo::apartments(), fn($x) => (int) $x['id'] === $id))[0];
    pn_eq(count(pn_ct_filter([$a], ['fl' => 'nl'], pn_complexes_full())), 1, 'фильтр «Не последний» не прячет');
    $card = pn_route('GET', '/kvartiry/')[2];
    pn_ok(!str_contains($card, '7/0'), 'нет «7/0»');
    $h = pn_route('GET', '/kvartiry/' . $a['slug'] . '/')[2];
    pn_ok(!str_contains($h, '7/0') && !str_contains($h, '7 из 0'), 'страница квартиры');
    foreach (['src/js/01-demo-obekty-zakazchik-razreshil-priduman.js', 'src/js/02-karta-ekaterinburga.js', 'src/js/14-bystryy-prosmotr-obekta.js'] as $f)
        pn_ok(!str_contains(file_get_contents(pn_config()['root'] . '/' . $f), '${it.fl}/${it.fls}') && !str_contains(file_get_contents(pn_config()['root'] . '/' . $f), '${it.fl} из ${it.fls}'), "$f: этажность 0 — без «/0»");
    pn_ok(str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/catalog.js'), '+d.fls > 0 && +d.fl >= +d.fls'), 'catalog.js: фильтр');
});
