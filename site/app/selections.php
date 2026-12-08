<?php
// Подборки от менеджера (04.12, «что улучшить на сайте» №1). После звонка менеджер в админке («Подборки») собирает 1–20 квартир — ссылки
// с сайта или номера, по строке, — пишет пару слов и отправляет клиенту ссылку /podborka/<токен>/ (Telegram, WhatsApp, СМС). Клиент без входа
// смотрит карточки, отмечает «Нравится», записывается на просмотр (окно заявки lead.js, в заявке — название подборки). Менеджерам в рабочий
// чат Telegram: клиент открыл подборку (первый раз; превью мессенджеров и сам менеджер с входом в админку не считаются) и что понравилось.
// Если телефон — клиента кабинета, по галочке ему приходит уведомление. Токен — 16 случайных байт: ссылку не подобрать; страница — noindex.
const PN_SEL_MAX = 20;
const PN_SEL_BOTS = '~bot|crawl|spider|preview|whatsapp|telegram|facebookexternalhit|vkshare|skype|viber|slack|discord~i';

// «ссылка или номер» по строке → [ids, ошибки]. Ссылка: …/kvartiry/<id>-<…>/; номер: «12», «№12».
// $keep — квартиры, которые уже в подборке: снятую с сайта не считаем ошибкой (иначе старую подборку не сохранить; клиент её всё равно не видит).
function sel_parse_items(string $raw, array $keep = []): array {
    $ids = []; $bad = [];
    foreach (preg_split('~[\r\n,;]+~', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (preg_match('~kvartiry/(\d+)-[^/\s]*~u', $line, $m) || preg_match('~^(?:№|#|N)?\s*(\d{1,9})$~u', $line, $m)) $ids[] = (int) $m[1];
        else $bad[] = mb_substr($line, 0, 60);
    }
    $ids = array_values(array_unique($ids));
    if ($ids) {
        $st = pn_db()->prepare('select id from apartments where id in (' . implode(',', array_fill(0, count($ids), '?')) . ') and published = 1');
        $st->execute($ids); $ok = [...array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), ...array_map('intval', $keep)];
        foreach ($ids as $id) if (!in_array($id, $ok, true)) $bad[] = "№$id";
        $ids = array_values(array_filter($ids, fn($i) => in_array($i, $ok, true)));
    }
    return [$ids, $bad];
}
function sel_by_token(string $token): ?array {
    $st = pn_db()->prepare('select * from selections where token = ?'); $st->execute([$token]);
    return $st->fetch() ?: null;
}
function sel_ids(array $s, string $col = 'items'): array { return array_values(array_map('intval', (array) (json_decode((string) $s[$col], true) ?: []))); }
// Ссылка для клиента — домен по-русски (платформа.com): «xn--…» в мессенджере выглядит подозрительно; Telegram и WhatsApp кириллицу понимают.
// Подборки клиента для «Избранного» кабинета: привязанные к нему или на его номер (если клиент вошёл в кабинет позже подборки).
function sel_for_client(int $clientId, string $phone): array {
    try {
        // на номер — только ничьи (подборку сделали до входа клиента); закреплённые за другим, в том числе удалённым, аккаунтом — нет
        $st = pn_db()->prepare('select * from selections where client_id = ? or (phone = ? and client_id is null) order by id desc limit 20');
        $st->execute([$clientId, $phone]);
        return $st->fetchAll();
    } catch (Throwable $e) { return []; }                                       // до миграции 022
}
function sel_url(array $s): string {
    $st = Repo::settingsAll(); $label = pn_domain_label($st);
    return ($label !== '' ? 'https://' . $label . '/' : pn_site_url($st)) . 'podborka/' . $s['token'] . '/';
}

