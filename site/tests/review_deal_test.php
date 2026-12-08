<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_client(), pn_as_manager()
// 04.12, «что улучшить» №6: настоящие отзывы. Менеджер завершает сделку — клиенту уведомление «Как всё прошло?»; клиент в кабинете ставит
// оценку и пишет отзыв; отзыв попадает в админку скрытым (на проверку), в канал менеджеров — сообщение. Без разрешения клиента на сайт не выходит.
function pn_rv_deal(int $clientId, string $kind = 'kvartira'): int { return deal_create($clientId, $kind, 'Квартира в ЖК Липовый сквер', '', '', null); }
function pn_rv_tg(): void {
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-1005550000001'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) { $GLOBALS['PN_HTTP_LOG'][] = $body; return [200, '{"ok":true,"result":{"message_id":1}}']; };
}
function pn_rv_post(int $dealId, array $body): array {
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    [$code, , $b] = pn_route('POST', "/api/me/deals/$dealId/review", $body);
    unset($_SERVER['HTTP_X_CSRF']);
    return [$code, json_decode($b, true)];
}

pn_t('отзыв: сделку завершили — клиенту «Как всё прошло?» со ссылкой на форму, один раз', function () {
    [$a] = pn_deal_fixture(); $d = pn_rv_deal($a); pn_as_manager();
    $post = fn(string $st) => pn_route('POST', "/admin/deals/$d", ['do' => 'main', 'title' => 'Квартира в ЖК Липовый сквер', 'status' => $st, '_csrf' => csrf_token()]);
    $post('active');
    pn_eq((int) pn_db()->query("select count(*) from notifications where kind = 'review_ask'")->fetchColumn(), 0, 'пока идёт — нет');
    $post('done'); $post('done');
    $n = pn_db()->query("select * from notifications where kind = 'review_ask'")->fetchAll();
    pn_eq(count($n), 1, 'один раз'); pn_eq([(int) $n[0]['client_id'], $n[0]['link']], [$a, "/kabinet/sdelka/$d/otzyv/"]);
});
pn_t('отзыв: форма — только своя завершённая сделка; на странице сделки — приглашение оценить', function () {
    [$a, $b] = pn_deal_fixture(); $d = pn_rv_deal($a); $d2 = pn_rv_deal($a);
    pn_db()->exec("update deals set status = 'done' where id = $d");
    pn_as_client($a);
    [$c, , $h] = pn_route('GET', "/kabinet/sdelka/$d/otzyv/");
    pn_ok($c === 200 && str_contains($h, 'data-kb-review') && str_contains($h, 'name="rating"'), 'форма');
    pn_ok(str_contains(pn_route('GET', "/kabinet/sdelka/$d/")[2], "/kabinet/sdelka/$d/otzyv/"), 'приглашение на странице сделки');
    pn_eq(pn_route('GET', "/kabinet/sdelka/$d2/otzyv/")[0], 404, 'не завершена');
    pn_as_client($b);
    pn_eq(pn_route('GET', "/kabinet/sdelka/$d/otzyv/")[0], 404, 'чужая');
});
pn_t('отзыв: сохраняется скрытым на проверку, тема — по виду сделки; менеджерам — сообщение; второй — нельзя; проверки полей', function () {
    [$a] = pn_deal_fixture(); $d = pn_rv_deal($a, 'remont'); pn_db()->exec("update deals set status = 'done' where id = $d");
    pn_db()->prepare("update clients set name = 'Анна' where id = ?")->execute([$a]);
    pn_rv_tg(); pn_as_client($a);
    pn_eq(pn_rv_post($d, ['rating' => 6, 'text' => 'Всё отлично, спасибо команде!', 'publish' => 1])[1]['error'] ?? '', 'rating');
    pn_eq(pn_rv_post($d, ['rating' => 5, 'text' => 'ок', 'publish' => 1])[1]['error'] ?? '', 'text');
    [$code, $j] = pn_rv_post($d, ['rating' => 4, 'text' => 'Ремонт сделали в срок, <b>прораб</b> на связи.', 'name' => '', 'publish' => 1]);
    pn_eq([$code, $j['ok'] ?? false], [200, true]);
    $r = pn_db()->query("select * from reviews where deal_id = $d")->fetch();
    pn_eq([$r['rating'], $r['published'], $r['is_demo'], $r['topic'], $r['name'], $r['allow_publish'], (int) $r['client_id']], [4, 0, 0, 'renovation', 'Анна', 1, $a]);
    pn_ok(!str_contains($r['text'], '<b>'), 'без тегов');
    pn_ok(str_contains(implode(' ', $GLOBALS['PN_HTTP_LOG']), "Новый отзыв по сделке №$d"), 'менеджерам');
    pn_eq(pn_rv_post($d, ['rating' => 5, 'text' => 'Ещё один отзыв, повторно', 'publish' => 1])[0], 409, 'второй — нельзя');
    pn_ok(str_contains(pn_route('GET', "/kabinet/sdelka/$d/otzyv/")[2], 'Спасибо'), 'после — «спасибо»');
});
pn_t('отзыв: без разрешения клиента на сайт не выходит, даже если его опубликовать в админке', function () {
    [$a] = pn_deal_fixture(); $d = pn_rv_deal($a); pn_db()->exec("update deals set status = 'done' where id = $d");
    pn_as_client($a);
    pn_rv_post($d, ['rating' => 5, 'text' => 'Только для вас: всё хорошо, спасибо.', 'publish' => 0]);
    pn_db()->exec("update reviews set published = 1 where deal_id = $d");
    $vis = pn_visible_reviews(Repo::reviews(), []);
    pn_ok(!array_filter($vis, fn($r) => str_contains($r['text'], 'Только для вас')), 'не на сайте');
});
