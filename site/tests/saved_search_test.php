<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_client()
// 04.12, «что улучшить» №2: поиск с оповещениями. Клиент в каталоге выбирает условия и жмёт «Следить за новыми»; раз в час сайт сверяет
// опубликованные квартиры с сохранёнными условиями: появилась новая подходящая или подешевела найденная — уведомление (кабинет, Telegram, push).
function pn_ss_post(string $path, array $body): array {
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    [$code, , $b] = pn_route('POST', "/api/me/$path", $body);
    unset($_SERVER['HTTP_X_CSRF']);
    return [$code, json_decode($b, true) ?: []];
}
// Новая опубликованная квартира — копия первой из стартовых с нужными полями.
function pn_ss_apt(array $set): int {
    $db = pn_db();
    $src = $db->query('select * from apartments where published = 1 order by id limit 1')->fetch();
    unset($src['id']);
    $src = array_merge($src, ['slug' => 'ss-' . bin2hex(random_bytes(4)), 'market' => 'new', 'published' => 1], $set);
    $cols = array_keys($src);
    $db->prepare('insert into apartments(' . implode(',', $cols) . ') values (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($src));
    return (int) $db->lastInsertId();
}
function pn_ss_notes(): array { return pn_db()->query("select * from notifications where kind = 'search' order by id")->fetchAll(); }
const PN_SS_T0 = 1796886000;   // 2026-12-10 07:00 UTC = 12:00 в Екатеринбурге

pn_t('поиск с оповещениями: сохранить из каталога (условия — без сортировки и вида), повтор — тот же, список, удалить; чужой — нельзя', function () {
    [$a, $b] = pn_deal_fixture(); pn_as_client($a);
    [$c, $j] = pn_ss_post('searches', ['path' => 'kvartiry/novostroyki/', 'query' => 'r=2&pmax=9&sort=p&view=map&x=1']);
    pn_eq([$c, $j['ok'] ?? false], [200, true]);
    $row = pn_db()->query('select * from saved_searches')->fetch();
    pn_eq([(int) $row['client_id'], $row['path'], $row['query']], [$a, 'kvartiry/novostroyki/', 'pmax=9&r=2']);
    pn_ok(str_contains($j['title'], 'Новостройки') && str_contains($j['title'], '2-комн.') && str_contains($j['title'], 'до 9 млн'), 'название: ' . $j['title']);
    pn_ok(is_int($j['n'] ?? null), 'сколько подходит сейчас');
    [, $j2] = pn_ss_post('searches', ['path' => '/kvartiry/novostroyki/', 'query' => '?pmax=9&r=2']);
    pn_eq([$j2['id'] ?? 0, (int) pn_db()->query('select count(*) from saved_searches')->fetchColumn()], [$j['id'], 1], 'повтор — тот же поиск');
    [$c, , $body] = pn_route('GET', '/api/me/searches');
    $l = json_decode($body, true);
    pn_eq([$c, count($l['items']), $l['items'][0]['url']], [200, 1, '/kvartiry/novostroyki/?pmax=9&r=2']);
    pn_eq(pn_ss_post('searches', ['path' => 'admin/', 'query' => ''])[0], 400, 'не каталог');
    pn_eq(pn_ss_post('searches', ['path' => 'kvartiry/rayon/net-takogo/', 'query' => ''])[0], 400, 'нет такой подборки');
    [$c] = pn_route('POST', '/api/me/searches', ['path' => 'kvartiry/', 'query' => '']);
    pn_eq($c, 403, 'без X-CSRF');
    pn_as_client($b);
    pn_eq(pn_ss_post('searches/' . $j['id'] . '/delete', [])[0], 404, 'чужой');
    pn_as_client($a);
    pn_eq(pn_ss_post('searches/' . $j['id'] . '/delete', [])[0], 200);
    pn_eq((int) pn_db()->query('select count(*) from saved_searches')->fetchColumn(), 0);
    $_COOKIE = []; ClientAuth::reset();
    pn_eq(pn_route('GET', '/api/me/searches')[0], 401, 'гость');
});
pn_t('поиск: страница ЖК тоже; не больше 10 поисков у клиента', function () {
    [$a] = pn_deal_fixture(); pn_as_client($a);
    $z = array_values(pn_complexes_full())[0];
    pn_eq(pn_ss_post('searches', ['path' => $z['path'], 'query' => 'r=1'])[0], 200, 'ЖК');
    for ($i = 1; $i <= 9; $i++) pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => "pmax=$i"]);
    [$c, $j] = pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => 'pmax=99']);
    pn_eq([$c, $j['error'] ?? ''], [409, 'limit']);
    pn_ok(str_contains($j['message'] ?? '', '10'), 'объяснение');
});
pn_t('поиск: новая подходящая квартира — одно уведомление со ссылкой на неё, один раз; неподходящая и уже известная — нет', function () {
    [$a] = pn_deal_fixture(); pn_as_client($a);
    pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => 'r=2']);
    pn_eq(searches_run(PN_SS_T0), 0, 'ничего не изменилось');
    pn_ss_apt(['rooms' => 3]);
    pn_eq(searches_run(PN_SS_T0 + 60), 0, '3-комн. — не подходит');
    $id = pn_ss_apt(['rooms' => 2, 'price' => 6100000, 'area' => 58.4]);
    pn_eq(searches_run(PN_SS_T0 + 120), 1);
    $n = pn_ss_notes();
    $slug = pn_db()->query("select slug from apartments where id = $id")->fetchColumn();
    pn_eq([count($n), (int) $n[0]['client_id'], $n[0]['link']], [1, $a, "/kvartiry/$slug/"]);
    pn_ok(str_contains($n[0]['title'], 'Новая квартира') && str_contains($n[0]['body'], '2-комн.') && str_contains($n[0]['body'], '6,1 млн'), $n[0]['title'] . ' / ' . $n[0]['body']);
    pn_eq(searches_run(PN_SS_T0 + 7 * 3600), 0, 'повторно — нет');
    pn_db()->exec("update apartments set published = 0 where id = $id");
    searches_run(PN_SS_T0 + 8 * 3600);
    pn_db()->exec("update apartments set published = 1 where id = $id");
    pn_eq(searches_run(PN_SS_T0 + 8 * 3600 + 60), 0, 'сняли и вернули — не новая');
});
pn_t('поиск: подешевела найденная — уведомление «было/стало»; копейки и подорожание — нет; не чаще раза в 6 часов; ночью — утром', function () {
    [$a] = pn_deal_fixture(); pn_as_client($a);
    $id = pn_ss_apt(['rooms' => 2, 'price' => 8000000]); $id2 = pn_ss_apt(['rooms' => 2, 'price' => 5000000]);
    pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => 'r=2']);
    pn_db()->exec("update apartments set price = 7960000 where id = $id");   // −0,5 % — шум фида: «было» остаётся 8 млн
    pn_db()->exec("update apartments set price = 5300000 where id = $id2");  // подорожала
    pn_eq(searches_run(PN_SS_T0), 0, 'мелочь и подорожание');
    pn_db()->exec("update apartments set price = 7500000 where id = $id");
    pn_eq(searches_run(PN_SS_T0 + 60), 1);
    $n = pn_ss_notes()[0];
    pn_ok(str_contains($n['title'], 'подешевела') && str_contains($n['body'], '7,5 млн') && str_contains($n['body'], 'было 8 млн'), $n['title'] . ' / ' . $n['body']);
    pn_db()->exec("update apartments set price = 4500000 where id = $id2");
    pn_eq(searches_run(PN_SS_T0 + 3600), 0, 'через час — копим');
    $night = PN_SS_T0 + 11 * 3600;                                              // 23:00 в Екатеринбурге
    pn_eq(searches_run($night), 0, 'ночью не будим');
    pn_eq(searches_run(PN_SS_T0 + 22 * 3600), 1, 'утром (10:00) — накопленное');
    pn_ok(str_contains(pn_ss_notes()[1]['body'], '4,5 млн'), 'та самая');
    pn_ss_apt(['rooms' => 2]); pn_ss_apt(['rooms' => 2]);
    pn_db()->exec("update apartments set price = 4000000 where id = $id2");
    pn_eq(searches_run(PN_SS_T0 + 29 * 3600), 1);
    $n = pn_ss_notes()[2];
    pn_ok(str_contains($n['body'], '2 новые') && str_contains($n['body'], '1 подешевела'), $n['body']);
    pn_eq($n['link'], '/kvartiry/?r=2', 'несколько — ссылка на поиск');
});
pn_t('поиск: удалённый аккаунт и чужие поиски не трогаются; удаление аккаунта стирает поиски', function () {
    [$a, $b] = pn_deal_fixture(); pn_as_client($a);
    pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => 'r=2']);
    pn_as_client($b);
    pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => 'r=3']);
    pn_ss_apt(['rooms' => 2]);
    pn_eq(searches_run(PN_SS_T0), 1);
    pn_eq((int) pn_ss_notes()[0]['client_id'], $a, 'только тому, чей поиск подошёл');
    ClientAuth::delete($a, PN_SS_T0);
    pn_eq((int) pn_db()->query("select count(*) from saved_searches where client_id = $a")->fetchColumn(), 0);
});
pn_t('поиск: кнопка «Следить за новыми» в каталоге и на странице ЖК; в «Избранном» — список с удалением', function () {
    [$a] = pn_deal_fixture();
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($h, 'data-ct-watch'), 'каталог');
    $z = array_values(array_filter(pn_complexes_full(), fn($c) => array_filter(Repo::apartments(), fn($x) => $x['complex'] === $c['name'])))[0];
    pn_ok(str_contains(pn_route('GET', '/' . $z['path'])[2], 'data-ct-watch'), 'ЖК');
    pn_as_client($a);
    pn_ss_post('searches', ['path' => 'kvartiry/', 'query' => 'r=2']);
    $h = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(str_contains($h, 'data-kb-srch') && str_contains($h, 'data-kb-unwatch') && str_contains($h, 'href="/kvartiry/?r=2"'), 'список');
    pn_ok(str_contains((string) file_get_contents(__DIR__ . '/../public/assets/js/kabinet.js'), 'pn_watch_pending'), 'гость: поиск сохранится после входа');
    pn_ok(str_contains((string) file_get_contents(__DIR__ . '/../public/assets/js/catalog.js'), 'pn_watch_pending'), 'каталог: запомнить до входа');
});
