<?php
// Ход строительства ЖК (04.12, «что улучшить» №7). Менеджер в админке («Ход стройки», сущность progress в crud.php) добавляет отчёт за месяц:
// ЖК, что сделано, фото. На странице ЖК — раздел «Ход строительства» (новые сверху, фото на весь экран — page.js), у квартир этого ЖК — ссылка
// «Ход стройки» с последним месяцем. Клиентам, у которых квартира ЖК в избранном, — уведомление о новых фото (reminders:run, раз в час, 9–21
// по Екатеринбургу): за раз один отчёт на ЖК — самый свежий, даже если менеджер загрузил историю за год.
const PN_MONTHS_RU = [1 => 'Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'];

function pn_period_ru(string $period): string {   // «2026-11» → «Ноябрь 2026»
    return preg_match('~^(\d{4})-(\d{2})$~', $period, $m) && isset(PN_MONTHS_RU[(int) $m[2]]) ? PN_MONTHS_RU[(int) $m[2]] . ' ' . $m[1] : $period;
}
// Месяцы для выбора в админке: текущий (по Екатеринбургу) и 36 назад.
function pn_progress_periods(int $now): array {
    $d = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(PN_TZ_EKB))->modify('first day of this month');
    $o = [];
    for ($i = 0; $i <= 36; $i++) { $p = $d->modify("-$i month")->format('Y-m'); $o[$p] = pn_period_ru($p); }
    return $o;
}
function pn_progress_row(array $r): array {
    return ['id' => (int) $r['id'], 'period' => $r['period'], 'label' => pn_period_ru($r['period']), 'note' => (string) $r['note'],
        'photos' => array_values(array_filter((array) (json_decode((string) $r['photos'], true) ?: []), 'is_string'))];
}
// Опубликованные отчёты ЖК, новые сверху.
function pn_progress_for(int $complexId, int $limit = 24): array {
    $st = pn_db()->prepare('select * from complex_progress where complex_id = ? and published = 1 order by period desc, id desc limit ?');
    $st->execute([$complexId, $limit]);
    return array_map('pn_progress_row', $st->fetchAll());
}
function pn_progress_latest(int $complexId): ?array { return pn_progress_for($complexId, 1)[0] ?? null; }

// Cron (reminders:run). Возвращает, сколько уведомлений отправлено.
function progress_notify_run(int $now): int {
    $h = (int) (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(PN_TZ_EKB))->format('G');
    if ($h < 9 || $h >= 21) return 0;
    $db = pn_db(); $sent = 0;
    $pend = $db->query('select p.*, c.name as zname, c.slug as zslug from complex_progress p join complexes c on c.id = p.complex_id
        where p.published = 1 and p.notified = 0 order by p.period desc, p.id desc')->fetchAll();
    $done = [];
    $last = $db->query('select complex_id, max(period) from complex_progress where notified = 1 and published = 1 group by complex_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($pend as $p) {
        $cid = (int) $p['complex_id'];
        // самый свежий отчёт ЖК — остальные только отмечаем; дозагрузили старый месяц (свежее уже разослали) — тоже только отмечаем
        if (!isset($done[$cid]) && (string) $p['period'] >= (string) ($last[$cid] ?? '')) {
            $done[$cid] = true;
            $st = $db->prepare("select distinct f.client_id from favorites f join apartments a on a.id = f.item_id and f.item_type = 'apartment'
                join clients cl on cl.id = f.client_id where a.complex_id = ? and cl.deleted_at is null");
            $st->execute([$cid]);
            $note = trim((string) $p['note']);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $client) {
                notify((int) $client, 'progress', 'Новые фото стройки — ' . $p['zname'], pn_period_ru($p['period']) . ($note !== '' ? ': ' . mb_substr($note, 0, 200) : ''),
                    '/' . pn_zhk_path((string) $p['zslug']) . '#progress', $now);
                $sent++;
            }
        }
        $db->prepare('update complex_progress set notified = 1 where id = ?')->execute([(int) $p['id']]);
    }
    return $sent;
}
