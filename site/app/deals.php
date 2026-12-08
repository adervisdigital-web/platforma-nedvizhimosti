<?php
// Сделки клиентов кабинета: этапы по шаблону, документы и акты (файлы — в data/private, отдаются только через PHP), график платежей.
// Разделы админки «Клиенты» и «Сделки». Страницы сделки в кабинете — cabinet.php.
const PN_DEAL_TEMPLATES = [
    'kvartira' => ['Бронь', 'Одобрение ипотеки', 'Договор', 'Регистрация', 'Ключи'],
    'remont' => ['Замер', 'Смета', 'Договор', 'Черновые работы', 'Чистовые работы', 'Приёмка'],
    'dom' => ['Проект', 'Фундамент', 'Коробка', 'Кровля', 'Тёплый контур', 'Сдача'],
];
const PN_DEAL_KINDS = ['kvartira' => 'Квартира', 'remont' => 'Ремонт', 'dom' => 'Дом'];
const PN_DEAL_STATUS = ['active' => 'идёт', 'done' => 'завершена', 'canceled' => 'отменена'];
const PN_STAGE_STATUS = ['plan' => 'впереди', 'work' => 'идёт', 'done' => 'готово'];
const PN_FILE_KINDS = ['contract' => 'Договор', 'estimate' => 'Смета', 'plan' => 'Планировка', 'act' => 'Акт', 'other' => 'Документ'];
const PN_FILE_MAX = 20 * 1048576;
const PN_FILE_TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

// Закрытые файлы — вне public (тесты подменяют $GLOBALS['PN_PRIVATE_DIR']).
function pn_private_dir(): string { return rtrim($GLOBALS['PN_PRIVATE_DIR'] ?? (pn_config()['root'] . '/data/private'), '/\\'); }

function deal_create(int $clientId, string $kind, string $title, string $objectRef, string $address, ?int $managerId): int {
    if (!isset(PN_DEAL_TEMPLATES[$kind])) throw new InvalidArgumentException('kind');
    $db = pn_db();
    $db->prepare('insert into deals(client_id, kind, title, object_ref, address, manager_id) values (?,?,?,?,?,?)')
        ->execute([$clientId, $kind, mb_substr(trim($title), 0, 200) ?: PN_DEAL_KINDS[$kind], mb_substr(trim($objectRef), 0, 200), mb_substr(trim($address), 0, 200), $managerId]);
    $id = (int) $db->lastInsertId();
    $ins = $db->prepare('insert into deal_stages(deal_id, ord, title) values (?,?,?)');
    foreach (PN_DEAL_TEMPLATES[$kind] as $i => $t) $ins->execute([$id, $i + 1, $t]);
    return $id;
}
// Сделка с этапами, файлами и платежами. $clientId — только своя и не отменённая (для кабинета).
function deal_get(int $dealId, ?int $clientId = null): ?array {
    $st = pn_db()->prepare('select * from deals where id = ?');
    $st->execute([$dealId]);
    $d = $st->fetch();
    if (!$d) return null;
    if ($clientId !== null && ((int) $d['client_id'] !== $clientId || $d['status'] === 'canceled')) return null;
    foreach (['stages' => 'select * from deal_stages where deal_id = ? order by ord, id', 'files' => 'select * from deal_files where deal_id = ? order by id desc',
              'payments' => 'select * from payments where deal_id = ? order by due_date, id'] as $k => $sql) {
        $s = pn_db()->prepare($sql); $s->execute([$dealId]); $d[$k] = $s->fetchAll();
    }
    return $d;
}
function deals_for_client(int $clientId): array {
    $st = pn_db()->prepare("select * from deals where client_id = ? and status <> 'canceled' order by status = 'done', id desc");
    $st->execute([$clientId]);
    return $st->fetchAll();
}
function deal_touch(int $dealId): void { pn_db()->prepare("update deals set updated_at = datetime('now') where id = ?")->execute([$dealId]); }
function pn_deal_date(string $v): ?string {
    $v = trim($v);
    return preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
}

