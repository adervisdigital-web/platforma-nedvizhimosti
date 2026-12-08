<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture()
// 04.12, «что улучшить на сайте» №2: история цен квартир (триггер в базе — ловит и фиды, и админку). Цена снизилась за 30 дней на 1 % и больше —
// на карточке «Подешевела на …» и старая цена зачёркнута, на странице квартиры — «было». Клиентам с квартирой в избранном: подешевела —
// уведомление «было/стало»; снята с продажи (не вернули за 2 часа) — «снята с продажи» со ссылкой на похожие. Только днём, по разу.
function pn_pd_fixture(): array {
    [$a, $b] = pn_deal_fixture(); $GLOBALS['PN_NOW'] = time(); $GLOBALS['PN_PRICE_RESET'] = true;
    $apt = array_values(array_filter(Repo::apartments(), fn($x) => !$x['discount_pct'] && !$x['special']))[0];   // без своей метки на фото
    return [$a, $b, $apt];
}
function pn_pd_day(int $from): int {   // ближайший момент не раньше $from, когда в Екатеринбурге 9–21
    for ($t = $from; ; $t += 3600) { $h = (int) (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('Asia/Yekaterinburg'))->format('G'); if ($h >= 10 && $h < 20) return $t; }
}
function pn_pd_night(int $from): int {
    for ($t = $from; ; $t += 3600) { $h = (int) (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('Asia/Yekaterinburg'))->format('G'); if ($h >= 0 && $h < 6) return $t; }
}
function pn_pd_notes(string $kind = ''): array { return pn_db()->query("select * from notifications where kind like 'fav_%'" . ($kind ? " and kind = '$kind'" : '') . ' order by id')->fetchAll(); }

