<?php
// Админка: маршруты /admin/*. Разделы добавляются в pn_admin_sections() (задачи 11 и 13).
function pn_admin_page(string $title, string $tpl, array $vars = []): array {
    $u = Auth::user();
    return pn_html_response(200, pn_render('admin/layout', ['title' => $title, 'user' => $u, 'active' => $vars['active'] ?? '',
        'flash' => pn_flash(), 'content' => pn_render($tpl, $vars + ['user' => $u])]));
}
function pn_flash(?string $msg = null): ?string {
    pn_session();
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}
function pn_plural(int $n, string $one, string $few, string $many): string { $m = $n % 10; $h = $n % 100; return $m === 1 && $h !== 11 ? $one : ($m >= 2 && $m <= 4 && ($h < 12 || $h > 14) ? $few : $many); }
function pn_ini_mb(string $k): int { return (int) round(pn_bytes((string) ini_get($k)) / 1048576); }
function pn_redirect(string $to, ?string $flash = null): array { if ($flash) pn_flash($flash); return [302, ['Location' => $to], '']; }

// Разделы: путь → [заголовок, роль, обработчик(method, rest, post, files, user)]
function pn_admin_sections(): array {
    $s = ['overview' => ['Обзор', 'manager', 'pn_admin_overview'], 'leads' => ['Заявки', 'manager', 'pn_admin_leads']];
    $s['selections'] = ['Подборки', 'manager', 'pn_admin_selections'];             // подборки от менеджера по ссылке (app/selections.php)
    $s['clients'] = ['Клиенты', 'manager', 'pn_admin_clients'];                  // личный кабинет: клиенты и их сделки
    $s['chat'] = ['Сообщения', 'manager', 'pn_admin_chat'];                        // чат клиентов кабинета с менеджерами (app/chat.php)
    $s['deals'] = ['Сделки', 'manager', 'pn_admin_deals'];
    foreach (['apartments', 'complexes', 'progress', 'developers', 'houses', 'reviews', 'articles', 'districts'] as $e)
        $s[$e] = [pn_entities()[$e]['title'], 'manager', fn($m, $sub, $p, $f, $u) => pn_crud($e, $m, $sub, $p, $f, $u)];
    $s['feeds'] = ['Выгрузки', 'admin', fn($m, $sub, $p, $f, $u) => pn_crud('feeds', $m, $sub, $p, $f, $u)];
    $s['password'] = ['Пароль и вход', 'manager', 'pn_admin_password'];
    $s['settings'] = ['Настройки', 'admin', 'pn_admin_settings'];
    $s['users'] = ['Менеджеры', 'admin', 'pn_admin_users'];
    foreach ($GLOBALS['PN_ADMIN_SECTIONS'] ?? [] as $k => $v) $s[$k] = $v;
    return $s;
}

