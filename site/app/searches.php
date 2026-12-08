<?php
// Поиск с оповещениями (04.12, «что улучшить» №2). Клиент в каталоге или на странице ЖК выбирает условия и жмёт «Следить за новыми»
// (catalog.js → POST /api/me/searches; гость — после входа, kabinet.js). Раз в час (reminders:run) searches_run() сверяет опубликованные
// квартиры с условиями: новая подходящая или найденная подешевела на 1 % и больше — одно уведомление на поиск (кабинет, Telegram, push).
// Не чаще раза в 6 часов на поиск и только с 9 до 21 по Екатеринбургу — изменения копятся до следующего раза.
// seen — «id квартиры → цена, которую клиент видел»: снятые с сайта остаются (вернули — не «новая»); мелкие снижения цены «было» не сдвигают.
const PN_SEARCH_MAX = 10;
const PN_SEARCH_KEYS = ['pmin', 'pmax', 'amin', 'd', 'z', 'fin', 'ready', 'r', 't', 'q', 'metro', 'school', 'fl', 'due'];   // условия pn_ct_filter; сортировка и вид — не условия
const PN_SEARCH_GAP = 6 * 3600;
const PN_SEARCH_DROP = 0.01;
const PN_SEARCH_SEEN_MAX = 5000;

// Всё, что нужно для сверки, — один раз на запуск.
function search_ctx(): array {
    $cx = pn_complexes_full(); $zhk = [];
    foreach ($cx as $c) $zhk[$c['path']] = $c;
    return ['pages' => pn_catalog_pages(), 'zhk' => $zhk, 'all' => Repo::apartments(), 'cx' => $cx];
}
// Подборка и условия → [path, query] в одном виде (ключи по порядку, без сортировки и вида) или null, если такой подборки нет.
function search_norm(string $path, string $query, array $ctx): ?array {
    $path = ltrim(trim($path), '/');
    if (!isset($ctx['pages'][$path]) && !isset($ctx['zhk'][$path])) return null;
    $q = [];
    foreach (pn_ct_query(ltrim($query, '?')) as $k => $v)
        if (in_array($k, PN_SEARCH_KEYS, true) && ($v = trim(mb_substr((string) $v, 0, 60))) !== '') $q[$k] = $v;
    ksort($q);
    return [$path, http_build_query($q, '', '&', PHP_QUERY_RFC3986)];
}
// Опубликованные квартиры, подходящие под поиск; null — подборки сейчас нет (в ней не осталось квартир).
function search_matches(string $path, string $query, array $ctx): ?array {
    if (isset($ctx['zhk'][$path])) $base = array_filter($ctx['all'], fn($a) => $a['complex'] === $ctx['zhk'][$path]['name']);
    elseif (isset($ctx['pages'][$path])) $base = array_filter($ctx['all'], $ctx['pages'][$path][2]);
    else return null;
    return pn_ct_filter(array_values($base), pn_ct_query($query), $ctx['cx']);
}
// Название поиска для кабинета и уведомлений: «Новостройки · 2-комн. · до 9 млн ₽».
function search_title(string $path, string $query, array $ctx): string {
    if (isset($ctx['zhk'][$path])) $p = ['ЖК ' . $ctx['zhk'][$path]['name']];
    else { [, $short, , $group] = $ctx['pages'][$path];
        $p = [match ($group) { 'all' => 'Все квартиры', 'district' => "Район $short", 'dev' => "Застройщик $short", default => $short }]; }
    $q = pn_ct_query($query);
    if (($q['t'] ?? '') === 'new') $p[] = 'новостройки'; elseif (($q['t'] ?? '') === 'sec') $p[] = 'вторичка';
    $r = array_unique(array_map('intval', array_filter(explode(',', $q['r'] ?? ''), fn($x) => $x !== '' && ctype_digit($x)))); sort($r);
    if ($r) $p[] = implode(', ', array_map(fn($x) => $x === 0 ? 'студии' : ($x >= 4 ? '4+ комн.' : "$x-комн."), $r));
    $pmin = pn_ct_price($q['pmin'] ?? ''); $pmax = pn_ct_price($q['pmax'] ?? '');
    if ($pmin || $pmax) $p[] = trim(($pmin ? 'от ' . pn_mln((int) $pmin) : '') . ($pmax ? ' до ' . pn_mln((int) $pmax) : ''));
    if (is_numeric($am = str_replace(',', '.', $q['amin'] ?? ''))) $p[] = 'от ' . pn_area((float) $am);
    if (($d = $q['d'] ?? '') !== '') foreach (array_unique(array_filter(array_column($ctx['all'], 'district'))) as $x) if (pn_slug((string) $x) === $d) { $p[] = "район $x"; break; }
    if (($z = $q['z'] ?? '') !== '') foreach ($ctx['cx'] as $c) if ($c['slug'] === $z) { $p[] = 'ЖК ' . $c['name']; break; }
    if (!empty($q['fin'])) $p[] = 'с отделкой';
    if (!empty($q['ready'])) $p[] = 'дом сдан';
    if (!empty($q['metro'])) $p[] = 'метро до 1 км';
    if (!empty($q['school'])) $p[] = 'школа до 500 м';
    $fl = ['nf' => 'не первый этаж', 'nl' => 'не последний этаж', 'nfnl' => 'не первый и не последний этаж'][$q['fl'] ?? ''] ?? null; if ($fl) $p[] = $fl;
    if (ctype_digit((string) ($q['due'] ?? ''))) $p[] = 'сдача до конца ' . (int) $q['due'];
    if (($t = trim((string) pn_plain($q['q'] ?? ''))) !== '') $p[] = "«{$t}»";
    return mb_substr(implode(' · ', $p), 0, 160);
}
function search_url(array $s): string { return '/' . $s['path'] . ($s['query'] !== '' ? '?' . $s['query'] : ''); }
function search_seen(array $list): string { return json_encode(array_column($list, 'price', 'id') ?: new stdClass(), JSON_THROW_ON_ERROR); }