// Этапы из формы: строки [id?, title, status, date_plan, date_done, del?]. Существующие — только этой сделки; без id — новые; del или пустое название — удалить.
function deal_stage_save(int $dealId, array $rows): void {
    $db = pn_db(); $ord = 0;
    $st = $db->prepare('select id, status from deal_stages where deal_id = ?'); $st->execute([$dealId]);
    $was = array_column($st->fetchAll(), 'status', 'id');
    foreach ($rows as $r) {
        $id = (int) ($r['id'] ?? 0);
        $title = mb_substr(trim((string) ($r['title'] ?? '')), 0, 120);
        if ($id && !array_key_exists($id, $was)) continue;
        if (!empty($r['del']) || $title === '') { if ($id) $db->prepare('delete from deal_stages where id = ?')->execute([$id]); continue; }
        $status = in_array($r['status'] ?? '', ['plan', 'work', 'done'], true) ? $r['status'] : 'plan';
        $dp = pn_deal_date((string) ($r['date_plan'] ?? '')); $dd = pn_deal_date((string) ($r['date_done'] ?? ''));
        if ($status === 'done' && !$dd) $dd = date('Y-m-d', pn_now());
        if ($status !== 'done') $dd = null;
        $ord++;
        if ($id) $db->prepare('update deal_stages set ord = ?, title = ?, status = ?, date_plan = ?, date_done = ? where id = ?')->execute([$ord, $title, $status, $dp, $dd, $id]);
        else { $db->prepare('insert into deal_stages(deal_id, ord, title, status, date_plan, date_done) values (?,?,?,?,?,?)')->execute([$dealId, $ord, $title, $status, $dp, $dd]); $id = (int) $db->lastInsertId(); }
        if ($status === 'done' && ($was[$id] ?? '') !== 'done' && function_exists('deal_on_stage_done')) deal_on_stage_done($dealId, $id, $title);
    }
    audit('stages', 'deals', $dealId);
    deal_touch($dealId);
}