function pn_admin_route(string $method, string $path, array $post = [], array $files = []): array {
    $rest = trim(substr($path, strlen('/admin')), '/');
    if ($method === 'POST' && !$post && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)   // PHP выбросил тело целиком: больше post_max_size
        throw new PnHttp(413, [], 'Файлы слишком большие для сервера: за один раз можно отправить до ' . pn_ini_mb('post_max_size')
            . ' МБ. Загрузите фото по несколько штук.');
    if ($method === 'POST') csrf_check($post);
    if ($rest === 'login') {
        if ($method === 'POST') {
            $ok = isset($post['code']) ? Auth::loginCode((string) $post['code']) : Auth::login((string) ($post['login'] ?? ''), (string) ($post['password'] ?? ''));
            if ($ok) { deliver_pending_safe(); return pn_redirect('/admin/'); }
            return pn_html_response(200, pn_render('admin/login', ['error' => Auth::lastError(), 'login' => $post['login'] ?? '', 'code' => Auth::needCode()]));
        }
        if (isset($_GET['again'])) { pn_session(); unset($_SESSION['pre']); }       // «Ввести логин и пароль заново» со второго шага
        return pn_html_response(200, pn_render('admin/login', ['error' => '', 'login' => '', 'code' => Auth::needCode()]));
    }
    if ($rest === 'logout') { if ($method !== 'POST') return pn_redirect('/admin/'); Auth::logout(); return pn_redirect('/admin/login'); }
    $u = Auth::require();
    if ($rest === '') return isset(pn_admin_sections()['leads']) ? pn_redirect('/admin/leads') : pn_admin_page('Админка', 'admin/home', ['active' => '']);
    [$sec, $sub] = array_pad(explode('/', $rest, 2), 2, '');
    $secs = pn_admin_sections();
    if (!isset($secs[$sec])) throw new PnHttp(404, [], 'Нет такого раздела');
    [$title, $role, $fn] = $secs[$sec];
    Auth::require($role);
    return $fn($method, $sub, $post, $files, $u);
}
// Повторная доставка заявок при входе менеджера (задача 13); до неё — ничего.
function deliver_pending_safe(): void { if (function_exists('deliver_pending')) { try { deliver_pending(20, 3.0); } catch (Throwable $e) {} } }   // вход не ждёт дольше ~3 с

function pn_admin_password(string $method, string $sub, array $post, array $files, array $u): array {
    $err = '';
    if ($method === 'POST') {
        $st = pn_db()->prepare('select password_hash from users where id = ?'); $st->execute([(int) $u['id']]);
        $new = (string) ($post['new'] ?? '');
        if (!password_verify((string) ($post['old'] ?? ''), (string) pn_val($st))) $err = 'Текущий пароль указан неверно';
        elseif ($new !== (string) ($post['new2'] ?? '')) $err = 'Новые пароли не совпадают';
        elseif ($p = pn_password_problem($new, (string) $u['login'])) $err = $p;
        else {
            $h = password_hash($new, PASSWORD_DEFAULT);
            pn_db()->prepare('update users set password_hash = ? where id = ?')->execute([$h, (int) $u['id']]);
            if (PHP_SAPI !== 'cli') session_regenerate_id(true);
            $_SESSION['pw'] = Auth::pwMark($h, pn_user_totp((int) $u['id']));   // эта сессия остаётся, остальные сессии этого пользователя — выход
            $_SESSION['weak'] = false; audit('change_password', 'users', (int) $u['id']);
            return pn_redirect('/admin/', 'Пароль изменён');
        }
    }
    $qr = null;
    if ($method === 'POST' && in_array($post['do'] ?? '', ['totp_start', 'totp_on', 'totp_off'], true)) {   // код из приложения (app/totp.php)
        $do = $post['do']; $err = '';
        if ($do === 'totp_start') $_SESSION['totp_new'] = pn_totp_secret();
        elseif ($do === 'totp_on' && !empty($_SESSION['totp_new'])) {
            $sec = (string) $_SESSION['totp_new']; $step = pn_totp_match($sec, (string) ($post['code'] ?? ''), pn_now());
            if ($step === null) $err = 'Код не подошёл. Проверьте время на телефоне и введите свежий код';
            else {
                pn_db()->prepare('update users set totp_secret = ?, totp_last = ? where id = ?')->execute([$sec, $step, (int) $u['id']]);
                unset($_SESSION['totp_new']); pn_admin_totp_mark((int) $u['id']); audit('totp_on', 'users', (int) $u['id']);
                return pn_redirect('/admin/password', 'Код из приложения включён: при входе после пароля спросим код. Остальные ваши входы завершены');
            }
        } elseif ($do === 'totp_off') {
            if (!pn_totp_use((int) $u['id'], (string) ($post['code'] ?? ''))) $err = 'Код не подошёл';
            else {
                pn_db()->prepare('update users set totp_secret = null, totp_last = 0 where id = ?')->execute([(int) $u['id']]);
                pn_admin_totp_mark((int) $u['id']); audit('totp_off', 'users', (int) $u['id']);
                return pn_redirect('/admin/password', 'Код из приложения выключен');
            }
        }
        if (!empty($_SESSION['totp_new']) && $do !== 'totp_off') {
            $uri = pn_totp_uri((string) $u['login'], (string) $_SESSION['totp_new']);
            $qr = ['svg' => pn_qr_svg($uri), 'key' => trim(chunk_split((string) $_SESSION['totp_new'], 4, ' ')), 'uri' => $uri];
        }
    }
    return pn_admin_page('Пароль и вход', 'admin/password', ['active' => 'password', 'error' => $err, 'totp' => pn_user_totp((int) $u['id']) !== '', 'qr' => $qr]);
}
function pn_user_totp(int $id): string { $st = pn_db()->prepare('select totp_secret from users where id = ?'); $st->execute([$id]); return (string) $st->fetchColumn(); }
// Отпечаток этой сессии — по новому секрету: она остаётся, остальные сессии пользователя выходят.
function pn_admin_totp_mark(int $id): void {
    $st = pn_db()->prepare('select password_hash, totp_secret from users where id = ?'); $st->execute([$id]); $r = $st->fetch(); $st->closeCursor();
    $_SESSION['pw'] = Auth::pwMark((string) $r['password_hash'], (string) $r['totp_secret']);
}

