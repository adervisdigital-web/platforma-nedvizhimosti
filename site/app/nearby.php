<?php
// «Что рядом» (05.12, «что улучшить на сайте» №3): школы, сады, поликлиники, аптеки, магазины, остановки, метро и парки вокруг ЖК —
// из OpenStreetMap (Overpass API) по координатам ЖК. Итог по видам (сколько в радиусе и ближайшее с расстоянием) — в complexes.nearby.
// Обновление раз в 30 дней: feeds:run берёт до 3 устаревших ЖК за запуск (нагрузка на Overpass — копеечная), cli nearby:update [--force] — все.
// Сбой Overpass — прежние данные остаются. На странице ЖК — раздел «Что рядом», у квартиры — строка «Рядом: школа 450 м · …».
// Лицензия OSM (ODbL) требует указать источник — подпись «© участники OpenStreetMap» под разделом.
// Серверы Overpass по очереди: основной бывает перегружен (502 «at capacity»), тогда пробуем зеркала (Mail.ru — в России, kumi).
const PN_NEARBY_URLS = ['https://overpass-api.de/api/interpreter', 'https://maps.mail.ru/osm/tools/overpass/api/interpreter', 'https://overpass.kumi.systems/api/interpreter'];
const PN_NEARBY_TTL = 30 * 86400;
// вид => [условие Overpass, радиус, м; подпись; «ближайшая/ий»]
const PN_NEARBY_KINDS = [
    'school' => ['[amenity=school]', 1000, 'Школы', 'ближайшая'],
    'kindergarten' => ['[amenity=kindergarten]', 1000, 'Детские сады', 'ближайший'],
    'clinic' => ['[amenity~"^(clinic|hospital|doctors)$"]', 1500, 'Клиники и поликлиники', 'ближайшая'],
    'pharmacy' => ['[amenity=pharmacy]', 1000, 'Аптеки', 'ближайшая'],
    'shop' => ['[shop~"^(supermarket|convenience)$"]', 1000, 'Магазины у дома', 'ближайший'],
    'stop' => ['[highway=bus_stop]', 600, 'Остановки транспорта', 'ближайшая'],
    'tram' => ['[railway=tram_stop]', 600, '', ''],                       // трамвай — тоже «остановки»
    'metro' => ['[station=subway]', 2500, 'Метро', 'станция'],
    'park' => ['[leisure=park]', 1000, 'Парки и скверы', 'ближайший'],
];

function pn_geo_m(float $lat1, float $lng1, float $lat2, float $lng2): int {
    $r = 6371000; $p = M_PI / 180;
    $a = sin(($lat2 - $lat1) * $p / 2) ** 2 + cos($lat1 * $p) * cos($lat2 * $p) * sin(($lng2 - $lng1) * $p / 2) ** 2;
    return (int) round(2 * $r * asin(min(1, sqrt($a))));
}
function pn_nearby_dist(int $m): string {   // неразрывный пробел: «м» не отрывается от числа
    return $m < 1000 ? (int) (round($m / 10) * 10) . "\u{00A0}м" : str_replace('.', ',', (string) round($m / 1000, 1)) . "\u{00A0}км";
}

