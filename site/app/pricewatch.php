<?php
// Цены и избранное (04.12, «что улучшить на сайте» №2). История цен пишется триггером базы (миграция 021) — и при загрузке фидов, и из админки.
// • Цена снизилась за 30 дней на 1 % и больше — на карточке «Подешевела на …» и зачёркнутая старая цена, на странице квартиры — «было»,
//   в данных главной — поле was (src/js/02: метка на фото).
// • favs_run() — в reminders:run (раз в час, 9–21 по Екатеринбургу): клиентам, у кого квартира в избранном, — «подешевела: было/стало»
//   и «снята с продажи» (если не вернули за 2 часа: фид мог моргнуть, менеджер — снять на минуту) со ссылкой на похожие в каталоге.
const PN_PRICE_DROP = 0.01;
// «Сняли разом» (выключили фид, сняли демо) — не продажи, не уведомляем: больше PN_OFF_MASS и больше PN_OFF_SHARE каталога. Только число
// не годится: фид на 2000 квартир приходит раз в сутки, и 30+ продаж за сутки — обычное дело.
const PN_OFF_MASS = 30, PN_OFF_SHARE = 0.1;

// Квартиры, подешевевшие за 30 дней: id => цена месяц назад (до первого изменения за 30 дней), если она выше нынешней на 1 % и больше.
// Не самая высокая за месяц: цену подняли и вернули (сбой фида) — это не скидка. Один запрос на страницу.
function pn_price_drops(): array {
    static $map = null;                                                         // WeakMap: своя таблица на каждое соединение, соединение не удерживается
    $map ??= new WeakMap(); $db = pn_db();
    if (!empty($GLOBALS['PN_PRICE_RESET'])) { $map = new WeakMap(); $GLOBALS['PN_PRICE_RESET'] = false; }
    if (isset($map[$db])) return $map[$db];
    try {
        $st = $db->prepare('select h.apartment_id, h.old_price as was, a.price from price_history h join apartments a on a.id = h.apartment_id
            where h.id in (select min(id) from price_history where at >= ? group by apartment_id)');
        $st->execute([gmdate('Y-m-d H:i:s', pn_now() - 30 * 86400)]);
        $cache = [];
        foreach ($st->fetchAll() as $r) if ((int) $r['was'] >= (int) $r['price'] * (1 + PN_PRICE_DROP)) $cache[(int) $r['apartment_id']] = (int) $r['was'];
    } catch (Throwable $e) { $cache = []; }                                    // до миграции 021
    return $map[$db] = $cache;
}
function pn_price_was(array $a): ?int { return isset($a['id']) ? (pn_price_drops()[(int) $a['id']] ?? null) : null; }

function pn_ru_date(string $ymd): string {   // «2026-12-05» → «5 декабря»
    $m = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    return preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $ymd, $x) ? (int) $x[3] . ' ' . $m[(int) $x[2]] : $ymd;
}
// История цены квартиры: точки [дата, цена] — цена до первого изменения, затем каждое изменение. [] — цена не менялась.
function pn_price_history(int $aptId): array {
    try { $st = pn_db()->prepare('select old_price, new_price, at from price_history where apartment_id = ? order by id'); $st->execute([$aptId]); $rows = $st->fetchAll(); }
    catch (Throwable $e) { return []; }
    if (!$rows) return [];
    $pts = [['at' => substr($rows[0]['at'], 0, 10), 'price' => (int) $rows[0]['old_price'], 'first' => true]];
    foreach ($rows as $r) $pts[] = ['at' => substr($r['at'], 0, 10), 'price' => (int) $r['new_price']];
    return $pts;
}
// График истории цены (SVG, без скриптов): ступеньки по точкам, подписи цен у точек.
function pn_price_chart(array $pts): string {
    $n = count($pts); if ($n < 2) return '';
    $W = 600; $H = 150; $pad = 34;
    $min = min(array_column($pts, 'price')); $max = max(array_column($pts, 'price')); $span = max(1, $max - $min);
    $x = fn(int $i) => round($pad + ($W - 2 * $pad) * $i / ($n - 1), 1);
    $y = fn(int $p) => round(28 + ($H - 56) * ($max - $p) / $span, 1);
    $path = ''; $dots = '';
    foreach ($pts as $i => $p) {
        $path .= ($i ? ' H' . $x($i) . ' V' . $y($p['price']) : 'M' . $x(0) . ' ' . $y($p['price']));
        $dots .= '<circle cx="' . $x($i) . '" cy="' . $y($p['price']) . '" r="4"/><text x="' . $x($i) . '" y="' . ($y($p['price']) - 10) . '" text-anchor="middle">' . pn_e(str_replace(' ₽', '', pn_mln($p['price']))) . '</text>';
    }
    return '<svg class="ob-ph-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="График цены"><path d="' . $path . '"/>' . $dots . '</svg>';
}
function pn_fav_clients(int $aptId): array {
    $st = pn_db()->prepare("select distinct f.client_id from favorites f join clients c on c.id = f.client_id where f.item_type = 'apartment' and f.item_id = ? and c.deleted_at is null");
    $st->execute([$aptId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
// Похожие в каталоге для снятой квартиры: те же комнаты, цена ±15 %; с тем же районом, если там что-то есть. → [ссылка, сколько]
function pn_similar_link(array $o): array {
    $all = Repo::apartments(); $cx = pn_complexes_full();
    $p = (int) $o['price']; $m = fn(float $v) => rtrim(rtrim(number_format($v / 1e6, 1, '.', ''), '0'), '.');
    $q = ['r' => (string) min(4, (int) $o['rooms']), 'pmin' => $m($p * .85), 'pmax' => $m($p * 1.15)];
    $d = trim((string) $o['district']);
    if ($d === '' && $o['complex_id']) { $st = pn_db()->prepare('select district from complexes where id = ?'); $st->execute([(int) $o['complex_id']]); $d = (string) $st->fetchColumn(); }
    if ($d !== '' && count(pn_ct_filter($all, $q + ['d' => pn_slug($d)], $cx)) > 0) $q['d'] = pn_slug($d);
    return ['/kvartiry/?' . http_build_query($q), count(pn_ct_filter($all, $q, $cx))];
}

// Cron (reminders:run). Возвращает, сколько уведомлений отправлено.
function favs_run(int $now): int {
    $h = (int) (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(PN_TZ_EKB))->format('G');
    if ($h < 9 || $h >= 21) return 0;
    $db = pn_db(); $sent = 0;
    $apt = fn(array $a) => pn_rooms((int) $a['rooms']) . ', ' . pn_area($a['area']) . (!empty($a['complex']) ? ', ' . $a['complex'] : '');

    // 1. Подешевела: сравниваем цену до первого необработанного изменения с нынешней
    $first = $db->query('select apartment_id, old_price from price_history where handled = 0 and id in (select min(id) from price_history where handled = 0 group by apartment_id)')->fetchAll();
    $byId = []; foreach (Repo::apartments() as $a) $byId[(int) $a['id']] = $a;
    foreach ($first as $r) {
        $id = (int) $r['apartment_id']; $was = (int) $r['old_price']; $a = $byId[$id] ?? null;
        // и ниже цены месяц назад (как метка на карточке): подняли и вернули — не «подешевела»
        if ($a && $a['price'] <= $was * (1 - PN_PRICE_DROP) && pn_price_was($a) !== null)
            foreach (pn_fav_clients($id) as $c) {
                notify($c, 'fav_price', 'Квартира из избранного подешевела', $apt($a) . ' — ' . pn_mln((int) $a['price']) . ', было ' . pn_mln($was), '/kvartiry/' . $a['slug'] . '/', $now);
                $sent++;
            }
        $db->prepare('update price_history set handled = 1 where apartment_id = ? and handled = 0')->execute([$id]);
    }

    // 2. Снята с продажи больше 2 часов назад и не вернулась
    $st = $db->prepare('select o.*, c.name as complex from apt_off o left join complexes c on c.id = o.complex_id where o.at <= ?');
    $st->execute([gmdate('Y-m-d H:i:s', $now - 2 * 3600)]);
    $offs = $st->fetchAll();
    $live = (int) $db->query('select count(*) from apartments where published = 1')->fetchColumn();
    $mass = count($offs) > max(PN_OFF_MASS, PN_OFF_SHARE * ($live + count($offs)));   // разом сняли много — выключили фид или сняли демо: это не продажи
    foreach ($offs as $o) {
        $id = (int) $o['apartment_id'];
        $pub = $db->prepare('select published from apartments where id = ?'); $pub->execute([$id]);
        if (!$mass && (int) pn_val($pub) !== 1 && ($clients = pn_fav_clients($id))) {
            [$link, $n] = pn_similar_link($o);
            foreach ($clients as $c) {
                notify($c, 'fav_off', 'Квартира из избранного снята с продажи', $apt($o) . ' — её больше нет на сайте.'
                    . ($n ? ' Похожих вариантов: ' . $n . ' — посмотрите.' : ' Подберём похожую — напишите менеджеру.'), $n ? $link : '/kabinet/chat/', $now);
                $sent++;
            }
        }
        $db->prepare('delete from apt_off where apartment_id = ?')->execute([$id]);
    }
    $db->prepare('delete from price_history where handled = 1 and at < ?')->execute([gmdate('Y-m-d H:i:s', $now - 120 * 86400)]);   // для меток хватает 30 дней
    return $sent;
}
