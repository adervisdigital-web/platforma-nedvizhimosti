<?php
// Уведомления клиентов кабинета: лента в кабинете + Telegram (если бот знает клиента) + Web Push (push.php, если есть подписки).
// Отправка сразу при событии (тайм-ауты pn_http 3/6 с); не дошло — повтор по cron (notify:run), не больше 5 попыток.
// Напоминания — reminders:run (cron раз в час): просмотр накануне в 18:00 и за 2 часа, платёж за 3 дня и в день платежа в 10:00.
const PN_NOTIFY_TRIES = 5;
// Темы, которые клиент может выключить в профиле (служебные — просмотры, сделка, платежи, отзыв — не выключаются): ключ => [подпись, виды уведомлений]
const PN_NOTIFY_TOPICS = [
    'search' => ['Новые квартиры по сохранённым поискам', ['search']],
    'fav' => ['Цены и наличие квартир в избранном', ['fav_price', 'fav_off']],
    'progress' => ['Фото стройки в ЖК из избранного', ['progress']],
    'selection' => ['Подборки от менеджера', ['selection']],
    'chat' => ['Ответы менеджера в чате', ['chat']],
];
function pn_notify_topic(string $kind): ?string { foreach (PN_NOTIFY_TOPICS as $k => [, $kinds]) if (in_array($kind, $kinds, true)) return $k; return null; }
function pn_notify_off(?string $json): array { return array_values(array_intersect(array_keys(PN_NOTIFY_TOPICS), (array) (json_decode((string) $json, true) ?: []))); }
const PN_TZ_EKB = 'Asia/Yekaterinburg';

function notify(int $clientId, string $kind, string $title, string $body, string $link, int $now): int {
    // ссылку не обрезаем: обрезанная (поиск с кириллицей в адресе — 6 знаков на букву) открывала пустой каталог; слишком длинная — «Избранное»,
    // там список сохранённых поисков
    if (strlen($link) > 1000) $link = '/kabinet/izbrannoe/';
    pn_db()->prepare('insert into notifications(client_id, kind, title, body, link, created_at) values (?,?,?,?,?,?)')
        ->execute([$clientId, $kind, mb_substr($title, 0, 160), mb_substr($body, 0, 500), $link, gmdate('Y-m-d H:i:s', $now)]);
    $id = (int) pn_db()->lastInsertId();
    try { notify_send($id); } catch (Throwable $e) { /* уведомление в базе; повтор — notify:run */ }
    return $id;
}

// Отправить по каналам, которые ещё ждут (0). Статусы: 1 — отправлено, 2 — канала нет или выключен, 0 — не вышло (повтор).
function notify_send(int $id): array {
    $st = pn_db()->prepare('select n.*, c.tg_chat_id, c.notify_tg, c.notify_push, c.notify_off, c.deleted_at from notifications n join clients c on c.id = n.client_id where n.id = ?');
    $st->execute([$id]);
    $n = $st->fetch(); $st->closeCursor();   // closeCursor: не держать «снимок» базы, пока ждём внешний сервис (иначе запись после — «database is locked», tests/snapshot_test.php)
    if (!$n) return ['tg' => 2, 'push' => 2];
    $tg = (int) $n['sent_tg']; $push = (int) $n['sent_push'];
    $topic = pn_notify_topic((string) $n['kind']);
    $off = $n['deleted_at'] !== null || ($topic !== null && in_array($topic, pn_notify_off($n['notify_off'] ?? null), true));   // тема выключена — только лента кабинета
    if ($tg === 0) {
        if ($off || empty($n['tg_chat_id']) || !(int) $n['notify_tg'] || trim((string) (Repo::settingsAll()['tg_token'] ?? '')) === '') $tg = 2;
        else $tg = tg_send($n['tg_chat_id'], pn_notify_text($n)) ? 1 : 0;
    }
    if ($push === 0) {
        if ($off || !(int) $n['notify_push']) $push = 2;
        else $push = pn_push_client((int) $n['client_id'], $n);               // Web Push и APNs: 1, 2 (подписок нет) или 0
    }
    $failed = $tg === 0 || $push === 0;
    pn_db()->prepare('update notifications set sent_tg = ?, sent_push = ?, attempts = attempts + ? where id = ?')->execute([$tg, $push, $failed ? 1 : 0, $id]);
    return ['tg' => $tg, 'push' => $push];
}
function pn_notify_text(array $n): string {
    $link = (string) $n['link'];
    $abs = $link !== '' ? pn_site_url(Repo::settingsAll()) . ltrim($link, '/') : '';
    return trim($n['title'] . "\n" . ($n['body'] !== '' && $n['body'] !== null ? $n['body'] . "\n" : '') . $abs);
}

// Повтор недоставленных (cron раз в 5 минут). Возвращает, сколько обработано.
function notify_pending(int $limit = 50, float $budget = 20.0): int {
    $t0 = microtime(true); $n = 0;
    $st = pn_db()->prepare('select id from notifications where attempts < ? and (sent_tg = 0 or sent_push = 0) order by id limit ?');
    $st->execute([PN_NOTIFY_TRIES, $limit]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if ($budget > 0 && microtime(true) - $t0 > $budget) break;
        notify_send((int) $id); $n++;
    }
    return $n;
}