pn_t('цены: каждое изменение цены пишется в историю (и из админки, и из фида), та же цена — нет', function () {
    [, , $apt] = pn_pd_fixture(); $id = (int) $apt['id'];
    pn_db()->exec("update apartments set price = price where id = $id");
    pn_db()->exec("update apartments set price = 7000000 where id = $id");
    pn_db()->exec("update apartments set price = 6800000 where id = $id");
    $h = pn_db()->query("select old_price, new_price from price_history where apartment_id = $id order by id")->fetchAll(PDO::FETCH_NUM);
    pn_eq(count($h), 2); pn_eq(array_map('intval', $h[1]), [7000000, 6800000]);
});
pn_t('цены: снижение за 30 дней — «Подешевела на …» и зачёркнутая цена в каталоге, «было» на странице квартиры, в данных главной; мелочь и старое — нет', function () {
    [, , $apt] = pn_pd_fixture(); $id = (int) $apt['id'];
    pn_db()->exec("update apartments set price = 7800000 where id = $id"); pn_db()->exec('delete from price_history');   // точка отсчёта
    pn_db()->exec("update apartments set price = 7500000 where id = $id");
    $GLOBALS['PN_PRICE_RESET'] = true;
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($h, "Подешевела на 300\u{00A0}000\u{00A0}₽") && str_contains($h, '<s>7 800 000 ₽</s>'), 'каталог');
    $slug = pn_db()->query("select slug from apartments where id = $id")->fetchColumn();
    pn_ok(str_contains(pn_route('GET', "/kvartiry/$slug/")[2], 'было 7 800 000 ₽'), 'страница квартиры');
    $it = array_values(array_filter(array_map('pn_item_proto', Repo::apartments()), fn($x) => $x['id'] === $id))[0];
    pn_eq($it['was'] ?? null, 7800000, 'главная (данные карточек)');
    pn_db()->exec("update price_history set at = '2020-01-01 00:00:00' where apartment_id = $id");
    $GLOBALS['PN_PRICE_RESET'] = true;
    pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'Подешевела на'), 'старше 30 дней — не показываем');
    pn_db()->exec("update apartments set price = 7470000 where id = $id");   // −0,4 %
    $GLOBALS['PN_PRICE_RESET'] = true;
    pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'Подешевела на'), 'мелочь — не показываем');
});
pn_t('избранное: подешевела — уведомление «было/стало» тем, у кого она в избранном, один раз; подорожала и мелочь — нет; ночью — утром', function () {
    [$a, $b, $apt] = pn_pd_fixture(); $id = (int) $apt['id'];
    fav_toggle($a, $id, true);
    pn_db()->exec("update apartments set price = 7800000 where id = $id");
    favs_run(pn_pd_day(time())); pn_db()->exec("delete from notifications");
    pn_db()->exec("update apartments set price = 7790000 where id = $id");   // мелочь
    pn_db()->exec("update apartments set price = 7900000 where id = $id");   // подорожала
    pn_eq(favs_run(pn_pd_day(time())), 0, 'мелочь и подорожание');
    pn_db()->exec("update apartments set price = 7400000 where id = $id");
    pn_eq(favs_run(pn_pd_night(time())), 0, 'ночью — нет');
    pn_eq(favs_run(pn_pd_day(time())), 1);
    $n = pn_pd_notes();
    pn_eq([count($n), (int) $n[0]['client_id'], $n[0]['kind']], [1, $a, 'fav_price']);
    pn_ok(str_contains($n[0]['body'], '7,4 млн') && str_contains($n[0]['body'], 'было 7,9 млн'), $n[0]['body']);
    pn_eq(favs_run(pn_pd_day(time())), 0, 'повторно — нет');
});
pn_t('избранное: сняли с продажи и не вернули за 2 часа — «снята с продажи» со ссылкой на похожие; вернули — молчим; удалили — тоже сообщаем', function () {
    [$a, , $apt] = pn_pd_fixture(); $id = (int) $apt['id'];
    $other = (int) Repo::apartments()[1]['id'];
    fav_toggle($a, $id, true); fav_toggle($a, $other, true);
    $day = pn_pd_day(time()); $off = fn(int $ago) => pn_db()->exec("update apt_off set at = '" . gmdate('Y-m-d H:i:s', $day - $ago) . "'");   // время снятия — явно
    pn_db()->exec("update apartments set published = 0 where id = $id"); $off(3600);
    pn_eq(favs_run($day), 0, 'прошло меньше 2 часов — ждём');
    pn_db()->exec("update apartments set published = 1 where id = $id"); $off(3 * 3600);
    pn_eq(favs_run($day), 0, 'вернули — не сообщаем');
    pn_db()->exec("update apartments set published = 0 where id = $id"); $off(3 * 3600);
    pn_eq(favs_run($day), 1);
    $n = pn_pd_notes('fav_off')[0];
    pn_eq([(int) $n['client_id']], [$a]);
    pn_ok(str_contains($n['title'], 'снята с продажи') && str_starts_with($n['link'], '/kvartiry/?') && str_contains($n['link'], 'r='), $n['title'] . ' ' . $n['link']);
    pn_eq(favs_run($day + 60), 0, 'повторно — нет');
    pn_db()->exec("delete from apartments where id = $other"); $off(3 * 3600);
    pn_eq(favs_run($day + 120), 1, 'удалённая — тоже');
});
pn_t('избранное: сняли разом много (выключили фид) или демо при запуске — «снята с продажи» не шлём', function () {
    [$a, , $apt] = pn_pd_fixture(); $id = (int) $apt['id'];
    fav_toggle($a, $id, true);
    $day = pn_pd_day(time()); $old = gmdate('Y-m-d H:i:s', $day - 3 * 3600);
    pn_db()->exec("update apartments set published = 0 where id = $id");
    for ($i = 0; $i < PN_OFF_MASS; $i++) pn_db()->exec("insert into apt_off(apartment_id, rooms, price) values (" . (100000 + $i) . ", 2, 5000000)");
    pn_db()->exec("update apt_off set at = '$old'");
    pn_eq(favs_run($day), 0, 'массовое снятие');
    pn_eq((int) pn_db()->query('select count(*) from apt_off')->fetchColumn(), 0, 'отметки убраны');
    pn_db()->exec("update apartments set description = 'Квартира от застройщика' where id <> $id");   // остальные — настоящие, иначе запуск откажет
    pn_db()->exec("update apartments set published = 1, description = 'Описание демонстрационное.' where id = $id");
    pn_ok(pn_launch_go(true)['done'], 'запуск выполнен');
    pn_eq((int) pn_db()->query("select published from apartments where id = $id")->fetchColumn(), 0, 'демо снята');
    pn_eq((int) pn_db()->query("select count(*) from apt_off where apartment_id = $id")->fetchColumn(), 0, 'демо при запуске — без отметки');
});
pn_t('цены: в «Избранном» кабинета — «Подешевела на …» и зачёркнутая цена; на странице квартиры — «История цены» (график), без изменений — нет', function () {
    [$a, , $apt] = pn_pd_fixture(); $id = (int) $apt['id'];
    $slug = pn_db()->query("select slug from apartments where id = $id")->fetchColumn();
    pn_ok(!str_contains(pn_route('GET', "/kvartiry/$slug/")[2], 'id="price-hist"'), 'без изменений — раздела нет');
    pn_db()->exec("update apartments set price = 7800000 where id = $id"); pn_db()->exec('delete from price_history');
    pn_db()->exec("update apartments set price = 7600000 where id = $id");
    pn_db()->exec("update apartments set price = 7500000 where id = $id");
    $GLOBALS['PN_PRICE_RESET'] = true;
    fav_toggle($a, $id, true); pn_as_client($a);
    $h = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(str_contains($h, "Подешевела на 300\u{00A0}000\u{00A0}₽") && str_contains($h, '<s>7 800 000 ₽</s>'), 'избранное');
    $h = pn_route('GET', "/kvartiry/$slug/")[2];
    pn_ok(str_contains($h, 'id="price-hist"') && str_contains($h, 'История цены') && str_contains($h, '<svg') && str_contains($h, '7,8 млн') && str_contains($h, '7,5 млн'), 'история цены');
});