function pn_admin_users(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db();
    if ($method === 'POST' && ($post['do'] ?? '') === 'add') {
        $login = trim((string) ($post['login'] ?? '')); $role = in_array($post['role'] ?? '', ['admin', 'manager'], true) ? $post['role'] : 'manager';
        if (!preg_match('/^[\p{L}0-9._-]{3,40}$/u', $login)) return pn_redirect('/admin/users', 'Логин: 3–40 символов, буквы, цифры, точка, дефис');
        $pass = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'kx'), '=');
        try { $db->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute([$login, password_hash($pass, PASSWORD_DEFAULT), $role]); }
        catch (PDOException $e) { return pn_redirect('/admin/users', 'Такой логин уже есть'); }
        audit('create', 'users', (int) $db->lastInsertId(), ['login' => $login, 'role' => $role]);
        return pn_redirect('/admin/users', "Менеджер $login добавлен. Пароль: $pass — передайте лично, он показывается один раз");
    }
    if ($method === 'POST' && ($post['do'] ?? '') === 'reset') {
        $id = (int) ($post['id'] ?? 0); $pass = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'kx'), '=');
        $db->prepare('update users set password_hash = ? where id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        audit('reset_password', 'users', $id);
        return pn_redirect('/admin/users', "Новый пароль: $pass — передайте лично, он показывается один раз");
    }
    if ($method === 'POST' && ($post['do'] ?? '') === 'totp_reset') {             // потерял телефон с приложением — вход снова по паролю
        $id = (int) ($post['id'] ?? 0);
        $db->prepare('update users set totp_secret = null, totp_last = 0 where id = ?')->execute([$id]); audit('totp_reset', 'users', $id);
        if ($id === (int) $u['id']) pn_admin_totp_mark($id);
        return pn_redirect('/admin/users', 'Код из приложения сброшен: вход по паролю, включить снова — в «Пароль и вход»');
    }
    if ($method === 'POST' && ($post['do'] ?? '') === 'delete') {
        $id = (int) ($post['id'] ?? 0);
        if ($id === (int) $u['id']) return pn_redirect('/admin/users', 'Нельзя удалить самого себя');
        $db->prepare('delete from users where id = ?')->execute([$id]); audit('delete', 'users', $id);
        return pn_redirect('/admin/users', 'Менеджер удалён');
    }
    return pn_admin_page('Менеджеры', 'admin/users', ['active' => 'users', 'rows' => $db->query("select id, login, role, created_at, coalesce(totp_secret, '') <> '' as totp from users order by id")->fetchAll()]);
}

