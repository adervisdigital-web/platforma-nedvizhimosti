<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Сделки: этапы из шаблона, документы и акты, платежи; админка и кабинет (задача 5 плана 2026-12-02).
function pn_deal_fixture(): array {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    $dir = __DIR__ . '/_tmp/private'; pn_rm_tree($dir); $GLOBALS['PN_PRIVATE_DIR'] = $dir;
    $a = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    $b = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    return [$a, $b];
}
function pn_rm_tree(string $d): void {
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir((string) $f) : unlink((string) $f);
    rmdir($d);
}
function pn_upload(string $name, string $body, int $padTo = 0): array {
    $p = __DIR__ . '/_tmp/up-' . bin2hex(random_bytes(4)); file_put_contents($p, $body);
    if ($padTo) { $h = fopen($p, 'r+'); fseek($h, $padTo - 1); fwrite($h, "\0"); fclose($h); }
    return ['name' => $name, 'tmp_name' => $p, 'size' => filesize($p), 'error' => 0, 'type' => 'application/octet-stream'];
}
const PN_PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
function pn_as_client(int $id): void { $_COOKIE = []; ClientAuth::reset(); ClientAuth::issueSession($id); }
function pn_as_manager(): array {
    pn_db()->prepare('insert or ignore into users(login,password_hash,role) values (?,?,?)')->execute(['mgr', password_hash('пароль-менеджера', PASSWORD_DEFAULT), 'manager']);
    pn_ok(Auth::login('mgr', 'пароль-менеджера'), 'вход менеджера');
    return Auth::user();
}

