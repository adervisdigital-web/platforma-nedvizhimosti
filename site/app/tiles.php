<?php
// Плитки карты OpenStreetMap через наш сервер: /tiles/z/x/y.png (04.12, к запуску). Браузер посетителя обращается только к нашему сайту —
// его IP не уходит на зарубежный сервер (152-ФЗ). Скачанная плитка кладётся в public/tiles/z/x/y.png, дальше её отдаёт сам веб-сервер
// (.htaccess: файл есть — PHP не вызывается). Правила OSM (operations.osmfoundation.org/policies/tiles): свой User-Agent с адресом сайта,
// кэш, без массовой выкачки — поэтому только район Екатеринбурга, лимит промахов кэша с одного адреса (IPv6 — по /64), общий суточный
// лимит и предел места на диске (иначе через нас можно выкачивать карту и забить хостинг). Старые плитки удаляет backup:run.
// В JS — PN.tiles() и PN.mapZoom() в assets/js/data.js (там те же границы). Витрина (без PHP) берёт плитки у OSM напрямую.
const PN_TILE_ZMIN = 9, PN_TILE_ZMAX = 18, PN_TILE_ZCITY = 14;              // с зума 14 — только агломерация
const PN_TILE_REGION = [55.8, 58.8, 57.8, 62.4];                            // [юг, запад, север, восток]: Екатеринбург и окрестности ~120 км
const PN_TILE_CITY = [56.35, 59.7, 57.2, 61.1];                             // агломерация: Екб, Первоуральск, Ревда, Полевской, Сысерть, Арамиль, Берёзовский, В. Пышма
const PN_TILE_MISS_PER_IP = 300, PN_TILE_MISS_WINDOW = 600;                 // промахов кэша за 10 минут с одного адреса
const PN_TILE_MISS_DAY = 5000;                                              // промахов за сутки со всех адресов (~150 МБ)
const PN_TILE_MAX_BYTES = 1536 * 1024 * 1024;                               // кэш больше 1,5 ГБ — новые плитки не качаем (размер считает backup:run)