// Заявки: первый экран админки — новые сверху, статус, заметка, фильтр, CSV, метка «не доставлена».
// Параметры списка заявок, которые сохраняют ссылки и формы (фильтр, «Мои», поиск, страница) — после «Сохранить» менеджер там же.
function pn_leads_keep(array $g, bool $page = true): array {
    $k = [];
    if (in_array($g['st'] ?? '', ['new', 'work', 'closed'], true)) $k['st'] = $g['st'];
    if (!empty($g['mine'])) $k['mine'] = '1';
    if (($q = trim((string) ($g['q'] ?? ''))) !== '') $k['q'] = mb_substr($q, 0, 100);
    if ($page && (int) ($g['p'] ?? 1) > 1) $k['p'] = (int) $g['p'];
    return $k;
}
function pn_leads_qs(array $g): string { return ($s = http_build_query(pn_leads_keep($g))) === '' ? '' : '?' . $s; }

function pn_admin_leads(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db();
    if ($sub === 'csv') {
        $rows = $db->query('select id, created_at, kind, want, budget, area, name, phone, object_ref, slot, status, note, source from leads order by id desc')->fetchAll();
        $f = fopen('php://temp', 'w+'); fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['№', 'Дата (UTC)', 'Тип', 'Что ищет', 'Бюджет', 'Площадь/комнаты', 'Имя', 'Телефон', 'Объект', 'Время просмотра', 'Статус', 'Заметка', 'Источник'], ';', '"', '');   // escape '' — по RFC 4180 (PHP 8.4)
        $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !preg_match('/^\+7\d{10}$/', $v) ? "'" . $v : $v;   // формулы Excel
        foreach ($rows as $r) { $r['kind'] = lead_kind_ru($r['kind']); fputcsv($f, array_map($safe, array_values($r)), ';', '"', ''); }
        rewind($f); $csv = stream_get_contents($f); fclose($f);
        audit('export', 'leads', null, ['rows' => count($rows)]);
        return [200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="zayavki-' . date('Y-m-d') . '.csv"'], $csv];
    }
    if ($method === 'POST' && ctype_digit($sub) && ($post['do'] ?? '') === 'viewing') {        // точное время просмотра → клиенту в кабинет
        $ok = viewing_confirm((int) $sub, (string) ($post['viewing_at'] ?? ''), (int) $u['id']);
        return pn_redirect('/admin/leads' . pn_leads_qs($_GET), $ok ? 'Время просмотра по заявке №' . (int) $sub . ' подтверждено' : 'Не получилось: укажите дату и время');
    }
    if ($method === 'POST' && ctype_digit($sub) && ($post['do'] ?? '') === 'status') {
        $st = in_array($post['status'] ?? '', ['new', 'work', 'closed'], true) ? $post['status'] : 'new';
        // ответственный: выбранный менеджер; «0» — снять; пусто и перевели «в работу» — тот, кто перевёл (если ещё никого нет)
        $cur = $db->prepare('select assigned_to, assigned_name from leads where id = ?'); $cur->execute([(int) $sub]); $was = $cur->fetch() ?: []; $cur->closeCursor();
        $raw = (string) ($post['assigned_to'] ?? '');
        $who = ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : ($raw === '0' ? null : ($was['assigned_to'] ?? null));
        if ($who === null && $raw === '' && $st === 'work' && empty($was['assigned_name'])) $who = (int) $u['id'];
        if ($who !== null) { $ok = $db->prepare('select 1 from users where id = ?'); $ok->execute([$who]); if (!$ok->fetchColumn()) $who = null; $ok->closeCursor(); }
        $db->prepare('update leads set status = ?, note = ?, assigned_to = ?, taken_at = case when ? = \'work\' and taken_at is null then ? else taken_at end where id = ?')
            ->execute([$st, mb_substr(trim((string) ($post['note'] ?? '')), 0, 1000), $who, $st, gmdate('Y-m-d H:i:s', pn_now()), (int) $sub]);   // taken_at — для воронки (app/funnel.php)
        audit('status', 'leads', (int) $sub, ['status' => $st]);
        return pn_redirect('/admin/leads' . pn_leads_qs($_GET), 'Заявка №' . (int) $sub . ' обновлена');
    }
    if ($method === 'POST' && ($post['do'] ?? '') === 'retry') { $n = deliver_pending(); return pn_redirect('/admin/leads', "Повторно доставлено: $n"); }
    $stf = in_array($_GET['st'] ?? '', ['new', 'work', 'closed'], true) ? $_GET['st'] : '';
    $mine = !empty($_GET['mine']);                                                    // «Мои» — где я ответственный
    $q = trim((string) ($_GET['q'] ?? ''));                                           // поиск: телефон в любом виде, имя, что ищет, заметка, объект
    $w = []; $args = [];
    if ($stf) { $w[] = 'l.status = ?'; $args[] = $stf; }
    if ($mine) { $w[] = 'l.assigned_to = ?' . ($stf ? '' : " and l.status <> 'closed'"); $args[] = (int) $u['id']; }   // как число на плитке «Мои в работе»
    if ($q !== '') {
        $d = pn_phone_q($q);                                                        // 8 900… / +7 900… / «8 (900) 111» → 900…
        $like = '%' . mb_strtolower($q) . '%';
        $w[] = '(' . implode(' or ', array_map(fn($c) => "pn_lower(coalesce($c, '')) like ?", ['l.name', 'l.want', 'l.note', 'l.object_ref'])) . (strlen($d) >= 3 ? ' or l.phone like ?' : '') . ')';
        array_push($args, $like, $like, $like, $like); if (strlen($d) >= 3) $args[] = "%$d%";
    }
    $sql = 'select l.*, u.login as assigned_login from leads l left join users u on u.id = l.assigned_to' . ($w ? ' where ' . implode(' and ', $w) : '');
    $pg = pn_admin_pager($db, $sql, $args, pn_leads_keep($_GET, false));            // по 100 (было — первые 500, остальные не найти)
    $st = $db->prepare($sql . ' order by (l.status = \'new\') desc, l.id desc' . $pg['limit']);
    $st->execute($args);
    $undel = (int) $db->query('select count(*) from leads where delivered_tg = 0 or delivered_mail = 0 or delivered_crm = 0')->fetchColumn();
    $myN = (int) $db->query('select count(*) from leads where assigned_to = ' . (int) $u['id'] . " and status <> 'closed'")->fetchColumn();
    $users = $db->query('select id, login from users order by login')->fetchAll();
    $counts = array_column($db->query('select status, count(*) n from leads group by status')->fetchAll(), 'n', 'status');
    $set = Repo::settingsAll();
    return pn_admin_page('Заявки', 'admin/leads', ['active' => 'leads', 'rows' => $st->fetchAll(), 'stf' => $stf, 'counts' => $counts, 'mine' => $mine, 'myN' => $myN, 'users' => $users,
        'q' => $q, 'pg' => $pg, 'undel' => $undel, 'qs' => pn_leads_qs($_GET),
        'deliv' => ['tg' => !empty($set['tg_token']) && !empty($set['tg_chat_id']), 'mail' => !empty($set['mail_to'])],
        'tgerr' => is_array($e = pn_setting_get('tg_last_error')) ? $e : null]);
}