// Сохранить из формы админки. → ['id' => …] или ['errors' => [поле => текст], 'vals' => …]
function sel_save(array $post, int $userId, ?array $old, int $now): array {
    $title = mb_substr(trim(strip_tags((string) ($post['title'] ?? ''))), 0, 120);
    $note = mb_substr(trim((string) ($post['note'] ?? '')), 0, 1000);
    $phoneRaw = trim((string) ($post['phone'] ?? ''));
    $phone = $phoneRaw === '' ? null : phone_norm($phoneRaw);
    [$ids, $bad] = sel_parse_items((string) ($post['items'] ?? ''), $old ? sel_ids($old) : []);
    $err = [];
    if ($title === '') $err['title'] = 'Назовите подборку — клиент увидит это название';
    if ($bad) $err['items'] = 'Не нашли на сайте: ' . implode(', ', $bad) . '. Вставьте ссылку на квартиру с сайта или её номер';
    elseif (!$ids) $err['items'] = 'Добавьте хотя бы одну квартиру';
    elseif (count($ids) > PN_SEL_MAX) $err['items'] = 'Не больше ' . PN_SEL_MAX . ' квартир в подборке';
    if ($phoneRaw !== '' && $phone === null) $err['phone'] = 'Нужен мобильный номер России, например +7 900 123-45-67';
    if ($err) return ['errors' => $err];
    $cid = null;
    if ($phone) { $st = pn_db()->prepare('select id from clients where phone = ? and deleted_at is null'); $st->execute([$phone]); $cid = (int) pn_val($st) ?: null; }
    $db = pn_db();
    if ($old) {
        $db->prepare('update selections set title = ?, note = ?, phone = ?, client_id = ?, items = ? where id = ?')
            ->execute([$title, $note, $phone, $cid, json_encode($ids), (int) $old['id']]);
        $id = (int) $old['id']; $token = $old['token'];
        audit('update', 'selections', $id, ['items' => $ids]);
    } else {
        $token = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        $lead = (int) ($post['lead_id'] ?? 0) ?: null;
        $db->prepare('insert into selections(token, title, note, phone, client_id, lead_id, items, user_id, created_at) values (?,?,?,?,?,?,?,?,?)')
            ->execute([$token, $title, $note, $phone, $cid, $lead, json_encode($ids), $userId ?: null, gmdate('Y-m-d H:i:s', $now)]);
        $id = (int) $db->lastInsertId();
        audit('create', 'selections', $id, ['items' => $ids]);
    }
    if ($cid && !empty($post['notify']))
        notify($cid, 'selection', 'Менеджер подобрал для вас квартиры', $title . ' — ' . count($ids) . ' ' . pn_ru_plural(count($ids), 'квартира', 'квартиры', 'квартир'), "/podborka/$token/", $now);
    return ['id' => $id];
}

function sel_tg(string $text): void {
    $s = Repo::settingsAll();
    if (trim((string) ($s['tg_token'] ?? '')) === '' || trim((string) ($s['tg_chat_id'] ?? '')) === '') return;
    try { tg_send((string) $s['tg_chat_id'], $text); } catch (Throwable $e) {}
}
function sel_who(array $s): string { return $s['phone'] ? phone_pretty((string) $s['phone']) : 'клиент'; }

