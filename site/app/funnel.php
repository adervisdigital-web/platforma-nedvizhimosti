<?php
// Воронка продаж (05.12, план улучшений №12 и №9): заявки → взяли в работу → ответили за 15 минут → записи на просмотр → подтверждённые →
// сделки, плюс источники. В «Обзоре» админки — за 7 и 30 дней; еженедельная сводка — в рабочий чат Telegram по понедельникам, 9–10 по
// Екатеринбургу, один раз за неделю (weekly_digest_run в reminders:run). «Взяли в работу» — leads.taken_at: админка (статус «в работе»)
// или «Взять в работу» в Telegram.
const PN_FUNNEL_FAST = 900;   // «ответили быстро» — за 15 минут

function pn_funnel(int $from, int $to): array {
    $db = pn_db(); $a = gmdate('Y-m-d H:i:s', $from); $b = gmdate('Y-m-d H:i:s', $to);
    $st = $db->prepare("select count(*) as leads, sum(taken_at is not null) as taken,
            sum(taken_at is not null and (julianday(taken_at) - julianday(created_at)) * 86400 <= " . PN_FUNNEL_FAST . ") as fast,
            sum(kind = 'viewing') as viewings, sum(kind = 'viewing' and viewing_at is not null) as confirmed
        from leads where created_at >= ? and created_at < ?");
    $st->execute([$a, $b]); $r = $st->fetch(); $st->closeCursor();
    $st = $db->prepare('select count(*) from deals where created_at >= ? and created_at < ?'); $st->execute([$a, $b]); $deals = (int) $st->fetchColumn(); $st->closeCursor();
    $st = $db->prepare("select coalesce(nullif(source, ''), 'Прямой заход или неизвестно') as src, count(*) as leads, sum(kind = 'viewing') as viewings
        from leads where created_at >= ? and created_at < ? group by src order by leads desc, src limit 6");
    $st->execute([$a, $b]);
    $src = array_map(fn($x) => ['name' => (string) $x['src'], 'leads' => (int) $x['leads'], 'viewings' => (int) $x['viewings']], $st->fetchAll());
    return ['leads' => (int) $r['leads'], 'taken' => (int) $r['taken'], 'fast' => (int) $r['fast'], 'viewings' => (int) $r['viewings'],
        'confirmed' => (int) $r['confirmed'], 'deals' => $deals, 'sources' => $src];
}

// Сводка за прошедшую неделю — в понедельник 9:00–9:59 по Екатеринбургу, один раз (настройка digest_week). Возвращает 1, если отправлена.
function weekly_digest_run(int $now): int {
    $s = Repo::settingsAll();
    if (trim((string) ($s['tg_token'] ?? '')) === '' || trim((string) ($s['tg_chat_id'] ?? '')) === '') return 0;
    $d = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(PN_TZ_EKB));
    if ($d->format('N') !== '1' || (int) $d->format('G') !== 9) return 0;
    $week = $d->format('o-W');
    if (pn_setting_get('digest_week') === $week) return 0;
    $end = $d->setTime(0, 0); $start = $end->modify('-7 days');
    $f = pn_funnel($start->getTimestamp(), $end->getTimestamp());
    $p = pn_funnel($start->modify('-7 days')->getTimestamp(), $start->getTimestamp());
    $delta = fn(int $x, int $y) => $y === 0 ? '' : ' (' . ($x >= $y ? '+' : '') . ($x - $y) . ' к прошлой)';
    $m = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    $last = $end->modify('-1 day');
    $txt = '📊 Итоги недели ' . $start->format('j') . ' ' . $m[(int) $start->format('n') - 1] . ' — ' . $last->format('j') . ' ' . $m[(int) $last->format('n') - 1] . "\n"
        . 'Заявок: ' . $f['leads'] . $delta($f['leads'], $p['leads']) . "\n"
        . 'Взяли в работу: ' . $f['taken'] . ', из них за 15 минут: ' . $f['fast'] . "\n"
        . 'Записей на просмотр: ' . $f['viewings'] . ', время подтверждено: ' . $f['confirmed'] . "\n"
        . 'Новых сделок: ' . $f['deals']
        . ($f['sources'] ? "\nОткуда: " . implode(', ', array_map(fn($x) => $x['name'] . ' — ' . $x['leads'], array_slice($f['sources'], 0, 4))) : '')
        . "\nПодробно — «Обзор» админки.";
    if (!tg_send((string) $s['tg_chat_id'], $txt)) return 0;
    pn_setting_set('digest_week', $week);
    return 1;
}