// Обзор: сводка, заявки за 14 дней, чек-лист перед запуском, последние заявки, журнал действий.
function pn_admin_overview(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db(); $set = Repo::settingsAll();
    $tz = new DateTimeZone(date_default_timezone_get()); $days = [];
    for ($i = 13; $i >= 0; $i--) { $d = (new DateTime("-$i days", $tz))->format('Y-m-d'); $days[$d] = 0; }
    foreach ($db->query("select created_at from leads where created_at >= datetime('now', '-15 days')")->fetchAll(PDO::FETCH_COLUMN) as $c) {
        $d = (new DateTime($c, new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
        if (isset($days[$d])) $days[$d]++;
    }
    $n = fn(string $sql) => (int) $db->query($sql)->fetchColumn();
    $stats = [
        'new' => $n("select count(*) from leads where status = 'new'"), 'week' => array_sum(array_slice($days, -7)),
        'apt' => $n('select count(*) from apartments where published = 1'), 'apt_hidden' => $n('select count(*) from apartments where published = 0'),
        'houses' => $n('select count(*) from houses where published = 1'), 'reviews' => $n('select count(*) from reviews where published = 1'),
        'reviews_demo' => $n('select count(*) from reviews where published = 1 and is_demo = 1'),
    ];
    $me = $db->prepare('select password_hash from users where id = ?'); $me->execute([(int) $u['id']]); $hash = (string) $me->fetchColumn();
    $weak = password_verify('admin', $hash) || password_verify((string) $u['login'], $hash);   // пароль «admin» или равный логину
    $demoApts = $n('select count(*) from apartments where published = 1 and ' . PN_DEMO_APT_SQL);
    $check = [
        ['Заявки приходят в Telegram', !empty($set['tg_token']) && !empty($set['tg_chat_id']), 'Укажите токен бота и chat_id группы менеджеров', '/admin/settings'],
        ['Копия заявок на почту', !empty($set['mail_to']), 'Укажите почту для заявок', '/admin/settings'],
        ['Надёжный пароль у вас', !$weak, 'Пароль совпадает с логином или «admin» — смените его', '/admin/password'],
        ...($u['role'] === 'admin' ? [['Вход администратора с кодом из приложения', !empty($u['totp']), 'Включите в «Пароль и вход»: без телефона по одному паролю в админку не войти', '/admin/password']] : []),
        ['Реальные квартиры вместо демо', $demoApts === 0, "Демо-квартир на сайте: $demoApts — замените настоящими", '/admin/apartments'],
        ['Настоящие отзывы', empty($set['show_demo_reviews']) || $stats['reviews_demo'] === 0, 'Демо-отзывы показываются на сайте — выключите в настройках', '/admin/settings'],
        ['Снята пометка «демо-данные»', empty($set['demo_data']), 'В подвале сайта стоит пометка «демо-данные»', '/admin/settings'],
        ['Ставки ипотеки актуальны', !empty($set['rates_date']) && strtotime((string) $set['rates_date']) > time() - 30 * 86400,
            'Ставки' . (!empty($set['rates_date']) ? ' от ' . pn_rates_date_ru($set) : ' без даты') . ' — сверьте с банками и обновите в настройках', '/admin/settings'],
        ['Яндекс Метрика подключена', pn_metrika_id() !== '', 'Укажите номер счётчика в настройках («Аналитика»). Какие цели создать — docs/МЕТРИКА.md', '/admin/settings'],
        ['Политика ПДн проверена юристом', !empty($set['privacy_approved']), 'Черновик на странице политики — отдайте юристу (docs/ПОЛИТИКА_ПДН_черновик.md), затем отметьте в настройках', '/privacy/'],
        ...pn_admin_server_check($set, isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : null, time()),
        ...pn_admin_ip_check($_SERVER),
        ...pn_admin_errors_check(time()), ...pn_admin_alerts_check(), ...($u['role'] === 'admin' ? pn_admin_feeds_check() : []),
    ];
    $recent = $db->query('select * from leads order by id desc limit 5')->fetchAll();
    $log = $db->query('select a.*, u.login from audit a left join users u on u.id = a.user_id order by a.at desc, a.id desc limit 12')->fetchAll();
    $now = pn_now();                                                                // воронка за 7 и 30 дней (app/funnel.php)
    $funnel = ['7 дней' => pn_funnel($now - 7 * 86400, $now + 1), '30 дней' => pn_funnel($now - 30 * 86400, $now + 1)];
    return pn_admin_page('Обзор', 'admin/overview', ['active' => 'overview', 'days' => $days, 'stats' => $stats, 'check' => $check, 'recent' => $recent, 'log' => $log, 'funnel' => $funnel]);
}