function pn_tiles_dir(): string { return $GLOBALS['PN_TILES_DIR'] ?? pn_config()['root'] . '/public/tiles'; }
function pn_tile_day_cap(): int { return (int) ($GLOBALS['PN_TILE_DAY_CAP'] ?? PN_TILE_MISS_DAY); }
// User-Agent по правилам OSM: кто и откуда. База занята — без адреса сайта (плитка важнее).
function pn_tile_ua(): string {
    try { return 'PlatformaNedvizhimosti/1.0 (+' . pn_site_url(Repo::settingsAll()) . ')'; } catch (Throwable $e) { return 'PlatformaNedvizhimosti/1.0'; }
}
// Ключ адреса для лимита: IPv4 — сам адрес, IPv6 — его /64 (у одного абонента их миллионы). Хешем: открытые IP не храним.
function pn_tile_ip_key(string $ip): string {
    $bin = @inet_pton($ip);
    if ($bin !== false && strlen($bin) === 16) $ip = bin2hex(substr($bin, 0, 8)) . '::/64';
    return substr(hash_hmac('sha256', $ip, pn_app_secret()), 0, 20);
}
// Границы плитки: [юг, запад, север, восток].
function pn_tile_bounds(int $z, int $x, int $y): array {
    $n = 2 ** $z;
    $lng = fn(int $x) => $x / $n * 360 - 180;
    $lat = fn(int $y) => rad2deg(atan(sinh(M_PI * (1 - 2 * $y / $n))));
    return [$lat($y + 1), $lng($x), $lat($y), $lng($x + 1)];
}
function pn_tile_allowed(int $z, int $x, int $y): bool {
    if ($z < PN_TILE_ZMIN || $z > PN_TILE_ZMAX || $x < 0 || $y < 0 || $x >= 2 ** $z || $y >= 2 ** $z) return false;
    [$s, $w, $n, $e] = pn_tile_bounds($z, $x, $y);
    [$S, $W, $N, $E] = $z >= PN_TILE_ZCITY ? PN_TILE_CITY : PN_TILE_REGION;
    return $s < $N && $n > $S && $w < $E && $e > $W;
}
function pn_tile_route(int $z, int $x, int $y): array {
    if (!pn_tile_allowed($z, $x, $y)) return [404, ['Content-Type' => 'text/plain; charset=utf-8'], 'Not found'];
    $file = pn_tiles_dir() . "/$z/$x/$y.png";
    $ok = fn(string $b) => [200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800'], $b];
    $no = fn(int $code, int $after) => [$code, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => (string) $after, 'Cache-Control' => 'no-store'], 'Try later'];
    if (is_file($file)) return $ok((string) file_get_contents($file));              // локально (php -S) и пока веб-сервер не увидел файл
    $ua = 'PlatformaNedvizhimosti/1.0';
    try {                                                                        // лимиты; база занята — плитку всё равно отдаём (не 500)
        $now = pn_now(); $ih = pn_tile_ip_key(pn_ip()); $db = pn_db(); $ua = pn_tile_ua();
        if ((int) pn_setting_get('tiles_bytes') > PN_TILE_MAX_BYTES) return $no(503, 3600);
        if (random_int(1, 20) === 1) $db->prepare('delete from tile_misses where at < ?')->execute([$now - 86400]);   // чистка — изредка
        $st = $db->prepare('select count(*) from tile_misses where ip_hash = ? and at >= ?'); $st->execute([$ih, $now - PN_TILE_MISS_WINDOW]);
        if ((int) $st->fetchColumn() >= PN_TILE_MISS_PER_IP) return $no(429, PN_TILE_MISS_WINDOW);
        $st = $db->prepare('select count(*) from tile_misses where at >= ?'); $st->execute([$now - 86400]);
        if ((int) pn_val($st) >= pn_tile_day_cap()) return $no(503, 3600);
        $db->prepare('insert into tile_misses(ip_hash, at) values (?, ?)')->execute([$ih, $now]);
    } catch (PDOException $e) { /* без учёта: лучше плитка, чем пустой квадрат */ }
    $tmp = tempnam(sys_get_temp_dir(), 'pnt'); $b = '';
    try { pn_feed_fetch("https://tile.openstreetmap.org/$z/$x/$y.png", $tmp, 2 * 1024 * 1024, 5, 20, $ua); $b = (string) file_get_contents($tmp); }
    catch (Throwable $e) { $b = ''; }
    finally { @unlink($tmp); }
    if (!str_starts_with($b, "\x89PNG\r\n\x1a\n")) return [502, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'], 'Bad gateway'];
    if (!is_dir(dirname($file))) @mkdir(dirname($file), 0755, true);
    $part = $file . '.' . bin2hex(random_bytes(4));                              // атомарно: параллельный запрос не увидит половину файла
    if (@file_put_contents($part, $b) !== false && !@rename($part, $file)) @unlink($part);
    return $ok($b);
}
// Раз в сутки (backup:run): плитки старше $days дней — удалить (обновятся при показе), размер остального кэша — в настройку tiles_bytes
// (по нему pn_tile_route перестаёт качать новые плитки сверх PN_TILE_MAX_BYTES). Возвращает, сколько удалено.
function pn_tiles_prune(int $days): int {
    $dir = pn_tiles_dir(); if (!is_dir($dir)) return 0;
    $n = 0; $bytes = 0; $edge = time() - $days * 86400;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!$f->isFile() || !str_ends_with($f->getFilename(), '.png')) continue;
        if ($f->getMTime() < $edge && @unlink($f->getPathname())) { $n++; continue; }
        $bytes += $f->getSize();
    }
    try { pn_setting_set('tiles_bytes', $bytes); } catch (Throwable $e) { /* посчитаем завтра */ }
    return $n;
}
