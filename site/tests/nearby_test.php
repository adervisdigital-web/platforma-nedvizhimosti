<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12, «что улучшить на сайте» №3: «Что рядом» на странице ЖК — школы, сады, поликлиники, аптеки, магазины, остановки, метро, парки
// с расстояниями. Данные — OpenStreetMap (Overpass API) по координатам ЖК, раз в 30 дней (cron feeds:run, по PN_NEARBY_PER_RUN ЖК за запуск; cli nearby:update).
// У квартиры — строка «Рядом: школа 450 м · сад 300 м · метро 1,2 км». Сбой Overpass — старые данные остаются.
function pn_nb_fixture(): array {
    pn_test_db(); $GLOBALS['PN_NOW'] = 1_800_000_000;
    $z = null; foreach (pn_complexes_full() as $c) foreach (Repo::apartments() as $a) if ($a['complex'] === $c['name'] && $c['lat']) { $z = $c; break 2; }
    $GLOBALS['PN_HTTP_LOG'] = [];
    $lat = $z['lat']; $lng = $z['lng'];
    $el = fn(float $dLat, array $tags, string $type = 'node') => $type === 'node' ? ['type' => 'node', 'lat' => $lat + $dLat, 'lon' => $lng, 'tags' => $tags]
        : ['type' => $type, 'center' => ['lat' => $lat + $dLat, 'lon' => $lng], 'tags' => $tags];
    $GLOBALS['PN_OVERPASS'] = ['elements' => [
        $el(0.004, ['amenity' => 'school', 'name' => 'Школа № 7'], 'way'),      // ~445 м
        $el(0.008, ['amenity' => 'school', 'name' => 'Гимназия № 2']),
        $el(0.0027, ['amenity' => 'kindergarten', 'name' => 'Детский сад № 15']), // ~300 м
        $el(0.011, ['station' => 'subway', 'railway' => 'station', 'name' => 'Площадь 1905 года']),   // ~1,2 км
        $el(0.0013, ['highway' => 'bus_stop', 'name' => 'Мраморская']),
        $el(0.002, ['shop' => 'supermarket', 'name' => 'Пятёрочка']),
        $el(0.003, ['amenity' => 'pharmacy']),
    ]];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) {
        $GLOBALS['PN_HTTP_LOG'][] = [$url, $body];
        return isset($GLOBALS['PN_OVERPASS']) ? [200, json_encode($GLOBALS['PN_OVERPASS'], JSON_UNESCAPED_UNICODE)] : [504, 'timeout'];
    };
    return [$z, $a];
}