function notify_list(int $clientId, bool $unreadOnly, int $limit = 50): array {
    $st = pn_db()->prepare('select id, kind, title, body, link, created_at, read_at from notifications where client_id = ?' . ($unreadOnly ? ' and read_at is null' : '')
        . ' order by id desc limit ' . max(1, min(200, $limit)));
    $st->execute([$clientId]);
    return $st->fetchAll();
}
function notify_unread(int $clientId): int {
    $st = pn_db()->prepare('select count(*) from notifications where client_id = ? and read_at is null'); $st->execute([$clientId]);
    return (int) $st->fetchColumn();
}
function notify_read(int $clientId, ?int $id): void {
    $now = gmdate('Y-m-d H:i:s', pn_now());
    if ($id) pn_db()->prepare('update notifications set read_at = ? where id = ? and client_id = ? and read_at is null')->execute([$now, $id, $clientId]);
    else pn_db()->prepare('update notifications set read_at = ? where client_id = ? and read_at is null')->execute([$now, $clientId]);
}

// ---- События ----
function pn_deal_client(int $dealId): ?int {                               // клиент действующей сделки (отменённая — без уведомлений)
    $st = pn_db()->prepare("select client_id from deals where id = ? and status <> 'canceled'"); $st->execute([$dealId]);
    $c = $st->fetchColumn();
    return $c === false ? null : (int) $c;
}
function deal_on_file_added(int $dealId, int $fileId, string $title, bool $isAct): void {
    if (($c = pn_deal_client($dealId)) === null) return;
    notify($c, $isAct ? 'act' : 'doc', $isAct ? 'Акт ждёт вашего подтверждения' : 'Новый документ по сделке', $title, "/kabinet/sdelka/$dealId/", pn_now());
}
function deal_on_stage_done(int $dealId, int $stageId, string $title): void {
    if (($c = pn_deal_client($dealId)) === null) return;
    notify($c, 'stage', 'Этап завершён', "«{$title}» — готово.", "/kabinet/sdelka/$dealId/", pn_now());
}
function viewing_on_confirmed(array $lead, bool $changed): void {
    if (empty($lead['client_id'])) return;
    $title = pn_kb_lead_title($lead);
    notify((int) $lead['client_id'], 'viewing_confirmed', $changed ? 'Время просмотра изменено' : 'Просмотр подтверждён',
        $title . ': ' . pn_kb_date((string) $lead['viewing_at']) . '. Менеджер встретит вас на месте.', '/kabinet/zapisi/', pn_now());
}

// ---- Напоминания (cron раз в час) ----
function reminders_run(int $now): int {
    $tz = new DateTimeZone(PN_TZ_EKB); $made = 0;
    $at = fn(string $local) => (new DateTime($local, $tz))->getTimestamp();
    // Просмотры: накануне в 18:00 («завтра в …» или «сегодня в …») и за 2 часа; если уже меньше 2 часов — только второе.
    $st = pn_db()->query("select * from leads where kind = 'viewing' and client_id is not null and viewing_at is not null and canceled_at is null
        and status <> 'closed' and (reminded_1d = 0 or reminded_2h = 0)");
    foreach ($st->fetchAll() as $l) {
        $va = $at((string) $l['viewing_at']);
        if ($now >= $va) continue;
        $time = substr((string) $l['viewing_at'], 11, 5); $title = pn_kb_lead_title($l);
        if (!(int) $l['reminded_2h'] && $now >= $va - 7200) {
            notify((int) $l['client_id'], 'viewing_reminder', 'Скоро просмотр', "$title — сегодня в $time.", '/kabinet/zapisi/', $now);
            pn_db()->prepare('update leads set reminded_1d = 1, reminded_2h = 1 where id = ?')->execute([$l['id']]); $made++;
            continue;
        }
        $eve = $at(substr((string) $l['viewing_at'], 0, 10) . ' 18:00 -1 day');
        if (!(int) $l['reminded_1d'] && $now >= $eve) {
            $same = (new DateTime('@' . $now))->setTimezone($tz)->format('Y-m-d') === substr((string) $l['viewing_at'], 0, 10);
            notify((int) $l['client_id'], 'viewing_reminder', 'Напоминание о просмотре', "$title — " . ($same ? 'сегодня' : 'завтра') . " в $time.", '/kabinet/zapisi/', $now);
            pn_db()->prepare('update leads set reminded_1d = 1 where id = ?')->execute([$l['id']]); $made++;
        }
    }
    // Платежи действующих сделок: за 3 дня и в день платежа, с 10:00.
    $st = pn_db()->query("select p.*, d.client_id, d.id as did from payments p join deals d on d.id = p.deal_id
        where p.status = 'plan' and d.status = 'active' and (p.reminded_3d = 0 or p.reminded_0d = 0)");
    foreach ($st->fetchAll() as $p) {
        $due = $at($p['due_date'] . ' 10:00'); $end = $at($p['due_date'] . ' 23:59');
        if ($now > $end) continue;
        $sum = pn_kb_money((int) $p['amount']);
        if (!(int) $p['reminded_0d'] && $now >= $due) {
            notify((int) $p['client_id'], 'payment', 'Сегодня день платежа', "Платёж $sum по графику — сегодня, " . pn_kb_day($p['due_date']) . '.', "/kabinet/sdelka/{$p['did']}/", $now);
            pn_db()->prepare('update payments set reminded_3d = 1, reminded_0d = 1 where id = ?')->execute([$p['id']]); $made++;
        } elseif (!(int) $p['reminded_3d'] && $now >= $due - 3 * 86400) {
            notify((int) $p['client_id'], 'payment', 'Скоро платёж', "Платёж $sum по графику — до " . pn_kb_day($p['due_date']) . '.', "/kabinet/sdelka/{$p['did']}/", $now);
            pn_db()->prepare('update payments set reminded_3d = 1 where id = ?')->execute([$p['id']]); $made++;
        }
    }
    return $made;
}
