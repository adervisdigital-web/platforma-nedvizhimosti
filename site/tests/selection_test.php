<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_manager()
// 04.12, «что улучшить на сайте» №1: подборка от менеджера. После звонка менеджер в админке («Подборки») собирает 1–20 квартир (ссылки
// или номера), пишет пару слов и отправляет клиенту ссылку /podborka/<токен>/. Клиент без входа смотрит, отмечает «Нравится», записывается
// на просмотр. Менеджерам в Telegram: клиент открыл подборку (первый раз, не превью мессенджера и не сам менеджер), отметил квартиру.
function pn_sel_tg(): void {
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = json_decode((string) $body, true)['text'] ?? ''; return [200, '{"ok":true,"result":{"message_id":1}}']; };
}
function pn_sel_tg_texts(): array { $t = $GLOBALS['PN_HTTP_LOG'] ?? []; $GLOBALS['PN_HTTP_LOG'] = []; return $t; }
function pn_sel_make(array $over = []): array {   // менеджер создаёт подборку из двух квартир → [id, token, ids]
    pn_as_manager();
    $apts = Repo::apartments(); $a1 = $apts[0]; $a2 = $apts[2];
    [$c, $h] = pn_route('POST', '/admin/selections/new', $over + ['do' => 'save', 'title' => 'Для Анны: 2-комн. до 9 млн',
        'note' => 'Анна, добрый день! Две лучшие по <b>цене</b> — смотрите.', 'phone' => '', 'items' => "https://платформа.com/kvartiry/{$a1['slug']}/\n№{$a2['id']}", '_csrf' => csrf_token()]);
    $row = pn_db()->query('select * from selections order by id desc')->fetch();
    return [(int) $row['id'], $row['token'], [(int) $a1['id'], (int) $a2['id']], $c, $h];
}
function pn_sel_get(string $token, array $server = []): array {
    $keep = $_SERVER; $_SERVER = $server + $_SERVER;
    $r = pn_route('GET', "/podborka/$token/");
    $_SERVER = $keep; return $r;
}
function pn_sel_like(string $token, int $id, int $on, array $server = []): array {
    $keep = $_SERVER; $_SERVER = $server + $_SERVER;
    [$c, , $b] = pn_route('POST', "/api/podborka/$token/like", ['id' => $id, 'on' => $on]);
    $_SERVER = $keep; return [$c, json_decode($b, true) ?: []];
}