// Страница клиента /podborka/<токен>/.
function pn_selection_page(string $token): array {
    $s = sel_by_token($token);
    if (!$s) throw new PnHttp(404, [], 'Подборка не найдена');
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!isset($_COOKIE['pn_admin']) && !preg_match(PN_SEL_BOTS, $ua)) {              // считаем людей: не превью мессенджеров и не менеджера
        $now = gmdate('Y-m-d H:i:s', pn_now());
        pn_db()->prepare('update selections set views = views + 1, opened_at = coalesce(opened_at, ?) where id = ?')->execute([$now, (int) $s['id']]);
        if ($s['opened_at'] === null) sel_tg("👀 " . sel_who($s) . " открыл подборку «{$s['title']}» (" . count(sel_ids($s)) . ' кв.). ' . pn_site_url(Repo::settingsAll()) . 'admin/selections/' . $s['id']);
    }
    $by = []; foreach (Repo::apartments() as $a) $by[(int) $a['id']] = $a;
    $items = []; $gone = 0;
    foreach (sel_ids($s) as $id) if (isset($by[$id])) $items[] = $by[$id]; else $gone++;
    $seo = ['title' => $s['title'] . ' | Платформа недвижимости', 'description' => 'Подборка квартир от менеджера Платформы недвижимости', 'path' => 'podborka/' . $token . '/'];
    $html = pn_subpage(200, 'podborka', ['sel' => $s, 'items' => $items, 'gone' => $gone, 'liked' => sel_ids($s, 'liked'), 'cx' => pn_complexes_full(), 's' => Repo::settingsAll()],
        $seo, [], 2, true);
    return [200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'], $html];
}
// «Нравится»: POST /api/podborka/<токен>/like {id, on}. Только с этого сайта (Sec-Fetch-Site) и только квартиры этой подборки.
function pn_selection_like(string $token, array $post): array {
    $j = fn(int $c, array $v) => [$c, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'], json_encode($v, JSON_UNESCAPED_UNICODE)];
    $site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) return $j(403, ['ok' => false, 'error' => 'origin']);
    $s = sel_by_token($token);
    if (!$s) return $j(404, ['ok' => false, 'error' => 'not_found']);
    $id = (int) ($post['id'] ?? 0); $on = !empty($post['on']);
    if (!in_array($id, sel_ids($s), true)) return $j(400, ['ok' => false, 'error' => 'item']);
    // Чтение и запись — одной транзакцией (две отметки одновременно не теряются); менеджерам — только первая отметка квартиры:
    // снять и снова поставить — сообщения нет (иначе по ссылке можно засыпать рабочий чат).
    [$liked, $first] = login_tx(function () use ($s, $id, $on) {
        $st = pn_db()->prepare('select liked, liked_sent from selections where id = ?'); $st->execute([(int) $s['id']]); $r = pn_row($st) ?: ['liked' => '[]', 'liked_sent' => '[]'];
        $liked = sel_ids($r, 'liked'); $sent = sel_ids($r, 'liked_sent');
        $liked = $on ? array_values(array_unique([...$liked, $id])) : array_values(array_diff($liked, [$id]));
        $first = $on && !in_array($id, $sent, true);
        if ($first) $sent[] = $id;
        pn_db()->prepare('update selections set liked = ?, liked_sent = ? where id = ?')->execute([json_encode($liked), json_encode($sent), (int) $s['id']]);
        return [$liked, $first];
    });
    if ($first) {
        $a = null; foreach (Repo::apartments() as $x) if ((int) $x['id'] === $id) $a = $x;
        if ($a) sel_tg('👍 ' . sel_who($s) . " — в подборке «{$s['title']}» понравилась: " . pn_rooms((int) $a['rooms']) . ', ' . pn_area($a['area'])
            . ($a['complex'] ? ', ' . $a['complex'] : '') . ' — ' . pn_mln((int) $a['price']) . '. ' . pn_site_url(Repo::settingsAll()) . 'kvartiry/' . $a['slug'] . '/');
    }
    return $j(200, ['ok' => true, 'liked' => $liked]);
}