// Документ сделки: PDF, JPG или PNG до 20 МБ (тип — по содержимому и расширению), случайное имя в data/private/deals/<id>/.
function deal_file_add(int $dealId, array $up, string $kind, string $title, ?int $stageId, bool $isAct, int $userId): array {
    $fail = fn(string $e) => ['ok' => false, 'error' => $e];
    $err = (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE);
    if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return $fail('size');
    if ($err !== UPLOAD_ERR_OK || empty($up['tmp_name']) || !is_file($up['tmp_name'])) return $fail('upload');
    $size = (int) filesize($up['tmp_name']);
    if ($size <= 0) return $fail('upload');
    if ($size > PN_FILE_MAX) return $fail('size');
    $ext = strtolower(pathinfo((string) ($up['name'] ?? ''), PATHINFO_EXTENSION));
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($up['tmp_name']);
    if (!isset(PN_FILE_TYPES[$ext]) || PN_FILE_TYPES[$ext] !== $mime) return $fail('type');
    $st = pn_db()->prepare('select count(*) from deals where id = ?'); $st->execute([$dealId]);
    if (!(int) pn_val($st)) return $fail('deal');
    if ($stageId) { $st = pn_db()->prepare('select count(*) from deal_stages where id = ? and deal_id = ?'); $st->execute([$stageId, $dealId]); if (!(int) pn_val($st)) $stageId = null; }
    $rel = "deals/$dealId/" . bin2hex(random_bytes(16)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
    $abs = pn_private_dir() . '/' . $rel;
    if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0750, true) && !is_dir(dirname($abs))) return $fail('upload');
    $ok = is_uploaded_file($up['tmp_name']) ? move_uploaded_file($up['tmp_name'], $abs) : (PHP_SAPI === 'cli' && copy($up['tmp_name'], $abs));   // в тестах — копия
    if (!$ok) return $fail('upload');
    if (!isset(PN_FILE_KINDS[$kind])) $kind = 'other';
    $isAct = $isAct || $kind === 'act';
    $title = mb_substr(trim($title), 0, 160) ?: PN_FILE_KINDS[$isAct ? 'act' : $kind];
    pn_db()->prepare('insert into deal_files(deal_id, stage_id, kind, title, path, size, mime, uploaded_by, act_state) values (?,?,?,?,?,?,?,?,?)')
        ->execute([$dealId, $stageId, $isAct ? 'act' : $kind, $title, $rel, $size, $mime, $userId, $isAct ? 'pending' : null]);
    $id = (int) pn_db()->lastInsertId();
    audit('file', 'deals', $dealId, ['file' => $id, 'title' => $title]);
    deal_touch($dealId);
    if (function_exists('deal_on_file_added')) deal_on_file_added($dealId, $id, $title, $isAct);
    return ['ok' => true, 'id' => $id];
}
function pn_deal_file_error(string $e): string {
    return ['size' => 'Файл больше 20 МБ', 'type' => 'Нужен PDF, JPG или PNG', 'deal' => 'Нет такой сделки'][$e] ?? 'Файл не загрузился — попробуйте ещё раз';
}
// Файл для отдачи: $clientId — только хозяину сделки (кабинет); null — менеджеру (админка).
function deal_file_send(int $fileId, ?int $clientId): ?array {
    $st = pn_db()->prepare('select f.*, d.client_id, d.status as deal_status from deal_files f join deals d on d.id = f.deal_id where f.id = ?');
    $st->execute([$fileId]);
    $f = $st->fetch();
    if (!$f) return null;
    if ($clientId !== null && ((int) $f['client_id'] !== $clientId || $f['deal_status'] === 'canceled')) return null;
    if (!preg_match('~^deals/\d+/[0-9a-f]{32}\.(pdf|jpg|png)$~', (string) $f['path'], $m)) return null;
    $abs = pn_private_dir() . '/' . $f['path'];
    if (!is_file($abs)) return null;
    return ['path' => $abs, 'mime' => (string) $f['mime'], 'name' => $f['title'] . '.' . $m[1], 'deal_id' => (int) $f['deal_id']];
}
function pn_file_response(array $f): array {
    return [200, ['Content-Type' => $f['mime'], 'Content-Disposition' => "inline; filename*=UTF-8''" . rawurlencode($f['name']),
        'Content-Length' => (string) filesize($f['path'])], (string) file_get_contents($f['path'])];
}

// Сумма из формы в рублях: «1 500 000», «1 500 000,00», «1500000.50» (копейки округляются). Непонятное — 0.
function pn_money_parse(string $s): int {
    $s = str_replace(['₽', 'руб.', 'руб', ' ', "\u{00A0}", "\u{202F}"], '', trim($s));
    $s = str_replace(',', '.', $s);
    return preg_match('~^\d+(\.\d{1,2})?$~', $s) ? (int) round((float) $s) : 0;
}