pn_t('подборка: менеджер собирает из ссылок и номеров — в базе по порядку, ссылка со случайным токеном; неизвестная квартира — ошибка', function () {
    pn_deal_fixture();
    pn_as_manager();
    [$c, , $h] = pn_route('GET', '/admin/selections/new');
    pn_ok($c === 200 && str_contains($h, 'name="items"') && str_contains($h, 'name="title"'), 'форма');
    pn_ok(str_contains(pn_route('GET', '/admin/overview')[2], 'cp-nav-selections'), 'пункт меню');
    [$c, , $h] = pn_route('POST', '/admin/selections/new', ['do' => 'save', 'title' => 'Тест', 'items' => "№99999\nабв", '_csrf' => csrf_token()]);
    pn_ok($c === 200 && str_contains($h, '99999') && str_contains($h, 'абв'), 'ошибки: какие строки не поняли');
    pn_eq((int) pn_db()->query('select count(*) from selections')->fetchColumn(), 0);
    [$id, $token, $ids, $c, $hdr] = pn_sel_make();
    pn_eq($c, 302);
    $row = pn_db()->query("select * from selections where id = $id")->fetch();
    pn_eq([json_decode($row['items'], true), $row['title']], [$ids, 'Для Анны: 2-комн. до 9 млн']);
    pn_ok(strlen($token) >= 22 && preg_match('~^[A-Za-z0-9_-]+$~', $token), 'токен');
    pn_ok(str_contains(pn_route('GET', "/admin/selections/$id")[2], "podborka/$token/"), 'ссылка для клиента в админке');
});
pn_t('подборка: страница клиента — без входа, квартиры карточками, текст менеджера экранирован, «Нравится» и запись на просмотр; закрыта от поиска; чужой токен — 404', function () {
    pn_deal_fixture(); [, $token, $ids] = pn_sel_make();
    $_COOKIE = [];
    [$c, $hdr, $h] = pn_sel_get($token);
    pn_eq($c, 200);
    pn_ok(substr_count($h, 'class="ct-card"') === 2 && substr_count($h, 'data-sel-like=') === 2, 'карточки и «Нравится»');
    pn_ok(str_contains($h, 'по &lt;b&gt;цене&lt;/b&gt;'), 'текст менеджера экранирован');
    pn_ok(str_contains($h, 'data-lead="viewing"') && str_contains($h, 'Для Анны: 2-комн. до 9 млн'), 'запись на просмотр с названием подборки');
    pn_ok(str_contains($h, 'noindex') && ($hdr['Cache-Control'] ?? '') === 'no-store', 'не в поиске, не в кэше');
    pn_eq(pn_route('GET', '/podborka/AAAAAAAAAAAAAAAAAAAAAA/')[0], 404);
    pn_db()->exec("update apartments set published = 0 where id = {$ids[1]}");
    $h = pn_sel_get($token)[2];
    pn_ok(substr_count($h, 'class="ct-card"') === 1 && str_contains($h, 'уже нет в продаже'), 'снятая — плашкой');
});
pn_t('подборка: «открыл» — менеджерам один раз; превью мессенджера и сам менеджер не считаются', function () {
    pn_deal_fixture(); pn_sel_tg(); [$id, $token] = pn_sel_make(); pn_sel_tg_texts();
    $_COOKIE = [];
    pn_sel_get($token, ['HTTP_USER_AGENT' => 'TelegramBot (like TwitterBot)']);
    $_COOKIE = ['pn_admin' => 'x']; pn_sel_get($token, ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130']); $_COOKIE = [];
    pn_eq([(int) pn_db()->query("select views from selections where id = $id")->fetchColumn(), pn_sel_tg_texts()], [0, []], 'не считаем');
    pn_sel_get($token, ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone) Safari/604.1']);
    pn_sel_get($token, ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone) Safari/604.1']);
    $r = pn_db()->query("select views, opened_at from selections where id = $id")->fetch();
    $t = pn_sel_tg_texts();
    pn_ok((int) $r['views'] === 2 && $r['opened_at'] !== null, 'просмотры');
    pn_ok(count($t) === 1 && str_contains($t[0], 'открыл подборку') && str_contains($t[0], 'Для Анны'), implode(' | ', $t));
});
pn_t('подборка: «Нравится» — только квартиры этой подборки, менеджерам — какая понравилась; снять отметку; с чужого сайта — нельзя', function () {
    pn_deal_fixture(); pn_sel_tg(); [$id, $token, $ids] = pn_sel_make(); pn_sel_tg_texts();
    $_COOKIE = [];
    [$c, $j] = pn_sel_like($token, $ids[1], 1);
    pn_eq([$c, $j['liked'] ?? null], [200, [$ids[1]]]);
    $t = pn_sel_tg_texts();
    pn_ok(count($t) === 1 && str_contains($t[0], 'понравилась'), implode(' | ', $t));
    pn_eq(pn_sel_like($token, 99999, 1)[0], 400, 'не из подборки');
    pn_eq(pn_sel_like($token, $ids[0], 1, ['HTTP_SEC_FETCH_SITE' => 'cross-site'])[0], 403, 'с чужого сайта');
    pn_eq(pn_sel_like($token, $ids[1], 0)[1]['liked'] ?? null, [], 'сняла');
    pn_ok(str_contains(pn_route('GET', '/admin/selections')[2] ?? '', 'Для Анны'), 'список в админке');
});
pn_t('подборка: из заявки — телефон и имя подставлены; у клиента с кабинетом — уведомление «Менеджер подобрал квартиры»', function () {
    [$a] = pn_deal_fixture(); pn_as_manager();
    pn_db()->prepare("insert into leads(kind, name, phone) values ('callback', 'Анна', '+79123456789')")->execute();
    $lid = (int) pn_db()->lastInsertId();
    $_GET = ['lead' => (string) $lid]; $h = pn_route('GET', "/admin/selections/new?lead=$lid")[2]; $_GET = [];   // в бою $_GET заполняет PHP
    pn_ok(str_contains($h, 'value="+7 (912) 345-67-89"'), 'телефон из заявки');
    pn_ok(str_contains($h, 'Анна'), 'имя в названии');
    pn_ok(str_contains(pn_route('GET', '/admin/leads')[2], "/admin/selections/new?lead=$lid"), 'ссылка «Подборка» у заявки');
    [, $token] = pn_sel_make(['phone' => '+7 912 345-67-89', 'notify' => '1']);
    $n = pn_db()->query("select * from notifications where kind = 'selection'")->fetch();
    pn_ok($n && (int) $n['client_id'] === $a && $n['link'] === "/podborka/$token/", 'уведомление в кабинет');
});
pn_t('подборка: ссылка для клиента — домен по-русски (не «xn--…»)', function () {
    pn_deal_fixture(); pn_setting_set('domain', 'платформа.com');
    [$id, $token] = pn_sel_make();
    pn_ok(str_contains(pn_route('GET', "/admin/selections/$id")[2], "https://платформа.com/podborka/$token/"), 'ссылка');
});
pn_t('подборка: в «Избранном» кабинета — «Подборки от менеджера» (по номеру клиента); чужие — нет', function () {
    [$a, $b] = pn_deal_fixture();
    [, $token] = pn_sel_make(['phone' => '+7 912 345-67-89']);            // номер клиента $a
    pn_sel_make(['title' => 'Для другого', 'phone' => '+7 999 555-44-33']);
    pn_as_client($a);
    $h = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(str_contains($h, 'Подборки от менеджера') && str_contains($h, "href=\"/podborka/$token/\"") && str_contains($h, 'Для Анны'), 'своя подборка');
    pn_ok(!str_contains($h, 'Для другого'), 'чужой нет');
    pn_as_client($b);
    pn_ok(!str_contains(pn_route('GET', '/kabinet/izbrannoe/')[2], 'Подборки от менеджера'), 'у другого клиента раздела нет');
});
pn_t('подборка: менеджер с входом в админку — «+ В подборку» на странице квартиры; добавить в подборку или начать новую', function () {
    pn_deal_fixture(); [$id, , $ids] = pn_sel_make();
    $apt = array_values(array_filter(Repo::apartments(), fn($x) => !in_array((int) $x['id'], $ids, true)))[0];
    $_COOKIE = [];
    pn_ok(!str_contains(pn_route('GET', "/kvartiry/{$apt['slug']}/")[2], 'admin/selections/add'), 'посетителю — нет');
    pn_as_manager(); $_COOKIE['pn_admin'] = 'x';
    pn_ok(str_contains(pn_route('GET', "/kvartiry/{$apt['slug']}/")[2], "admin/selections/add?apt={$apt['id']}"), 'менеджеру — есть');
    $_GET = ['apt' => (string) $apt['id']]; $h = pn_route('GET', '/admin/selections/add')[2]; $_GET = [];
    pn_ok(str_contains($h, 'Для Анны') && str_contains($h, 'name="sel"'), 'выбор подборки');
    [$c] = pn_route('POST', '/admin/selections/add', ['apt' => (string) $apt['id'], 'sel' => (string) $id, '_csrf' => csrf_token()]);
    pn_eq($c, 302);
    pn_eq(json_decode(pn_db()->query("select items from selections where id = $id")->fetchColumn(), true), [...$ids, (int) $apt['id']], 'добавлена в конец');
    $_GET = ['items' => '№' . $apt['id']]; $h = pn_route('GET', '/admin/selections/new')[2]; $_GET = [];
    pn_ok(str_contains($h, '№' . $apt['id']), 'новая подборка — с этой квартирой');
});

// ---- Проверка 06.12 ----
pn_t('подборка: «Нравится» туда-обратно много раз — в Telegram одно сообщение на квартиру', function () {
    pn_deal_fixture(); pn_sel_tg(); [, $token, $ids] = pn_sel_make(); pn_sel_tg_texts(); $_COOKIE = [];
    for ($i = 0; $i < 6; $i++) { pn_sel_like($token, $ids[1], 1); pn_sel_like($token, $ids[1], 0); }
    pn_eq(pn_sel_like($token, $ids[1], 1)[1]['liked'] ?? null, [$ids[1]], 'отметка работает как раньше');
    $t = pn_sel_tg_texts();
    pn_eq(count($t), 1, implode(' | ', $t));
    pn_sel_like($token, $ids[0], 1);
    pn_eq(count(pn_sel_tg_texts()), 1, 'другая квартира — своё сообщение');
});
pn_t('подборка: «+ В подборку», когда в ней уже 20 квартир, — не «добавлена», а «уже 20»', function () {
    pn_deal_fixture(); [$id] = pn_sel_make();
    $full = range(100001, 100020);
    pn_db()->prepare('update selections set items = ? where id = ?')->execute([json_encode($full), $id]);
    $apt = (int) Repo::apartments()[1]['id'];
    $_SESSION['flash'] = null;
    pn_route('POST', '/admin/selections/add', ['apt' => $apt, 'sel' => $id, '_csrf' => csrf_token()]);
    pn_ok(!in_array($apt, sel_ids(pn_db()->query("select items from selections where id = $id")->fetch()), true), 'не добавлена');
    pn_ok(str_contains((string) ($_SESSION['flash'] ?? ''), '20'), 'сообщение: ' . ($_SESSION['flash'] ?? ''));
    pn_ok(!str_contains((string) ($_SESSION['flash'] ?? ''), 'уже видна'), 'не «по ссылке уже видна»');
});
pn_t('подборка: квартиру сняли с сайта — подборку всё равно можно сохранить (менеджер поправил текст)', function () {
    pn_deal_fixture(); [$id, , $ids] = pn_sel_make();
    pn_db()->prepare('update apartments set published = 0 where id = ?')->execute([$ids[1]]);
    $h = pn_route('GET', "/admin/selections/$id")[2];
    preg_match('~<textarea[^>]*name="items"[^>]*>(.*?)</textarea>~s', $h, $m);
    $items = html_entity_decode($m[1] ?? '', ENT_QUOTES);
    [$c] = pn_route('POST', "/admin/selections/$id", ['do' => 'save', 'title' => 'Для Анны — обновлено', 'note' => 'Новый текст', 'phone' => '', 'items' => $items, '_csrf' => csrf_token()]);
    pn_eq($c, 302, 'сохранилось');
    pn_eq(pn_db()->query("select title from selections where id = $id")->fetchColumn(), 'Для Анны — обновлено');
    [$c, , $h] = pn_route('POST', "/admin/selections/$id", ['do' => 'save', 'title' => 'Ещё', 'items' => $items . "\n№99999", '_csrf' => csrf_token()]);
    pn_ok($c === 200 && str_contains($h, '99999'), 'новая неизвестная квартира — по-прежнему ошибка');
});
pn_t('подборка: на странице подборки нет Яндекс Метрики (в адресе — ключ к подборке, в заголовке — имя клиента)', function () {
    pn_deal_fixture(); [, $token] = pn_sel_make(); $_COOKIE = [];
    pn_setting_set('metrika_id', '98765432'); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], 'metrika.js'), 'на обычных страницах Метрика есть');
    pn_ok(!str_contains(pn_sel_get($token)[2], 'metrika.js'), 'на подборке — нет');
});