pn_t('сделка из шаблона: ремонт → 6 этапов по порядку, первый «Замер»', function () {
    [$a] = pn_deal_fixture();
    $d = deal_get(deal_create($a, 'remont', 'Ремонт квартиры', 'kvartiry/test/', 'ул. Амундсена, 1', null));
    pn_eq(array_column($d['stages'], 'title'), PN_DEAL_TEMPLATES['remont']);
    pn_eq(count(PN_DEAL_TEMPLATES['kvartira']), 5); pn_eq(count(PN_DEAL_TEMPLATES['dom']), 6);
    pn_eq([$d['stages'][0]['title'], $d['stages'][0]['status'], $d['status']], ['Замер', 'plan', 'active']);
});
pn_t('доступ: клиент Б не получает сделку, файл и платежи клиента А', function () {
    [$a, $b] = pn_deal_fixture();
    $id = deal_create($a, 'dom', 'Дом «Северный Урал 235»', 'doma/test/', '', null);
    payments_split($id, 900_000, '2026-12-15', 3);
    $f = deal_file_add($id, pn_upload('Договор.pdf', PN_PDF), 'contract', 'Договор', null, false, 1);
    pn_eq(deal_get($id, $b), null); pn_eq(deal_file_send($f['id'], $b), null);
    pn_ok(deal_get($id, $a) !== null && count(deal_get($id, $a)['payments']) === 3, 'своё видно');
    pn_as_client($b);
    pn_eq(pn_route('GET', "/kabinet/sdelka/$id/")[0], 404);
    pn_eq(pn_route('GET', "/kabinet/fajl/{$f['id']}/")[0], 404);
    pn_as_client($a);
    [$code, , $html] = pn_route('GET', "/kabinet/sdelka/$id/");
    pn_eq($code, 200); pn_ok(str_contains($html, 'Фундамент') && str_contains($html, '300 000'), 'этапы и платежи на странице');
});
pn_t('файл: PDF принят и лежит вне public; EXE и 20 МБ + 1 байт — отказ', function () {
    [$a] = pn_deal_fixture();
    $id = deal_create($a, 'remont', 'Ремонт', '', '', null);
    $f = deal_file_add($id, pn_upload('Смета.pdf', PN_PDF), 'estimate', 'Смета', null, false, 1);
    pn_eq($f['ok'], true);
    $row = pn_db()->query('select * from deal_files where id = ' . (int) $f['id'])->fetch();
    pn_ok(str_starts_with(str_replace('\\', '/', $row['path']), "deals/$id/") && preg_match('~/[0-9a-f]{32}\.pdf$~', $row['path']) === 1, 'случайное имя в каталоге сделки: ' . $row['path']);
    pn_ok(is_file($GLOBALS['PN_PRIVATE_DIR'] . '/' . $row['path']), 'файл на месте');
    pn_eq($row['mime'], 'application/pdf');
    pn_eq(deal_file_add($id, pn_upload('virus.exe', "MZ\x90\x00" . str_repeat("\0", 200)), 'other', 'Файл', null, false, 1)['error'], 'type');
    pn_eq(deal_file_add($id, pn_upload('pdf.exe', PN_PDF), 'other', 'Файл', null, false, 1)['error'], 'type', 'расширение не то');
    pn_eq(deal_file_add($id, pn_upload('big.pdf', PN_PDF, 20 * 1048576 + 1), 'other', 'Большой', null, false, 1)['error'], 'size');
});
pn_t('файл: отдача хозяину и менеджеру, чужому — 404', function () {
    [$a, $b] = pn_deal_fixture();
    $id = deal_create($a, 'remont', 'Ремонт', '', '', null);
    $f = deal_file_add($id, pn_upload('Смета.pdf', PN_PDF), 'estimate', 'Смета', null, false, 1);
    pn_as_client($a);
    [$code, $h, $body] = pn_route('GET', "/kabinet/fajl/{$f['id']}/");
    pn_eq([$code, $h['Content-Type'], $body], [200, 'application/pdf', PN_PDF]);
    pn_ok(str_contains($h['Content-Disposition'], "filename*=UTF-8''"), 'имя файла');
    pn_eq(pn_route('GET', '/kabinet/fajl/999/')[0], 404);
    pn_as_manager();
    pn_eq(pn_route('GET', "/admin/deals/$id/file/{$f['id']}")[0], 200);
    pn_eq(pn_route('GET', '/admin/deals/' . ($id + 1) . "/file/{$f['id']}")[0], 404, 'файл другой сделки');
    $_SESSION = [];
});
pn_t('акт: подтверждение один раз; повтор → already; не акт → not_found', function () {
    [$a, $b] = pn_deal_fixture();
    $id = deal_create($a, 'remont', 'Ремонт', '', '', null);
    $act = deal_file_add($id, pn_upload('Акт.pdf', PN_PDF), 'act', 'Акт: черновые работы', null, true, 1);
    $doc = deal_file_add($id, pn_upload('Смета.pdf', PN_PDF), 'estimate', 'Смета', null, false, 1);
    pn_eq(pn_db()->query('select act_state from deal_files where id = ' . $act['id'])->fetchColumn(), 'pending');
    pn_eq(act_confirm($act['id'], $b, '1.1.1.1', 1_000_000), 'not_found', 'чужой');
    pn_eq(act_confirm($act['id'], $a, '1.1.1.1', 1_000_000), 'ok');
    pn_eq(act_confirm($act['id'], $a, '1.1.1.1', 1_000_100), 'already');
    pn_eq(act_confirm($doc['id'], $a, '1.1.1.1', 1_000_000), 'not_found', 'не акт');
    $r = pn_db()->query('select * from deal_files where id = ' . $act['id'])->fetch();
    pn_ok($r['confirmed_at'] !== null && strlen((string) $r['confirmed_ip_hash']) === 64 && $r['confirmed_ip_hash'] !== '1.1.1.1', 'время и хеш IP');
});
pn_t('платежи: 1 000 000 на 3 → 333 333, 333 333, 333 334', function () {
    [$a] = pn_deal_fixture();
    $id = deal_create($a, 'dom', 'Дом', '', '', null);
    payments_split($id, 1_000_000, '2026-12-15', 3);
    pn_eq(array_map('intval', pn_db()->query("select amount from payments where deal_id = $id order by due_date")->fetchAll(PDO::FETCH_COLUMN)), [333_333, 333_333, 333_334]);
    payments_split($id, 600_000, '2027-01-10', 2);
    pn_eq((int) pn_db()->query("select count(*) from payments where deal_id = $id")->fetchColumn(), 2, 'новая разбивка заменяет неоплаченные');
});
pn_t('платежи: с 31.01 шагом в месяц → 31.01, 28.02, 31.03', function () {
    [$a] = pn_deal_fixture();
    $id = deal_create($a, 'dom', 'Дом', '', '', null);
    payments_split($id, 300, '2026-01-31', 3);
    pn_eq(pn_db()->query("select due_date from payments where deal_id = $id order by due_date")->fetchAll(PDO::FETCH_COLUMN), ['2026-01-31', '2026-02-28', '2026-03-31']);
});
pn_t('оплачено: отметка и снятие, запись в журнале', function () {
    [$a] = pn_deal_fixture();
    $id = deal_create($a, 'dom', 'Дом', '', '', null);
    payments_split($id, 300, '2026-12-15', 1);
    $p = (int) pn_db()->query("select id from payments where deal_id = $id")->fetchColumn();
    payment_mark_paid($p, true, 1, 1_000_000);
    pn_eq(pn_db()->query("select status from payments where id = $p")->fetchColumn(), 'paid');
    pn_ok(pn_db()->query("select paid_at from payments where id = $p")->fetchColumn() !== null, 'дата оплаты');
    payment_mark_paid($p, false, 1, 1_000_000);
    pn_eq(pn_db()->query("select status || coalesce(paid_at, '-') from payments where id = $p")->fetchColumn(), 'plan-');
    pn_eq((int) pn_db()->query("select count(*) from audit where action = 'payment'")->fetchColumn(), 2);
});
pn_t('прогресс: 2 из 6, текущий «Договор»', function () {
    [$a] = pn_deal_fixture();
    $id = deal_create($a, 'remont', 'Ремонт', '', '', null);
    $st = deal_get($id)['stages'];
    $rows = array_map(fn($s, $i) => ['id' => $s['id'], 'title' => $s['title'], 'status' => $i < 2 ? 'done' : 'plan', 'date_plan' => '', 'date_done' => $i < 2 ? '2026-12-01' : ''], $st, array_keys($st));
    deal_stage_save($id, $rows);
    pn_eq(deal_progress(deal_get($id)), ['done' => 2, 'total' => 6, 'current' => 'Договор']);
});
pn_t('админка: менеджер создаёт сделку POST с CSRF; этапы из шаблона', function () {
    [$a] = pn_deal_fixture();
    pn_as_manager();
    pn_eq(pn_route('GET', '/admin/clients')[0], 200);
    pn_ok(str_contains(pn_route('GET', "/admin/clients/$a")[2], '+7 (912) 345-67-89'), 'карточка клиента');
    $r = pn_route('POST', '/admin/deals', ['do' => 'create', 'client_id' => $a, 'kind' => 'dom', 'title' => 'Дом «Южный Урал 140»', 'object_ref' => '', 'address' => '', '_csrf' => csrf_token()]);
    pn_eq($r[0], 302);
    $id = (int) pn_db()->query('select max(id) from deals')->fetchColumn();
    pn_eq($r[1]['Location'], "/admin/deals/$id");
    pn_eq(count(deal_get($id)['stages']), 6);
    pn_eq(pn_route('GET', "/admin/deals/$id")[0], 200);
    $r = pn_route('POST', "/admin/deals/$id", ['do' => 'upload', 'kind' => 'act', 'title' => 'Акт: фундамент', 'is_act' => '1', '_csrf' => csrf_token()], ['file' => pn_upload('Акт.pdf', PN_PDF)]);
    pn_eq($r[0], 302); pn_eq((int) pn_db()->query("select count(*) from deal_files where deal_id = $id and act_state = 'pending'")->fetchColumn(), 1, 'акт загружен');
    $_SESSION = [];
});
pn_t('кабинет: подтверждение акта через API с X-CSRF → ok, менеджерам Telegram', function () {
    [$a] = pn_deal_fixture();
    pn_setting_set('tg_token', 'T'); pn_setting_set('tg_chat_id', '-100');
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = [$u, $b]; return [200, '{"ok":true}']; };
    $id = deal_create($a, 'remont', 'Ремонт', '', '', null);
    $act = deal_file_add($id, pn_upload('Акт.pdf', PN_PDF), 'act', 'Акт: черновые работы', null, true, 1);
    pn_as_client($a);
    pn_eq(pn_route('POST', "/api/me/acts/{$act['id']}/confirm", [])[0], 403, 'без X-CSRF');
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    $j = json_decode(pn_route('POST', "/api/me/acts/{$act['id']}/confirm", [])[2], true);
    pn_eq($j['ok'], true);
    pn_ok(str_contains(end($GLOBALS['PN_HTTP_LOG'])[1], 'подтвердил'), 'менеджерам — в Telegram');
    pn_eq(json_decode(pn_route('POST', "/api/me/acts/{$act['id']}/confirm", [])[2], true)['error'], 'already');
    pn_ok(str_contains(pn_route('GET', '/kabinet/')[2], 'Ремонт'), 'главная: блок сделки');
    unset($_SERVER['HTTP_X_CSRF'], $GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_LOG']);
});