// ---- Админка: «Подборки» ----
function pn_admin_selections(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db();
    $old = null;
    if (ctype_digit($sub)) {
        $st = $db->prepare('select * from selections where id = ?'); $st->execute([(int) $sub]);
        $old = pn_row($st) ?: null;
        if (!$old) throw new PnHttp(404, [], 'Подборка не найдена');
        if ($method === 'POST' && ($post['do'] ?? '') === 'delete') {
            $db->prepare('delete from selections where id = ?')->execute([(int) $old['id']]); audit('delete', 'selections', (int) $old['id']);
            return pn_redirect('/admin/selections', 'Подборка удалена — ссылка больше не открывается');
        }
    } elseif ($sub === 'add') {                                                  // «+ В подборку» со страницы квартиры: в какую добавить
        $apt = (int) ($post['apt'] ?? $_GET['apt'] ?? 0);
        $st = $db->prepare('select id, slug, rooms, area, price from apartments where id = ? and published = 1'); $st->execute([$apt]);
        $a = $st->fetch(); $st->closeCursor();
        if (!$a) throw new PnHttp(404, [], 'Квартира не найдена или снята с сайта');
        if ($method === 'POST') {
            $st = $db->prepare('select * from selections where id = ?'); $st->execute([(int) ($post['sel'] ?? 0)]);
            $sel = $st->fetch(); $st->closeCursor();
            if (!$sel) return pn_redirect('/admin/selections/add?apt=' . $apt, 'Выберите подборку');
            $items = sel_ids($sel);
            if (!in_array($apt, $items, true) && count($items) >= PN_SEL_MAX)
                return pn_redirect('/admin/selections/' . $sel['id'], 'В подборке уже ' . PN_SEL_MAX . ' квартир — уберите лишнюю, чтобы добавить №' . $apt);
            if (!in_array($apt, $items, true)) $items[] = $apt;
            $db->prepare('update selections set items = ? where id = ?')->execute([json_encode($items), (int) $sel['id']]);
            audit('update', 'selections', (int) $sel['id'], ['add' => $apt]);
            return pn_redirect('/admin/selections/' . $sel['id'], 'Квартира №' . $apt . ' в подборке — по ссылке уже видна');
        }
        $rows = $db->query('select id, title, phone, items, created_at from selections order by id desc limit 20')->fetchAll();
        return pn_admin_page('В подборку', 'admin/selection_add', ['active' => 'selections', 'a' => $a, 'rows' => $rows]);
    } elseif ($sub !== '' && $sub !== 'new') throw new PnHttp(404, [], 'Нет такой страницы');
    if ($method === 'POST' && ($post['do'] ?? '') === 'save') {
        $r = sel_save($post, (int) $u['id'], $old, pn_now());
        if (isset($r['id'])) return pn_redirect('/admin/selections/' . $r['id'], $old ? 'Подборка сохранена — по ссылке уже новое' : 'Подборка готова — отправьте ссылку клиенту');
        return pn_admin_page($old ? 'Подборка' : 'Новая подборка', 'admin/selection', ['active' => 'selections', 'sel' => $old, 'vals' => $post, 'errors' => $r['errors']]);
    }
    if ($sub === 'new' || $old) {
        $vals = $old ? ['title' => $old['title'], 'note' => $old['note'], 'phone' => $old['phone'] ? phone_pretty($old['phone']) : '',
            'items' => implode("\n", array_map(fn($i) => "№$i", sel_ids($old)))] : ['title' => '', 'note' => '', 'phone' => '', 'items' => ''];
        if (!$old && is_string($_GET['items'] ?? null)) $vals['items'] = mb_substr($_GET['items'], 0, 2000);   // «новая с этой квартирой»
        if (!$old && ctype_digit((string) ($_GET['lead'] ?? ''))) {                  // из заявки: телефон, имя, номер заявки
            $st = $db->prepare('select * from leads where id = ?'); $st->execute([(int) $_GET['lead']]);
            if ($l = $st->fetch()) $vals = ['title' => 'Подборка для ' . (trim((string) $l['name']) ?: 'вас'), 'phone' => phone_pretty((string) $l['phone']), 'lead_id' => (int) $l['id']] + $vals;
        }
        if (!$old && ctype_digit((string) ($_GET['client'] ?? ''))) {
            $st = $db->prepare('select * from clients where id = ? and deleted_at is null'); $st->execute([(int) $_GET['client']]);
            if ($c = $st->fetch()) $vals = ['title' => 'Подборка для ' . (trim((string) $c['name']) ?: 'вас'), 'phone' => phone_pretty((string) $c['phone'])] + $vals;
        }
        $items = [];
        if ($old) { $by = []; foreach (Repo::apartments() as $a) $by[(int) $a['id']] = $a; foreach (sel_ids($old) as $i) $items[$i] = $by[$i] ?? null; }
        return pn_admin_page($old ? 'Подборка' : 'Новая подборка', 'admin/selection', ['active' => 'selections', 'sel' => $old, 'vals' => $vals, 'errors' => [], 'items' => $items]);
    }
    $rows = $db->query('select s.*, u.login from selections s left join users u on u.id = s.user_id order by s.id desc limit 300')->fetchAll();
    return pn_admin_page('Подборки', 'admin/selections', ['active' => 'selections', 'rows' => $rows]);
}