pn_t('рядом: запрос в Overpass по координатам ЖК, итог по видам — сколько и ближайшее с расстоянием', function () {
    [$z] = pn_nb_fixture();
    pn_ok(nearby_update((int) $z['id'], pn_now()), 'обновлено');
    pn_ok(str_contains($GLOBALS['PN_HTTP_LOG'][0][0], 'overpass') && str_contains(urldecode((string) $GLOBALS['PN_HTTP_LOG'][0][1]), 'around:'), 'запрос');
    $nb = json_decode((string) pn_db()->query("select nearby from complexes where id = {$z['id']}")->fetchColumn(), true);
    pn_eq([$nb['school']['n'], $nb['school']['name'], $nb['kindergarten']['n'], $nb['metro']['name'], $nb['pharmacy']['n']], [2, 'Школа № 7', 1, 'Площадь 1905 года', 1]);
    pn_ok(abs($nb['school']['m'] - 445) < 15 && abs($nb['metro']['m'] - 1223) < 30, 'расстояния: ' . $nb['school']['m'] . ', ' . $nb['metro']['m']);
    pn_ok(!isset($nb['park']), 'чего нет — того нет');
});
pn_t('рядом: Overpass не ответил — прежние данные остаются; cron обновляет только устаревшие (30 дней), по PN_NEARBY_PER_RUN за раз', function () {
    [$z] = pn_nb_fixture();
    nearby_update((int) $z['id'], pn_now());
    $before = pn_db()->query("select nearby from complexes where id = {$z['id']}")->fetchColumn();
    unset($GLOBALS['PN_OVERPASS']);
    pn_ok(!nearby_update((int) $z['id'], pn_now() + 40 * 86400), 'сбой');
    pn_eq(pn_db()->query("select nearby from complexes where id = {$z['id']}")->fetchColumn(), $before, 'данные на месте');
    $GLOBALS['PN_OVERPASS'] = ['elements' => []]; $GLOBALS['PN_HTTP_LOG'] = [];
    pn_db()->exec("update complexes set nearby_at = '" . gmdate('Y-m-d H:i:s', pn_now()) . "' where id = {$z['id']}");
    nearby_run(pn_now() + 86400);
    $n = (int) pn_db()->query("select count(*) from complexes c where lat is not null and lng is not null and id <> {$z['id']} and exists (select 1 from apartments a where a.complex_id = c.id and a.published = 1)")->fetchColumn();
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), min(PN_NEARBY_PER_RUN, $n), 'не больше PN_NEARBY_PER_RUN за запуск, свежий не трогаем');
});
pn_t('рядом: раздел «Что рядом» на странице ЖК (с источником OSM) и строка у квартиры', function () {
    [$z] = pn_nb_fixture();
    nearby_update((int) $z['id'], pn_now());
    $h = pn_route('GET', '/' . $z['path'])[2];
    pn_ok(str_contains($h, 'id="nearby"') && str_contains($h, 'Что рядом'), 'раздел');
    pn_ok(str_contains($h, 'Школа № 7') && str_contains($h, "450\u{00A0}м") && str_contains($h, 'Площадь 1905 года') && str_contains($h, "1,2\u{00A0}км"), 'содержимое');
    pn_ok(str_contains($h, 'OpenStreetMap'), 'источник');
    $slug = pn_db()->query("select slug from apartments where complex_id = {$z['id']} and published = 1 limit 1")->fetchColumn();
    $h = pn_route('GET', "/kvartiry/$slug/")[2];
    pn_ok(str_contains($h, 'Рядом:') && str_contains($h, "школа 450\u{00A0}м") && str_contains($h, "метро 1,2\u{00A0}км"), 'строка у квартиры');
});
pn_t('рядом: основной Overpass перегружен — берём ответ зеркала; у зеркала 200 с HTML вместо данных — следующее', function () {
    [$z] = pn_nb_fixture();
    $ok = $GLOBALS['PN_OVERPASS'];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) use ($ok) {
        $GLOBALS['PN_HTTP_LOG'][] = [$url, $body];
        if (str_contains($url, 'overpass-api.de')) return [502, 'at capacity'];
        if (str_contains($url, 'mail.ru')) return [200, '<html>runtime error</html>'];
        return [200, json_encode($ok, JSON_UNESCAPED_UNICODE)];
    };
    pn_ok(nearby_update((int) $z['id'], pn_now()), 'обновлено с третьего');
    pn_eq(count($GLOBALS['PN_HTTP_LOG']), 3);
});
pn_t('рядом: пока ждём Overpass, другая задача пишет в базу (tg:poll раз в минуту) — сохранение не падает («database is locked»)', function () {
    [$z] = pn_nb_fixture();
    $ok = $GLOBALS['PN_OVERPASS'];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) use ($ok) {
        $other = new PDO($GLOBALS['PN_DSN']); $other->exec('PRAGMA busy_timeout = 2000');   // другой процесс
        $other->exec("insert into settings(key, value) values ('tg_offset', '1') on conflict(key) do update set value = excluded.value");
        $other = null;
        return [200, json_encode($ok, JSON_UNESCAPED_UNICODE)];
    };
    pn_ok(nearby_update((int) $z['id'], pn_now()), 'сохранено');
});
pn_t('рядом: cron — только ЖК с квартирами на сайте, сначала новые; по PN_NEARBY_PER_RUN за запуск и в пределах времени', function () {
    // 05.12, репетиция запуска на фиде ~2000 квартир: было по 3 ЖК в час подряд по всем ЖК, включая скрытые, — фид Н-маркета (сотни ЖК)
    // заполнялся бы днями, а фильтры «Метро до 1 км» и «Школа до 500 м» всё это время не находили новые ЖК
    pn_nb_fixture(); $db = pn_db(); $now = pn_now();
    $db->exec("update complexes set nearby = '{}', nearby_at = '" . gmdate('Y-m-d H:i:s', $now) . "'");
    $cx = $db->prepare("insert into complexes(slug, name, lat, lng) values (?, ?, 56.8, 60.6)");
    $ap = $db->prepare("insert into apartments(slug, market, rooms, area, floor, floors, price, finish, complex_id, published) values (?, 'new', 1, 40, 3, 9, 5000000, 'without', ?, 1)");
    for ($i = 1; $i <= PN_NEARBY_PER_RUN + 1; $i++) { $cx->execute(["nb-$i", "ЖК Новый $i"]); $ap->execute(["nb-a$i", (int) $db->lastInsertId()]); }
    $cx->execute(['nb-hidden', 'ЖК Без квартир']); $hidden = (int) $db->lastInsertId();
    $GLOBALS['PN_OVERPASS'] = ['elements' => []]; $GLOBALS['PN_HTTP_LOG'] = [];
    pn_eq(nearby_run($now), PN_NEARBY_PER_RUN, 'первый запуск');
    pn_eq(nearby_run($now), 1, 'второй — оставшийся новый');
    pn_eq(nearby_run($now), 0, 'больше нечего: свежие не трогаем, ЖК без квартир не запрашиваем');
    pn_ok($db->query("select nearby_at from complexes where id = $hidden")->fetchColumn() === null, 'ЖК без квартир — без запроса');
    $db->exec("update complexes set nearby_at = null where slug like 'nb-%'"); $GLOBALS['PN_HTTP_LOG'] = [];
    pn_eq(nearby_run($now, PN_NEARBY_PER_RUN, false, 1e-9), 1, 'время вышло — после первого ЖК остановились');
    pn_ok(PN_NEARBY_PER_RUN >= 10, 'за час — не меньше 10 ЖК');
});
pn_t('launch:check — пункт «Что рядом»: сколько ЖК на сайте ещё без данных и как дополнить сразу', function () {
    pn_nb_fixture(); $db = pn_db();
    $db->exec("update complexes set nearby_at = null");
    $it = null; foreach (pn_launch_status() as $x) if (str_starts_with($x['name'], '«Что рядом»')) $it = $x;
    pn_ok($it && !$it['ok'] && str_contains($it['todo'], 'nearby:update'), 'не готово: ' . ($it['todo'] ?? 'нет пункта'));
    $db->exec("update complexes set nearby = '{}', nearby_at = datetime('now')");
    $it = null; foreach (pn_launch_status() as $x) if (str_starts_with($x['name'], '«Что рядом»')) $it = $x;
    pn_ok($it && $it['ok'], 'у всех ЖК на сайте есть данные');
});