// Клиент подтверждает акт: один раз; время и хеш IP записываются; менеджерам — в Telegram.
function act_confirm(int $fileId, int $clientId, string $ip, int $now): string {
    $st = pn_db()->prepare("select f.*, d.client_id, d.title as deal_title from deal_files f join deals d on d.id = f.deal_id
        where f.id = ? and f.kind = 'act' and d.status <> 'canceled'");
    $st->execute([$fileId]);
    $f = pn_row($st);
    if (!$f || (int) $f['client_id'] !== $clientId || $f['act_state'] === null) return 'not_found';
    if ($f['act_state'] === 'confirmed') return 'already';
    $up = pn_db()->prepare("update deal_files set act_state = 'confirmed', confirmed_at = ?, confirmed_ip_hash = ? where id = ? and act_state = 'pending'");
    $up->execute([gmdate('Y-m-d H:i:s', $now), pn_hmac('ip|' . $ip), $fileId]);
    if ($up->rowCount() !== 1) return 'already';
    audit('act_confirm', 'deals', (int) $f['deal_id'], ['file' => $fileId, 'client' => $clientId, 'at' => gmdate('Y-m-d H:i:s', $now)]);   // след в журнале — кроме записи в файле
    $s = Repo::settingsAll();
    if (!empty($s['tg_chat_id'])) tg_send($s['tg_chat_id'], "Клиент подтвердил акт «{$f['title']}» по сделке №{$f['deal_id']} «{$f['deal_title']}». Время записано в админке.");
    return 'ok';
}

// Равные платежи: последний забирает остаток; даты — от первой с шагом в месяцах (31-е → последний день короткого месяца). Заменяет неоплаченные.
function payments_split(int $dealId, int $total, string $firstDate, int $count, int $stepMonths = 1): void {
    $d0 = pn_deal_date($firstDate);
    if (!$d0 || $total <= 0 || $count < 1 || $count > 120 || $stepMonths < 1 || $stepMonths > 12) throw new InvalidArgumentException('split');
    $db = pn_db();
    $db->prepare("delete from payments where deal_id = ? and status = 'plan'")->execute([$dealId]);
    [$y, $m, $day] = array_map('intval', explode('-', $d0));
    $part = intdiv($total, $count);
    $ins = $db->prepare('insert into payments(deal_id, due_date, amount) values (?,?,?)');
    for ($i = 0; $i < $count; $i++) {
        $k = $m - 1 + $i * $stepMonths; $yy = $y + intdiv($k, 12); $mm = $k % 12 + 1;
        $dd = min($day, (int) date('t', mktime(0, 0, 0, $mm, 1, $yy)));
        $ins->execute([$dealId, sprintf('%04d-%02d-%02d', $yy, $mm, $dd), $i === $count - 1 ? $total - $part * ($count - 1) : $part]);
    }
    audit('payments', 'deals', $dealId, ['total' => $total, 'count' => $count]);
    deal_touch($dealId);
}
function payment_mark_paid(int $paymentId, bool $paid, int $userId, int $now): void {
    pn_db()->prepare('update payments set status = ?, paid_at = ? where id = ?')->execute([$paid ? 'paid' : 'plan', $paid ? date('Y-m-d', $now) : null, $paymentId]);
    audit('payment', 'payments', $paymentId, ['paid' => $paid, 'by' => $userId]);
}
function deal_progress(array $deal): array {
    $done = 0; $cur = '';
    foreach ($deal['stages'] as $s) { if ($s['status'] === 'done') $done++; elseif ($cur === '') $cur = (string) $s['title']; }
    return ['done' => $done, 'total' => count($deal['stages']), 'current' => $cur];
}

// ---- Админка: «Клиенты» ----
function pn_admin_clients(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db();
    if (ctype_digit($sub)) {
        $st = $db->prepare('select * from clients where id = ?'); $st->execute([(int) $sub]);
        $c = pn_row($st);
        if (!$c) throw new PnHttp(404, [], 'Нет такого клиента');
        $code = null;
        if ($method === 'POST' && ($post['do'] ?? '') === 'code' && $c['deleted_at'] === null) $code = login_manager_code($c['phone'], (int) $u['id'], pn_now())['code'] ?? null;
        $ds = $db->prepare('select * from deals where client_id = ? order by id desc'); $ds->execute([(int) $c['id']]);
        return pn_admin_page('Клиент', 'admin/client', ['active' => 'clients', 'c' => $c, 'leads' => client_leads((int) $c['id']), 'deals' => $ds->fetchAll(), 'code' => $code]);
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    $sql = 'select c.*, (select count(*) from deals d where d.client_id = c.id) as deals_n from clients c where c.deleted_at is null';
    $args = [];
    if ($q !== '') {
        $digits = pn_phone_q($q);                                              // 8 900… / +7 900… → 900… (как в «Заявках»)
        $sql .= ' and (pn_lower(c.name) like ?' . (strlen($digits) >= 3 ? ' or c.phone like ?' : '') . ')';   // pn_lower — регистр по-русски (app/db.php)
        $args[] = '%' . mb_strtolower($q) . '%';
        if (strlen($digits) >= 3) $args[] = '%' . $digits . '%';
    }
    $issued = null;                                                             // код по номеру: клиента ещё нет — карточка создаётся
    if ($method === 'POST' && ($post['do'] ?? '') === 'code') {
        $r = login_manager_code((string) ($post['phone'] ?? ''), (int) $u['id'], pn_now());
        $issued = !empty($r['ok']) ? ['code' => $r['code'], 'id' => $r['client_id'], 'phone' => phone_norm((string) $post['phone'])]
            : ['error' => 'Нужен мобильный номер России, например +7 900 123-45-67'];
    }
    $pg = pn_admin_pager($db, $sql, $args, $q !== '' ? ['q' => $q] : []);           // по 100 (app/crud.php): клиентом становится любой, кто вошёл в кабинет
    $st = $db->prepare($sql . ' order by c.id desc' . $pg['limit']); $st->execute($args);
    return pn_admin_page('Клиенты', 'admin/clients', ['active' => 'clients', 'rows' => $st->fetchAll(), 'q' => $q, 'issued' => $issued, 'pg' => $pg]);
}

// ---- Админка: «Сделки» ----
function pn_admin_deals(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db(); $uid = (int) $u['id'];
    if ($sub === '' && $method === 'POST' && ($post['do'] ?? '') === 'create') {
        $cid = (int) ($post['client_id'] ?? 0); $kind = (string) ($post['kind'] ?? '');
        $st = $db->prepare('select count(*) from clients where id = ? and deleted_at is null'); $st->execute([$cid]);
        if (!isset(PN_DEAL_TEMPLATES[$kind]) || !(int) pn_val($st)) return pn_redirect('/admin/clients' . ($cid ? "/$cid" : ''), 'Не получилось: выберите клиента и тип сделки');
        $id = deal_create($cid, $kind, (string) ($post['title'] ?? ''), (string) ($post['object_ref'] ?? ''), (string) ($post['address'] ?? ''), $uid);
        audit('create', 'deals', $id, ['client' => $cid, 'kind' => $kind]);
        return pn_redirect("/admin/deals/$id", 'Сделка создана. Этапы — из шаблона: поправьте их под договор');
    }
    if (preg_match('~^(\d+)/file/(\d+)$~', $sub, $m)) {
        $f = deal_file_send((int) $m[2], null);
        if (!$f || $f['deal_id'] !== (int) $m[1]) throw new PnHttp(404, [], 'Нет такого файла');
        return pn_file_response($f);
    }
    if (ctype_digit($sub)) {
        $id = (int) $sub;
        $d = deal_get($id);
        if (!$d) throw new PnHttp(404, [], 'Нет такой сделки');
        if ($method === 'POST') return pn_redirect("/admin/deals/$id", pn_admin_deal_post($id, $post, $files, $uid));
        $st = $db->prepare('select * from clients where id = ?'); $st->execute([(int) $d['client_id']]);
        return pn_admin_page('Сделка №' . $id, 'admin/deal', ['active' => 'deals', 'd' => $d, 'client' => $st->fetch(), 'progress' => deal_progress($d)]);
    }
    $rows = $db->query("select d.*, c.phone, c.name as client_name from deals d join clients c on c.id = d.client_id
        order by d.status = 'canceled', d.status = 'done', d.id desc limit 300")->fetchAll();
    foreach ($rows as &$r) $r['progress'] = deal_progress(['stages' => $db->query('select status, title from deal_stages where deal_id = ' . (int) $r['id'] . ' order by ord, id')->fetchAll()]);
    unset($r);
    return pn_admin_page('Сделки', 'admin/deals', ['active' => 'deals', 'rows' => $rows]);
}
// Действия на странице сделки. Возвращает сообщение для плашки.
function pn_admin_deal_post(int $id, array $post, array $files, int $uid): string {
    $db = pn_db();
    $own = function (string $table, int $rowId) use ($db, $id): bool {
        $st = $db->prepare("select count(*) from $table where id = ? and deal_id = ?"); $st->execute([$rowId, $id]); return (bool) pn_val($st);
    };
    switch ((string) ($post['do'] ?? '')) {
        case 'main':
            $status = isset(PN_DEAL_STATUS[$post['status'] ?? '']) ? $post['status'] : 'active';
            $was = (string) (deal_get($id)['status'] ?? '');
            $db->prepare("update deals set title = ?, object_ref = ?, address = ?, status = ?, updated_at = datetime('now') where id = ?")
                ->execute([mb_substr(trim((string) ($post['title'] ?? '')), 0, 200) ?: 'Сделка', mb_substr(trim((string) ($post['object_ref'] ?? '')), 0, 200),
                    mb_substr(trim((string) ($post['address'] ?? '')), 0, 200), $status, $id]);
            audit('update', 'deals', $id, ['status' => $status]);
            if ($status === 'done' && $was !== 'done') deal_on_done($id);                   // клиенту — «Как всё прошло?» (app/reviews.php)
            return 'Сделка сохранена';
        case 'stages':
            deal_stage_save($id, array_values((array) ($post['st'] ?? [])));
            return 'Этапы сохранены';
        case 'upload':
            $r = deal_file_add($id, (array) ($files['file'] ?? []), (string) ($post['kind'] ?? 'other'), (string) ($post['title'] ?? ''),
                ($post['stage_id'] ?? '') !== '' ? (int) $post['stage_id'] : null, !empty($post['is_act']), $uid);
            return $r['ok'] ? 'Файл загружен — клиент видит его в кабинете' : pn_deal_file_error($r['error']);
        case 'file_delete':
            $fid = (int) ($post['file_id'] ?? 0);
            if (!$own('deal_files', $fid)) return 'Нет такого файла';
            $st = $db->prepare('select act_state from deal_files where id = ?'); $st->execute([$fid]);
            if (pn_val($st) === 'confirmed') return 'Подтверждённый клиентом акт удалить нельзя: это запись о подтверждении';
            $f = deal_file_send($fid, null);
            $db->prepare('delete from deal_files where id = ?')->execute([$fid]);
            if ($f) @unlink($f['path']);
            audit('file_delete', 'deals', $id, ['file' => $fid]);
            return 'Файл удалён';
        case 'split':
            $total = pn_money_parse((string) ($post['total'] ?? ''));
            try { payments_split($id, $total, (string) ($post['first'] ?? ''), (int) ($post['count'] ?? 0), max(1, (int) ($post['step'] ?? 1))); }
            catch (InvalidArgumentException $e) { return 'Не получилось: проверьте сумму, дату первого платежа и количество'; }
            return 'График платежей составлен';
        case 'payment_add':
            $amount = pn_money_parse((string) ($post['amount'] ?? ''));
            $due = pn_deal_date((string) ($post['due'] ?? ''));
            if ($amount <= 0 || !$due) return 'Не получилось: укажите дату и сумму';
            $db->prepare('insert into payments(deal_id, due_date, amount, note) values (?,?,?,?)')->execute([$id, $due, $amount, mb_substr(trim((string) ($post['note'] ?? '')), 0, 200)]);
            audit('payment_add', 'deals', $id, ['amount' => $amount, 'due' => $due]);
            return 'Платёж добавлен';
        case 'pay':
            $pid = (int) ($post['payment_id'] ?? 0);
            if (!$own('payments', $pid)) return 'Нет такого платежа';
            payment_mark_paid($pid, !empty($post['paid']), $uid, pn_now());
            return !empty($post['paid']) ? 'Платёж отмечен оплаченным' : 'Отметка об оплате снята';
        case 'payment_delete':
            $pid = (int) ($post['payment_id'] ?? 0);
            if (!$own('payments', $pid)) return 'Нет такого платежа';
            $db->prepare("delete from payments where id = ? and status = 'plan'")->execute([$pid]);
            audit('payment_delete', 'deals', $id, ['payment' => $pid]);
            return 'Платёж удалён';
    }
    return 'Неизвестное действие';
}