// Сохранить поиск. Тот же поиск ещё раз — тот же id. Ответ для API: ok, id, title, path, query, n (сколько подходит сейчас) или error.
function search_save(int $clientId, string $path, string $query, int $now): array {
    $ctx = search_ctx();
    $norm = search_norm($path, $query, $ctx);
    if (!$norm) return ['ok' => false, 'error' => 'path', 'message' => 'Следить можно за подборкой каталога или страницей ЖК'];
    [$path, $query] = $norm;
    $list = search_matches($path, $query, $ctx) ?? [];
    $db = pn_db();
    $find = function () use ($db, $clientId, $path, $query) {
        $st = $db->prepare('select id, title from saved_searches where client_id = ? and path = ? and query = ?'); $st->execute([$clientId, $path, $query]);
        return $st->fetch() ?: null;
    };
    $ok = fn(array $row) => ['ok' => true, 'id' => (int) $row['id'], 'title' => $row['title'], 'path' => $path, 'query' => $query, 'n' => count($list)];
    if ($row = $find()) return $ok($row);
    $st = $db->prepare('select count(*) from saved_searches where client_id = ?'); $st->execute([$clientId]);
    if ((int) pn_val($st) >= PN_SEARCH_MAX)
        return ['ok' => false, 'error' => 'limit', 'message' => 'Следить можно не больше чем за ' . PN_SEARCH_MAX . ' поисками — удалите ненужный в «Избранном» кабинета'];
    $title = search_title($path, $query, $ctx);
    try {
        $db->prepare('insert into saved_searches(client_id, path, query, title, seen, created_at) values (?,?,?,?,?,?)')
            ->execute([$clientId, $path, $query, $title, search_seen($list), gmdate('Y-m-d H:i:s', $now)]);
    } catch (PDOException $e) { if (!($row = $find())) throw $e; return $ok($row); }   // двойное нажатие — уже сохранён
    return $ok(['id' => $db->lastInsertId(), 'title' => $title]);
}
// Поиски клиента, новые первыми; $count — сколько квартир подходит сейчас (для «Избранного»).
function search_list(int $clientId, bool $count = false): array {
    $st = pn_db()->prepare('select id, path, query, title from saved_searches where client_id = ? order by id desc'); $st->execute([$clientId]);
    $ctx = null; $out = [];
    foreach ($st->fetchAll() as $s) {
        $x = ['id' => (int) $s['id'], 'title' => $s['title'], 'path' => $s['path'], 'query' => $s['query'], 'url' => search_url($s)];
        if ($count) { $ctx ??= search_ctx(); $x['n'] = count(search_matches($s['path'], $s['query'], $ctx) ?? []); }
        $out[] = $x;
    }
    return $out;
}
function search_delete(int $clientId, int $id): bool {
    $st = pn_db()->prepare('delete from saved_searches where id = ? and client_id = ?'); $st->execute([$id, $clientId]);
    return $st->rowCount() > 0;
}