// Запросить и сохранить «что рядом» для ЖК. false — нет координат или Overpass не ответил (прежние данные не трогаем).
function nearby_update(int $complexId, int $now): bool {
    // closeCursor: незакрытый запрос держит «снимок» базы (WAL), и пока мы ждём Overpass, запись другого процесса (tg:poll) делает наш update
    // невозможным — «database is locked» сразу, без ожидания (так и упало на сервере 05.12)
    $st = pn_db()->prepare('select lat, lng from complexes where id = ?'); $st->execute([$complexId]); $c = $st->fetch(); $st->closeCursor();
    if (!$c || $c['lat'] === null || $c['lng'] === null) return false;
    $lat = (float) $c['lat']; $lng = (float) $c['lng'];
    $q = '[out:json][timeout:25];(';
    foreach (PN_NEARBY_KINDS as [$cond, $r]) $q .= "nwr(around:$r,$lat,$lng)$cond;";
    $q .= ');out center tags;';
    $site = pn_domain_label(Repo::settingsAll());
    $j = null;
    foreach (PN_NEARBY_URLS as $url) {
        [$code, $body] = pn_http('POST', $url, ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            http_build_query(['data' => $q]), [CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40,
            CURLOPT_USERAGENT => 'PlatformaSite/1.0' . ($site !== '' ? " (+https://$site)" : '')]);
        $j = $code === 200 ? json_decode((string) $body, true) : null;
        // ответ с данными (у зеркал при сбое бывает 200 с HTML); при тайм-ауте или нехватке памяти Overpass отвечает 200 с «remark: runtime error»
        // и неполным списком — его не сохраняем, иначе у ЖК на 30 дней пропали бы метро и школы (и квартиры — из фильтров «Метро», «Школа»)
        if (is_array($j) && isset($j['elements']) && is_array($j['elements']) && !str_contains((string) ($j['remark'] ?? ''), 'runtime error')) break;
        $j = null;
    }
    if ($j === null) return false;
    $out = [];
    foreach ($j['elements'] as $e) {
        $t = (array) ($e['tags'] ?? []);
        $elat = $e['lat'] ?? $e['center']['lat'] ?? null; $elng = $e['lon'] ?? $e['center']['lon'] ?? null;
        if ($elat === null || $elng === null) continue;
        $kind = match (true) {
            ($t['amenity'] ?? '') === 'school' => 'school', ($t['amenity'] ?? '') === 'kindergarten' => 'kindergarten',
            in_array($t['amenity'] ?? '', ['clinic', 'hospital', 'doctors'], true) => 'clinic', ($t['amenity'] ?? '') === 'pharmacy' => 'pharmacy',
            in_array($t['shop'] ?? '', ['supermarket', 'convenience'], true) => 'shop', ($t['station'] ?? '') === 'subway' => 'metro',
            ($t['highway'] ?? '') === 'bus_stop' || ($t['railway'] ?? '') === 'tram_stop' => 'stop', ($t['leisure'] ?? '') === 'park' => 'park', default => null };
        if ($kind === null) continue;
        $m = pn_geo_m($lat, $lng, (float) $elat, (float) $elng);
        $name = mb_substr(trim((string) pn_plain((string) ($t['name'] ?? ''))), 0, 80);
        $o = $out[$kind] ?? ['n' => 0, 'm' => PHP_INT_MAX, 'name' => ''];
        $o['n']++;
        if ($m < $o['m']) { $o['m'] = $m; $o['name'] = $name; }
        $out[$kind] = $o;
    }
    pn_db()->prepare('update complexes set nearby = ?, nearby_at = ? where id = ?')->execute([json_encode($out, JSON_UNESCAPED_UNICODE), gmdate('Y-m-d H:i:s', $now), $complexId]);
    return true;
}
// Cron (feeds:run): до $limit ЖК с координатами, у которых данных нет или они старше 30 дней. Возвращает, сколько обновлено.
// Только ЖК с квартирами на сайте (у фида Н-маркета сотни ЖК, часть — скрытые застройщики), сначала те, у кого данных нет совсем.
// $budget — секунд на запуск (0 — без предела): при медленном Overpass cron не растягивается на час. CLI nearby:update — без предела.
const PN_NEARBY_PER_RUN = 12;                       // за запуск feeds:run (раз в час): 300 новых ЖК — за сутки, а не за четыре
const PN_NEARBY_SHOWN = 'exists (select 1 from apartments a where a.complex_id = complexes.id and a.published = 1)';
function nearby_run(int $now, int $limit = PN_NEARBY_PER_RUN, bool $force = false, float $budget = 300): int {
    $st = pn_db()->prepare('select id from complexes where lat is not null and lng is not null and ' . PN_NEARBY_SHOWN
        . ($force ? '' : ' and (nearby_at is null or nearby_at < ?)') . ' order by nearby_at is not null, nearby_at, id limit ' . (int) $limit);
    $st->execute($force ? [] : [gmdate('Y-m-d H:i:s', $now - PN_NEARBY_TTL)]);
    $n = 0; $t0 = microtime(true);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (nearby_update((int) $id, $now)) $n++;
        if ($budget > 0 && microtime(true) - $t0 > $budget) break;
    }
    return $n;
}
// Сколько ЖК с квартирами на сайте ещё без «Что рядом» (launch:check).
function nearby_missing(): int {
    return (int) pn_db()->query('select count(*) from complexes where lat is not null and lng is not null and nearby_at is null and ' . PN_NEARBY_SHOWN)->fetchColumn();
}
// Для шаблонов: [вид => [подпись, сколько, ближайшее (имя), расстояние строкой]] в порядке PN_NEARBY_KINDS, только то, что есть.
function pn_nearby_view(?string $json): array {
    $nb = json_decode((string) $json, true);
    if (!is_array($nb)) return [];
    $o = [];
    foreach (PN_NEARBY_KINDS as $k => [, $r, $label, $near]) {
        if ($label === '' || empty($nb[$k]['n'])) continue;
        $o[$k] = ['label' => $label, 'n' => (int) $nb[$k]['n'], 'r' => $r, 'name' => (string) ($nb[$k]['name'] ?? ''), 'near' => $near, 'dist' => pn_nearby_dist((int) $nb[$k]['m'])];
    }
    return $o;
}
// Строка у квартиры: «школа 450 м · сад 300 м · метро 1,2 км».
function pn_nearby_line(?string $json): string {
    $v = pn_nearby_view($json); $p = [];
    foreach (['school' => 'школа', 'kindergarten' => 'сад', 'metro' => 'метро', 'stop' => 'остановка', 'shop' => 'магазин'] as $k => $w)
        if (isset($v[$k])) $p[] = $w . ' ' . $v[$k]['dist'];
    return implode(' · ', array_slice($p, 0, 4));
}