// Текст уведомления: одна квартира — она сама и ссылка на неё, несколько — сколько и ссылка на поиск. → [заголовок, текст, ссылка]
function search_note(array $s, array $new, array $drop): array {
    $apt = fn($a) => pn_rooms((int) $a['rooms']) . ', ' . pn_area($a['area']) . ($a['complex'] ? ', ' . $a['complex'] : '') . ' — ' . pn_mln((int) $a['price']);
    $head = "«{$s['title']}»: ";
    if (count($new) === 1 && !$drop) return ['Новая квартира по вашему поиску', $head . $apt($new[0]), '/kvartiry/' . $new[0]['slug'] . '/'];
    if (!$new && count($drop) === 1) return ['Квартира из вашего поиска подешевела', $head . $apt($drop[0][0]) . ', было ' . pn_mln($drop[0][1]), '/kvartiry/' . $drop[0][0]['slug'] . '/'];
    $parts = [];
    if ($new) $parts[] = count($new) . ' ' . pn_ru_plural(count($new), 'новая квартира', 'новые квартиры', 'новых квартир');
    if ($drop) $parts[] = count($drop) . ' ' . pn_ru_plural(count($drop), 'подешевела', 'подешевели', 'подешевели');
    $title = $new && $drop ? 'Новое по вашему поиску' : ($new ? 'Новые квартиры по вашему поиску' : 'Квартиры из вашего поиска подешевели');
    return [$title, $head . implode(', ', $parts) . '.', search_url($s)];
}
// Cron (reminders:run, раз в час). Возвращает, сколько уведомлений отправлено.
function searches_run(int $now): int {
    $h = (int) (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(PN_TZ_EKB))->format('G');
    if ($h < 9 || $h >= 21) return 0;                                                          // ночью не будим — утром придёт накопленное
    $edge = gmdate('Y-m-d H:i:s', $now - PN_SEARCH_GAP);
    $st = pn_db()->prepare('select s.* from saved_searches s join clients c on c.id = s.client_id where c.deleted_at is null and (s.notified_at is null or s.notified_at <= ?) order by s.id');
    $st->execute([$edge]);
    $rows = $st->fetchAll();
    if (!$rows) return 0;
    $ctx = search_ctx(); $sent = 0;
    $save = pn_db()->prepare('update saved_searches set seen = ?, notified_at = coalesce(?, notified_at) where id = ?');
    foreach ($rows as $s) {
        $list = search_matches($s['path'], $s['query'], $ctx);
        if ($list === null) continue;                                                          // подборка пропала — ждём, поиск не трогаем
        $seen = json_decode($s['seen'], true) ?: []; $upd = $seen; $new = []; $drop = [];
        foreach ($list as $a) {
            $id = (int) $a['id']; $p = (int) $a['price']; $was = isset($seen[$id]) ? (int) $seen[$id] : null;
            if ($was === null) { $new[] = $a; $upd[$id] = $p; }
            elseif ($p <= $was * (1 - PN_SEARCH_DROP)) { $drop[] = [$a, $was]; $upd[$id] = $p; }
            elseif ($p > $was) $upd[$id] = $p;                                                 // подорожала — «было» отсчитываем от новой цены
        }
        $at = null;
        if ($new || $drop) {
            [$title, $body, $link] = search_note($s, $new, $drop);
            notify((int) $s['client_id'], 'search', $title, $body, $link, $now);
            $at = gmdate('Y-m-d H:i:s', $now); $sent++;
        }
        if ($upd == $seen && $at === null) continue;
        if (count($upd) > PN_SEARCH_SEEN_MAX) {                                                // предел: сначала те, что на сайте сейчас
            $cur = array_flip(array_map(fn($a) => (int) $a['id'], $list));
            $upd = array_intersect_key($upd, $cur) + array_slice(array_diff_key($upd, $cur), 0, max(0, PN_SEARCH_SEEN_MAX - count($cur)), true);
        }
        $save->execute([json_encode($upd ?: new stdClass(), JSON_THROW_ON_ERROR), $at, (int) $s['id']]);
    }
    return $sent;
}
