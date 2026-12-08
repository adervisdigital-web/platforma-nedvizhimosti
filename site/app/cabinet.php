<?php
// Личный кабинет клиента: страницы /kabinet/* собирает сервер, действия — JSON /api/me/*.
// Вход — client_login.php, сессии и CSRF — client_auth.php. Заголовки безопасности кабинета — security.php.

// +79655002918 → «+7 965 •••-••-18»: полный номер на страницах кабинета не показываем.
function pn_kb_phone_mask(string $phone): string {
    return preg_match('~^\+7\d{10}$~', $phone) ? '+7 ' . substr($phone, 2, 3) . ' •••-••-' . substr($phone, -2) : $phone;
}
function pn_me_json(int $code, array $v): array { return [$code, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]; }

// Ссылка на кабинет в шаблонах сайта: на рабочем сайте — настоящий кабинет, в витрине (демо) — демо-страница.
function pn_cab_href(): string {                     // гость — сразу на вход, вошедший — в кабинет (метка pn_in, без запроса к базе)
    if (pn_config()['demo']) return 'kabinet.html';
    return ($_COOKIE[ClientAuth::MARK] ?? '') === '1' ? 'kabinet/' : 'kabinet/vhod/';
}
// Подпись кнопки в шапке сайта: до входа — «Войти», после — «Кабинет» (метка входа pn_in ставится при входе; в витрине — всегда «Кабинет»).
function pn_cab_label(): string { return pn_config()['demo'] || ($_COOKIE[ClientAuth::MARK] ?? '') === '1' ? 'Кабинет' : 'Войти'; }

// Куда вернуть после входа: только внутрь кабинета.
function pn_kb_next(string $query): string {
    parse_str($query, $q);
    $n = (string) ($q['next'] ?? '');
    return preg_match('~^/kabinet/[a-z0-9/_-]*$~', $n) ? $n : '/kabinet/';
}

function pn_kb_login_messages(): array {
    $tel = (string) (Repo::settingsAll()['phone'] ?? '+7 965 500-29-18');
    return [
        'phone' => 'Проверьте номер: нужен российский номер, 10 цифр после +7',
        'consent' => 'Отметьте согласие на обработку персональных данных',
        'bot' => "Вход через Telegram сейчас недоступен. Позвоните менеджеру: $tel — он продиктует код",
        'rate' => "Слишком много попыток. Попробуйте через час или позвоните менеджеру: $tel",
        'code' => 'Код не подошёл: проверьте цифры или запросите новый — код действует 10 минут',
        'expired' => 'Код устарел — запросите новый',
        'attempts' => 'Слишком много неверных попыток — запросите новый код',
    ];
}
function pn_me_login_result(array $r): array {
    if ($r['ok'] ?? false) return pn_me_json(200, $r);
    $e = (string) ($r['error'] ?? 'error');
    return pn_me_json($e === 'rate' ? 429 : 400, ['ok' => false, 'error' => $e, 'message' => pn_kb_login_messages()[$e] ?? 'Не получилось — попробуйте ещё раз']);
}

// JSON API кабинета. $path — после /api/me/; $csrf — заголовок X-CSRF.
function pn_api_me(string $path, string $method, array $post, ?string $csrf): array {
    $path = trim($path, '/');
    parse_str((string) ($GLOBALS['PN_QUERY'] ?? ''), $q);
    $now = pn_now();
    if (str_starts_with($path, 'login/')) {                                   // вход — до сессии
        if ($path === 'login/status' && $method === 'GET') return pn_me_json(200, login_status((string) ($q['t'] ?? ''), $now));
        if ($method !== 'POST') return pn_me_json(405, ['ok' => false, 'error' => 'method']);
        // заголовок X-CSRF (на странице входа — пустой) ставит только наш скрипт: форма с чужого сайта его не пошлёт — «вход в чужой кабинет» не выйдет
        if ($csrf === null) return pn_me_json(403, ['ok' => false, 'error' => 'csrf']);
        $phone = (string) ($post['phone'] ?? ''); $consent = !empty($post['consent']); $ip = pn_ip();
        return match ($path) {
            'login/start' => pn_me_login_result(login_start($phone, $consent, $ip, $now)),
            'login/send-code' => pn_me_login_result(login_send_code($phone, $ip, $now)),
            'login/code' => pn_me_login_result(login_check_code($phone, (string) ($post['code'] ?? ''), $consent, $ip, $now)),
            default => pn_me_json(404, ['ok' => false, 'error' => 'not_found']),
        };
    }
    $c = ClientAuth::current();
    if (!$c) return pn_me_json(401, ['ok' => false, 'error' => 'auth']);
    if ($method === 'POST' && !ClientAuth::checkCsrf($csrf)) return pn_me_json(403, ['ok' => false, 'error' => 'csrf']);
    $r = pn_api_me_client($path, $method, $post, $q, $c, $now);
    return $r ?? pn_me_json(404, ['ok' => false, 'error' => 'not_found']);
}
// Действия вошедшего клиента. null — нет такого действия.
function pn_api_me_client(string $path, string $method, array $post, array $q, array $c, int $now): ?array {
    $cid = (int) $c['id'];
    if ($path === 'me' && $method === 'GET')                                   // phone — для подстановки в заявку на сайте (ответ не кэшируется)
        return pn_me_json(200, ['ok' => true, 'id' => $cid, 'name' => (string) ($c['name'] ?? ''), 'phone' => pn_kb_phone_fmt($c['phone']),
            'phone_masked' => pn_kb_phone_mask($c['phone']), 'csrf' => ClientAuth::csrf()]);
    if ($path === 'logout' && $method === 'POST') { ClientAuth::logout(!empty($post['all'])); return pn_me_json(200, ['ok' => true]); }
    if ($path === 'favorites' && $method === 'GET') return pn_me_json(200, ['ok' => true, 'ids' => fav_list($cid), 'houses' => fav_houses($cid)]);
    if ($path === 'favorites' && $method === 'POST') {                       // квартира — id, проект дома — house (адрес проекта)
        if (isset($post['house'])) return pn_me_json(200, ['ok' => true, 'houses' => fav_house_toggle($cid, is_string($post['house']) ? $post['house'] : '', !empty($post['on']))]);
        return pn_me_json(200, ['ok' => true, 'ids' => fav_toggle($cid, (int) ($post['id'] ?? 0), !empty($post['on']))]);
    }
    if ($path === 'favorites/merge' && $method === 'POST') return pn_me_json(200, ['ok' => true, 'ids' => fav_merge($cid, (array) ($post['ids'] ?? [])),
        'houses' => fav_house_merge($cid, (array) ($post['houses'] ?? []))]);
    if ($path === 'chat' && $method === 'GET') {                              // чат с менеджером (app/chat.php): опрос со страницы, after — только новые
        $items = chat_list($cid, max(0, (int) ($q['after'] ?? 0)));
        if (array_filter($items, fn($m) => $m['author'] === 'manager')) chat_read_client($cid, $now);
        return pn_me_json(200, ['ok' => true, 'items' => array_map('chat_item', $items)]);
    }
    if ($path === 'chat' && $method === 'POST') {
        $r = chat_client_send($cid, is_string($post['text'] ?? null) ? $post['text'] : '', $now);
        return pn_me_json($r['ok'] ? 200 : ($r['error'] === 'rate' ? 429 : 400), $r);
    }
    if ($path === 'searches' && $method === 'GET') return pn_me_json(200, ['ok' => true, 'items' => search_list($cid)]);   // поиск с оповещениями (app/searches.php)
    if ($path === 'searches' && $method === 'POST') {
        $str = fn($k) => is_string($post[$k] ?? null) ? $post[$k] : '';
        $r = search_save($cid, $str('path'), $str('query'), $now);
        return pn_me_json($r['ok'] ? 200 : ($r['error'] === 'limit' ? 409 : 400), $r);
    }
    if ($method === 'POST' && preg_match('~^searches/(\d+)/delete$~', $path, $m))
        return search_delete($cid, (int) $m[1]) ? pn_me_json(200, ['ok' => true]) : pn_me_json(404, ['ok' => false, 'error' => 'not_found']);
    if ($path === 'viewings' && $method === 'GET') return pn_me_json(200, ['ok' => true, 'items' => array_map('pn_kb_viewing_item', client_leads($cid))]);
    if ($path === 'notifications' && $method === 'GET')                       // лента; сервис-воркер берёт последнее непрочитанное
        return pn_me_json(200, ['ok' => true, 'unread' => notify_unread($cid), 'items' => array_map(fn($n) => ['id' => (int) $n['id'], 'kind' => $n['kind'],
            'title' => $n['title'], 'body' => (string) $n['body'], 'link' => (string) $n['link'], 'created_at' => $n['created_at'], 'read' => $n['read_at'] !== null],
            notify_list($cid, !empty($q['unread']), (int) ($q['limit'] ?? 50)))]);
    if ($path === 'push/subscribe' && $method === 'POST')                     // Web Push: адрес подписки этого браузера
        return push_subscribe($cid, (string) ($post['endpoint'] ?? ''), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))
            ? pn_me_json(200, ['ok' => true]) : pn_me_json(422, ['ok' => false, 'error' => 'endpoint', 'message' => 'Этот браузер не поддерживается — уведомления придут в Telegram']);
    if ($path === 'devices' && $method === 'POST') {                          // приложение для iPhone: токен APNs этого телефона
        $r = device_register($cid, (string) ($post['platform'] ?? ''), (string) ($post['token'] ?? ''));
        return $r === 'ok' ? pn_me_json(200, ['ok' => true]) : pn_me_json($r === 'taken' ? 409 : 422, ['ok' => false, 'error' => $r]);
    }
    if ($path === 'devices/remove' && $method === 'POST') { device_remove($cid, (string) ($post['token'] ?? '')); return pn_me_json(200, ['ok' => true]); }
    if ($path === 'push/unsubscribe' && $method === 'POST') { push_unsubscribe($cid, (string) ($post['endpoint'] ?? '')); return pn_me_json(200, ['ok' => true]); }
    if ($path === 'notifications/read' && $method === 'POST') { notify_read($cid, isset($post['id']) ? (int) $post['id'] : null); return pn_me_json(200, ['ok' => true]); }
    if ($path === 'profile' && $method === 'POST') return pn_me_json(200, ['ok' => true] + client_profile_save($cid, $post));
    if ($path === 'tg/link' && $method === 'POST') {                           // подключить Telegram из профиля — та же ссылка на бота, что при входе
        $r = login_start((string) $c['phone'], true, pn_ip(), $now);
        return !empty($r['ok']) ? pn_me_json(200, ['ok' => true, 'link' => $r['link']]) : pn_me_login_result($r);
    }
    if ($path === 'account/delete' && $method === 'POST') {
        $r = ClientAuth::delete($cid, $now);
        return pn_me_json(200, ['ok' => true, 'result' => $r, 'message' => $r === 'deleted' ? 'Аккаунт удалён.'
            : 'У вас действующая сделка — договор и документы по ней мы храним, поэтому сразу удалить аккаунт нельзя. Мы передали просьбу менеджеру: он позвонит и всё оформит.']);
    }
    if ($method === 'POST' && preg_match('~^acts/(\d+)/confirm$~', $path, $m)) {
        $r = act_confirm((int) $m[1], $cid, pn_ip(), $now);
        return $r === 'ok' ? pn_me_json(200, ['ok' => true]) : pn_me_json($r === 'already' ? 409 : 404, ['ok' => false, 'error' => $r,
            'message' => $r === 'already' ? 'Акт уже подтверждён' : 'Акт не найден']);
    }
    if ($method === 'POST' && preg_match('~^deals/(\d+)/review$~', $path, $m)) {
        $r = deal_review_save($cid, (int) $m[1], $post, $now);
        return pn_me_json($r['ok'] ? 200 : ($r['error'] === 'not_found' ? 404 : ($r['error'] === 'already' ? 409 : 400)), $r);
    }
    if ($method === 'POST' && preg_match('~^viewings/(\d+)/cancel$~', $path, $m))
        return viewing_cancel($cid, (int) $m[1], $now) ? pn_me_json(200, ['ok' => true]) : pn_me_json(404, ['ok' => false, 'error' => 'not_found']);
    if ($method === 'POST' && preg_match('~^viewings/(\d+)/move$~', $path, $m)) {
        $r = viewing_move($cid, (int) $m[1], is_string($post['slot'] ?? null) ? $post['slot'] : '');
        $msg = ['bad_slot' => 'Выберите, когда удобнее', 'often' => 'Вы уже просили перенести — менеджер скоро позвонит', 'not_found' => 'Запись не найдена'];
        return $r === 'ok' ? pn_me_json(200, ['ok' => true])
            : pn_me_json($r === 'not_found' ? 404 : ($r === 'often' ? 429 : 400), ['ok' => false, 'error' => $r, 'message' => $msg[$r] ?? 'Не получилось']);
    }
    return null;
}
// Телефон клиента для админки: удалённый аккаунт хранит служебный «deleted:<id>» — показываем словами.
function pn_client_phone(string $phone): string { return str_starts_with($phone, 'deleted:') ? 'Аккаунт удалён' : phone_pretty($phone); }
function pn_kb_phone_fmt(string $phone): string {   // +79123456789 → «+7 (912) 345-67-89»
    return preg_match('~^\+7(\d{3})(\d{3})(\d{2})(\d{2})$~', $phone, $m) ? "+7 ($m[1]) $m[2]-$m[3]-$m[4]" : $phone;
}

// Страница кабинета: шаблон kabinet/<tpl> внутри kabinet/layout.
function pn_kb_page(string $tpl, string $title, string $tab, array $vars, ?array $client, int $code = 200): array {
    $s = Repo::settingsAll();
    $body = pn_render('kabinet/' . $tpl, $vars + ['client' => $client, 's' => $s]);
    $html = pn_render('kabinet/layout', ['title' => $title, 'tab' => $tab, 'body' => $body, 'client' => $client, 's' => $s,
        'csrf' => $client ? ClientAuth::csrf() : '', 'masked' => $client ? pn_kb_phone_mask($client['phone']) : '',
        'deals' => $deals = $client ? count(deals_for_client((int) $client['id'])) : 0, 'hasDeal' => $deals > 0,   // вкладка «Сделка» — когда есть договор
        'unread' => $client ? notify_unread((int) $client['id']) : 0, 'chatUnread' => $client ? chat_unread_client((int) $client['id']) : 0,
        'vapid' => $client ? (push_keys()['public'] ?? '') : '']);              // публичный ключ для кнопки «Включить уведомления»
    return [$code, ['Content-Type' => 'text/html; charset=utf-8', 'X-PN-Who' => $client ? 'client' : 'guest'], $html];   // сервис-воркер: ответ гостю стирает личные копии
}

// Разделы кабинета: путь → [шаблон, заголовок, вкладка, функция данных]. Задачи плана дополняют список.
function pn_kb_pages(): array {
    return [
        '/kabinet/' => ['home', 'Личный кабинет', 'home', 'pn_kb_home_vars'],
        '/kabinet/izbrannoe/' => ['izbrannoe', 'Избранное', 'fav', 'pn_kb_fav_vars'],
        '/kabinet/zapisi/' => ['zapisi', 'Записи и заявки', 'zap', 'pn_kb_zap_vars'],
        '/kabinet/uvedomleniya/' => ['uvedomleniya', 'Уведомления', '', 'pn_kb_notes_vars'],
        '/kabinet/chat/' => ['chat', 'Чат с менеджером', 'chat', 'pn_kb_chat_vars'],
        '/kabinet/profil/' => ['profil', 'Профиль', 'prof', 'pn_kb_profile_vars'],
    ];
}
function pn_kb_chat_vars(array $c): array {                                    // открыл чат — ответы и уведомления о них прочитаны
    chat_read_client((int) $c['id'], pn_now());
    return ['items' => array_map('chat_item', chat_list((int) $c['id']))];
}
function pn_kb_profile_vars(array $c): array { return ['tgBot' => login_bot() !== null]; }   // «Подключить Telegram» — только если бот настроен
// Лента: показываем, какие были непрочитанными, и отмечаем все прочитанными.
function pn_kb_notes_vars(array $c): array {
    $items = notify_list((int) $c['id'], false, 100);
    notify_read((int) $c['id'], null);
    return ['items' => $items];
}
function pn_kb_home_vars(array $c): array {
    $next = null;                                                               // ближайшая действующая запись на просмотр
    foreach (array_map('pn_kb_viewing_item', client_leads((int) $c['id'])) as $v)
        if ($v['kind'] === 'viewing' && in_array($v['state'], ['requested', 'confirmed'], true)) { $next = $v; break; }
    $deals = deals_for_client((int) $c['id']);
    $deal = $deals ? deal_get((int) $deals[0]['id'], (int) $c['id']) : null;
    $progress = $deal ? deal_progress($deal) : null;
    return ['notes' => notify_list((int) $c['id'], false, $deal ? 5 : 3), 'next' => $next, 'deal' => $deal, 'progress' => $progress,
        'stats' => $deal ? pn_kb_deal_stats($deal) : [],
        'viewingHtml' => $next ? pn_render('kabinet/_viewing', ['v' => $next]) : '',
        'dealHtml' => $deal ? pn_render('kabinet/_deal', ['d' => $deal, 'progress' => $progress, 'more' => count($deals) - 1]) : ''];
}
// Табло сделки (главная кабинета и страница сделки): [подпись, число, пояснение, выделить].
function pn_kb_deal_stats(array $d): array {
    $out = [];
    $next = pn_kb_next_payment($d);
    $sum = (int) array_sum(array_column($d['payments'], 'amount'));
    $paid = (int) array_sum(array_map(fn($p) => $p['status'] === 'paid' ? (int) $p['amount'] : 0, $d['payments']));
    if ($next) $out[] = ['Следующий платёж', pn_kb_money((int) $next['amount']), 'до ' . pn_kb_day((string) $next['due_date']), false];
    elseif ($sum > 0) $out[] = ['Платежи', 'Оплачено', 'все платежи по графику', false];
    if ($sum > 0) $out[] = ['Оплачено', (int) floor($paid * 100 / $sum) . ' %', pn_kb_money($paid) . ' из ' . pn_kb_money($sum), false];
    $acts = count(array_filter($d['files'], fn($f) => $f['act_state'] === 'pending'));
    $docs = count($d['files']) - $acts;
    if ($acts) $out[] = ['Ждут вашего подтверждения', (string) $acts, pn_plural($acts, 'акт', 'акта', 'актов'), true];
    $out[] = ['Документы', (string) $docs, $docs ? 'договор, сметы и акты' : 'появятся после загрузки', false];
    return $out;
}
// Фото объекта заявки (квартира или проект дома) — для карточек «Записи» и «Ближайший просмотр»; нет — ''.
function pn_kb_obj_photo(string $ref): string {
    static $apt = null;                                                         // каталог читаем один раз на запрос (в выгрузке — тысячи квартир)
    if (preg_match('~^kvartiry/([a-z0-9-]+)/?$~', $ref, $m)) {
        if ($apt === null) { $apt = []; foreach (Repo::apartments(false) as $a) $apt[$a['slug']] = (string) ($a['photos'][0] ?? ''); }
        return $apt[$m[1]] ?? '';
    }
    if (preg_match('~^doma/([a-z0-9-]+)/?$~', $ref, $m))
        foreach (Repo::houses() as $h) if (($h['slug'] ?? '') === $m[1]) return (string) ($h['ph'][0] ?? '');
    return '';
}
// Ближайший неоплаченный платёж сделки (или null).
function pn_kb_next_payment(array $d): ?array {
    foreach ($d['payments'] as $p) if ($p['status'] !== 'paid') return $p;
    return null;
}
function pn_kb_money(int $n): string { return number_format($n, 0, ',', ' ') . ' ₽'; }
// «2026-12-15» → «15 декабря 2026».
function pn_kb_day(string $ymd): string {
    $d = DateTime::createFromFormat('Y-m-d', substr($ymd, 0, 10));
    if (!$d) return $ymd;
    $mon = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'][(int) $d->format('n') - 1];
    return $d->format('j') . " $mon " . $d->format('Y');
}
function pn_kb_fav_vars(array $c): array {
    $ids = fav_list((int) $c['id']); $by = [];
    foreach (Repo::apartments() as $a) $by[$a['id']] = $a;
    return ['items' => array_values(array_filter(array_map(fn($id) => $by[$id] ?? null, $ids))), 'houses' => fav_house_items(fav_houses((int) $c['id'])),
        'searches' => search_list((int) $c['id'], true),
        'selections' => sel_for_client((int) $c['id'], (string) $c['phone'])];
}
// ---- Гость в приложении: «Главная» и «Избранное» из списка на телефоне (localStorage pn_fav → ?ids=3,7,12) ----
function pn_kb_guest_ids(string $query): array {
    parse_str($query, $q); $raw = $q['ids'] ?? '';
    if (!is_string($raw)) return [];
    $out = [];
    foreach (explode(',', $raw) as $x) {
        $x = trim($x);
        if ($x === '' || strlen($x) > 9 || !ctype_digit($x) || (int) $x <= 0) continue;   // только номера: «abc», «-3», «0» — мимо
        $out[(int) $x] = true;
        if (count($out) >= 100) break;
    }
    return array_keys($out);
}
function pn_kb_guest_fav_vars(string $query): array {
    $by = [];
    foreach (Repo::apartments() as $a) $by[$a['id']] = $a;                     // только опубликованные; неизвестные номера пропускаем
    parse_str($query, $q);                                                       // проекты домов с телефона: ?h=sever-235,yug-195 (pn_hfav)
    $h = is_string($q['h'] ?? null) ? explode(',', $q['h']) : [];
    return ['items' => array_values(array_filter(array_map(fn($id) => $by[$id] ?? null, pn_kb_guest_ids($query)))), 'houses' => fav_house_items($h), 'guest' => true];
}
function pn_kb_guest_home_vars(): array {
    $apts = Repo::apartments(); $pages = pn_catalog_pages();
    $cnt = fn(string $p) => count(array_filter($apts, $pages[$p][2]));
    $cats = [];
    foreach ([['kvartiry/skidki/', '', 'Самые выгодные'], ['kvartiry/gotovye-novostroyki/', 'kv_complex2', 'Сданные дома'], ['kvartiry/s-otdelkoy/', 'kv_living2', 'С отделкой'],
        ['kvartiry/semeynaya-ipoteka/', 'kv_kids', 'Семейная ипотека'], ['kvartiry/vtorichka/', 'kv_bedroom', 'Вторичка, проверенная юристом']] as [$p, $img, $t])
        if (isset($pages[$p]) && ($n = $cnt($p)) > 0) $cats[] = ['href' => '/' . $p, 'img' => $img, 'title' => $t, 'n' => $n];
    return ['cats' => $cats, 'count' => count($apts)];
}
// Карточка ленты «Главной» приложения (kabinet/_rail.php): фото, метка, цена, что, где.
function pn_kb_card(array $a): array {
    return ['href' => '/kvartiry/' . $a['slug'] . '/', 'img' => (string) ($a['photos'][0] ?? 'kv_empty'), 'price' => (int) $a['price'],
        'tag' => $a['discount_pct'] ? '−' . $a['discount_pct'] . ' %' : ($a['special'] ? 'Спецпредложение' : ''), 'red' => (bool) $a['discount_pct'],
        'line' => ($a['rooms'] ? $a['rooms'] . '-комн.' : 'Студия') . ' · ' . pn_area($a['area']) . ' · ' . pn_floor_txt($a) . "\u{00a0}эт.",
        'where' => ($a['complex'] ?: (string) $a['address']) . ' · ' . $a['district']];
}
// «Вы смотрели» на «Главной» приложения: номера квартир — из хранилища телефона (pn_seen, пишет page.js на странице квартиры),
// карточки — тем же шаблоном, что ленты. Только опубликованные, не больше 8, в порядке просмотра. Данные публичные — без входа.
function pn_kb_seen_part(string $query): string {
    parse_str($query, $q);
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', is_string($q['ids'] ?? null) ? $q['ids'] : '')), fn($i) => $i > 0))), 0, 8);
    if (!$ids) return '';
    $by = [];
    foreach (Repo::apartments() as $a) if (in_array((int) $a['id'], $ids, true)) $by[(int) $a['id']] = $a;
    $list = array_map('pn_kb_card', array_values(array_filter(array_map(fn($i) => $by[$i] ?? null, $ids))));
    return $list ? pn_render('kabinet/_rail', ['list' => $list]) : '';
}
// «Главная» приложения (только в приложении — .pa-only; гостю и клиенту): поиск, быстрые подборки, разделы, ленты квартир,
// ипотека, проекты домов. Ленты — не больше 8 карточек (в выгрузке тысячи квартир). Макет — docs/app_mockup/.
function pn_kb_discover_vars(): array {
    $apts = Repo::apartments(); $pages = pn_catalog_pages(); $s = Repo::settingsAll();
    $cnt = fn(string $p) => isset($pages[$p]) ? count(array_filter($apts, $pages[$p][2])) : 0;
    $chips = [];
    foreach (['kvartiry/studii/' => 'Студии', 'kvartiry/1-komnatnye/' => '1-комн.', 'kvartiry/2-komnatnye/' => '2-комн.', 'kvartiry/3-komnatnye/' => '3-комн.',
        'kvartiry/4-komnatnye/' => '4+ комн.', 'kvartiry/s-otdelkoy/' => 'С отделкой', 'kvartiry/gotovye-novostroyki/' => 'Дом сдан'] as $p => $t)
        if (($n = $cnt($p)) > 0) $chips[] = ['/' . $p, $t, $n];
    $houses = Repo::houses();
    $ppm = fn($a) => $a['price'] / max(1, $a['area']);
    $card = 'pn_kb_card';
    $best = array_filter($apts, fn($a) => $a['discount_pct'] > 0 || $a['special']);
    usort($best, fn($a, $b) => [$b['discount_pct'] > 0, (int) $b['discount_pct'], (int) $b['special'], -$ppm($b)] <=> [$a['discount_pct'] > 0, (int) $a['discount_pct'], (int) $a['special'], -$ppm($a)]);
    $best = array_slice($best, 0, 8);
    $seen = array_flip(array_column($best, 'id'));
    $ready = array_filter($apts, fn($a) => $a['market'] === 'new' && !$a['due'] && !isset($seen[$a['id']]));
    if (count($ready) < 2) $ready = array_filter($apts, fn($a) => $a['market'] === 'new' && !$a['due']);   // мало без повторов — с повторами
    usort($ready, fn($a, $b) => $ppm($a) <=> $ppm($b));
    $progs = array_values(array_filter($s['mortgage_programs'] ?? [], fn($p) => isset($p['name'], $p['rate'])));
    usort($progs, fn($a, $b) => $a['rate'] <=> $b['rate']);
    if (count($progs) > 2) $progs = array_slice($progs, 0, 2);                 // две самые низкие ставки; рыночную не показываем
    $warm = (int) ($s['warm_contour_from'] ?? 0);
    return [
        'count' => count($apts), 'chips' => $chips,
        'cats' => [['/kvartiry/novostroyki/', 'c-new', 'Новостройки', $cnt('kvartiry/novostroyki/')], ['/kvartiry/vtorichka/', 'c-sec', 'Вторичка', $cnt('kvartiry/vtorichka/')],
            ['/doma/', 'c-house', 'Дома', count($houses)], ['/remont/', 'c-rem', 'Ремонт', -1]],
        'best' => array_map($card, $best), 'ready' => array_map($card, array_slice($ready, 0, 8)),
        'minPay' => $apts ? min(array_map(fn($a) => pn_apt_pay($a, $s), $apts)) : 0,
        'progs' => array_map(fn($p) => [(string) $p['name'], str_replace('.', ',', (string) $p['rate']) . "\u{00a0}%"], $progs),
        'houses' => array_map(fn($h) => ['href' => '/doma/' . $h['slug'] . '/', 'img' => 'houses/' . ($h['ph'][0] ?? ''), 'title' => trim($h['line'] . ' ' . $h['n']),
            'line' => $h['n'] . "\u{00a0}м² · " . (int) $h['fl'] . "\u{00a0}" . pn_ru_plural((int) $h['fl'], 'этаж', 'этажа', 'этажей') . ($warm ? ' · от ' . pn_rub($warm) . '/м²' : '')], array_slice($houses, 0, 8)),
    ];
}
function pn_kb_zap_vars(array $c): array { return ['items' => array_map('pn_kb_viewing_item', client_leads((int) $c['id']))]; }

// ---- Избранное (квартиры; на сайте — тот же список pn_fav, номера — id в базе) ----
function fav_list(int $clientId): array {
    $st = pn_db()->prepare("select f.item_id from favorites f join apartments a on a.id = f.item_id and a.published = 1
        where f.client_id = ? and f.item_type = 'apartment' order by f.created_at desc, f.item_id desc");
    $st->execute([$clientId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
function fav_ok_ids(array $ids): array {                                       // только существующие опубликованные квартиры
    $ids = array_slice(array_values(array_unique(array_filter(array_map(fn($v) => is_numeric($v) ? (int) $v : 0, $ids), fn($v) => $v > 0))), 0, 500);
    if (!$ids) return [];
    return array_map('intval', pn_db()->query('select id from apartments where published = 1 and id in (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN));
}
function fav_toggle(int $clientId, int $aptId, bool $on): array {
    if ($on) { if (fav_ok_ids([$aptId])) pn_db()->prepare("insert or ignore into favorites(client_id, item_type, item_id) values (?, 'apartment', ?)")->execute([$clientId, $aptId]); }
    else pn_db()->prepare("delete from favorites where client_id = ? and item_type = 'apartment' and item_id = ?")->execute([$clientId, $aptId]);
    return fav_list($clientId);
}
function fav_merge(int $clientId, array $ids): array {                          // избранное с устройства → в аккаунт, не больше 200
    $room = max(0, 200 - count(fav_list($clientId)));
    $ins = pn_db()->prepare("insert or ignore into favorites(client_id, item_type, item_id) values (?, 'apartment', ?)");
    foreach (array_slice(fav_ok_ids($ids), 0, $room) as $id) $ins->execute([$clientId, $id]);
    return fav_list($clientId);
}
// ---- Избранные проекты домов: на устройстве — адреса проектов (pn_hfav, slug), в базе — houses.id (item_type 'house') ----
const PN_HFAV_MAX = 30;
function fav_house_slugs(array $raw): array {                                    // только похожее на адрес проекта, без повторов
    $out = [];
    foreach ($raw as $s) if (is_string($s) && preg_match('~^[a-z0-9-]{1,60}$~', $s)) $out[$s] = true;
    return array_slice(array_keys($out), 0, PN_HFAV_MAX);
}
function fav_houses(int $clientId): array {
    $st = pn_db()->prepare("select h.slug from favorites f join houses h on h.id = f.item_id and h.published = 1
        where f.client_id = ? and f.item_type = 'house' order by f.created_at desc, f.item_id desc");
    $st->execute([$clientId]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}
function fav_house_ids(array $slugs): array {                                    // slug → id опубликованных проектов
    $slugs = fav_house_slugs($slugs);
    if (!$slugs) return [];
    $st = pn_db()->prepare('select id from houses where published = 1 and slug in (' . implode(',', array_fill(0, count($slugs), '?')) . ')');
    $st->execute($slugs);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
function fav_house_toggle(int $clientId, string $slug, bool $on): array {
    $id = fav_house_ids([$slug])[0] ?? 0;
    if ($id && $on && count(fav_houses($clientId)) < PN_HFAV_MAX)
        pn_db()->prepare("insert or ignore into favorites(client_id, item_type, item_id) values (?, 'house', ?)")->execute([$clientId, $id]);
    elseif ($id && !$on) pn_db()->prepare("delete from favorites where client_id = ? and item_type = 'house' and item_id = ?")->execute([$clientId, $id]);
    return fav_houses($clientId);
}
function fav_house_merge(int $clientId, array $slugs): array {
    $room = max(0, PN_HFAV_MAX - count(fav_houses($clientId)));
    $ins = pn_db()->prepare("insert or ignore into favorites(client_id, item_type, item_id) values (?, 'house', ?)");
    foreach (array_slice(fav_house_ids($slugs), 0, $room) as $id) $ins->execute([$clientId, $id]);
    return fav_houses($clientId);
}
// Карточки проектов для «Избранного» — в порядке списка (новые первыми).
function fav_house_items(array $slugs): array {
    $by = [];
    foreach (Repo::houses() as $h) $by[$h['slug']] = $h;
    return array_values(array_filter(array_map(fn($s) => $by[$s] ?? null, fav_house_slugs($slugs))));
}

// ---- Записи на просмотр и заявки клиента ----
function client_link_leads(int $clientId, string $phone): int {
    if ($phone === '') return 0;
    $st = pn_db()->prepare("update leads set client_id = ?, client_via = 'phone' where phone = ? and client_id is null");   // текст таких заявок клиенту не показываем
    $st->execute([$clientId, $phone]);
    return $st->rowCount();
}
function client_leads(int $clientId): array {
    $st = pn_db()->prepare('select * from leads where client_id = ? order by id desc limit 50');
    $st->execute([$clientId]);
    return $st->fetchAll();
}
// Статус записи: отменена → завершена (заявка закрыта) → подтверждена (есть точное время) → ждёт подтверждения.
function viewing_status(array $l): string {
    if (!empty($l['canceled_at'])) return 'canceled';
    if (($l['status'] ?? '') === 'closed') return 'done';
    return !empty($l['viewing_at']) ? 'confirmed' : 'requested';
}
// Менеджер ставит точное время (местное, «ГГГГ-ММ-ДД ЧЧ:ММ»; из поля datetime-local — с «T»).
function viewing_confirm(int $leadId, string $at, int $userId): bool {
    $at = str_replace('T', ' ', trim($at));
    $d = DateTime::createFromFormat('Y-m-d H:i', $at, new DateTimeZone('Asia/Yekaterinburg'));
    if (!$d || $d->format('Y-m-d H:i') !== $at) return false;
    $old = pn_db()->prepare('select viewing_at from leads where id = ?'); $old->execute([$leadId]); $was = pn_val($old);
    $st = pn_db()->prepare("update leads set viewing_at = ?, reminded_1d = 0, reminded_2h = 0, status = case when status = 'new' then 'work' else status end
        where id = ? and kind = 'viewing' and canceled_at is null");                 // новое время — напоминания заново
    $st->execute([$at, $leadId]);
    if ($st->rowCount() !== 1) return false;
    audit('viewing', 'leads', $leadId, ['at' => $at, 'by' => $userId]);
    if ($was !== $at && function_exists('viewing_on_confirmed')) {
        $l = pn_db()->prepare('select * from leads where id = ?'); $l->execute([$leadId]);
        viewing_on_confirmed(pn_row($l), $was !== null && $was !== false);
    }
    return true;
}
function viewing_cancel(int $clientId, int $leadId, int $now): bool {
    $st = pn_db()->prepare("update leads set canceled_at = ?, status = 'closed', note = trim(coalesce(note, '') || ' Клиент отменил запись в кабинете.')
        where id = ? and client_id = ? and kind = 'viewing' and canceled_at is null and status <> 'closed'");
    $st->execute([gmdate('Y-m-d H:i:s', $now), $leadId, $clientId]);
    if ($st->rowCount() !== 1) return false;
    $s = Repo::settingsAll();
    if (!empty($s['tg_chat_id'])) tg_send($s['tg_chat_id'], "Клиент отменил просмотр — заявка №$leadId. Подробности в админке, раздел «Заявки».");
    return true;
}
// Клиент просит перенести просмотр: новое пожелание (день и время суток словами) вместо прежнего, точное время снимается —
// менеджер подтверждает заново (админка → «Время просмотра»), напоминания — заново. Менеджерам — сообщение в рабочий чат.
// Не чаще 3 раз в час на запись: иначе можно засыпать чат.
function viewing_move(int $clientId, int $leadId, string $slot): string {
    $slot = mb_substr(trim(pn_plain($slot)), 0, 40);
    if (mb_strlen($slot) < 3) return 'bad_slot';
    $q = pn_db()->prepare("select * from leads where id = ? and client_id = ? and kind = 'viewing' and canceled_at is null and status <> 'closed'");
    $q->execute([$leadId, $clientId]);
    $l = pn_row($q);
    if (!$l) return 'not_found';
    $n = pn_db()->prepare("select count(*) from audit where action = 'viewing_move' and entity = 'leads' and entity_id = ? and at > datetime('now', '-1 hour')");
    $n->execute([$leadId]);
    if ((int) pn_val($n) >= 3) return 'often';
    pn_db()->prepare("update leads set slot = ?, viewing_at = null, reminded_1d = 0, reminded_2h = 0,
        note = trim(coalesce(note, '') || ' Клиент просит перенести просмотр: ' || ?) where id = ?")->execute([$slot, $slot, $leadId]);
    audit('viewing_move', 'leads', $leadId, ['slot' => $slot, 'was' => $l['viewing_at'] ?: $l['slot']]);
    $s = Repo::settingsAll();
    if (!empty($s['tg_chat_id'])) {
        $was = $l['viewing_at'] ? pn_kb_date((string) $l['viewing_at']) : ((string) $l['slot'] !== '' ? (string) $l['slot'] : '—');
        try { tg_send($s['tg_chat_id'], "Клиент просит перенести просмотр — заявка №$leadId, " . pn_kb_lead_title($l) . ".\nБыло: $was\nУдобнее: $slot\nПозвоните и поставьте новое время в админке."); }
        catch (Throwable $e) { /* запись уже изменена — менеджер увидит её в админке */ }
    }
    return 'ok';
}
// Адрес объекта записи (квартира — адрес дома; у проекта дома адреса нет).
function pn_kb_obj_addr(string $ref): string {
    static $apt = null;
    if (!preg_match('~^kvartiry/([a-z0-9-]+)/?$~', $ref, $m)) return '';
    if ($apt === null) { $apt = []; foreach (Repo::apartments(false) as $a) $apt[$a['slug']] = trim((string) ($a['address'] ?? '')); }
    return $apt[$m[1]] ?? '';
}
// Файл календаря (.ics) для подтверждённого просмотра — только хозяину записи. Время в базе — местное (Екатеринбург).
function viewing_ics(int $clientId, int $leadId): ?string {
    $q = pn_db()->prepare("select * from leads where id = ? and client_id = ? and kind = 'viewing' and canceled_at is null and status <> 'closed' and viewing_at is not null");
    $q->execute([$leadId, $clientId]);
    $l = pn_row($q);
    if (!$l) return null;
    $t = DateTime::createFromFormat('Y-m-d H:i', substr((string) $l['viewing_at'], 0, 16), new DateTimeZone('Asia/Yekaterinburg'));
    if (!$t) return null;
    $u = fn(DateTime $d) => (clone $d)->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $s = Repo::settingsAll();
    $addr = pn_kb_obj_addr((string) $l['object_ref']);
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Platforma//RU', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
        'UID:viewing-' . $leadId . '@' . (pn_domain($s) ?: 'p.forma196.ru'), 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $u($t), 'DTEND:' . $u((clone $t)->modify('+1 hour')),
        'SUMMARY:' . pn_ics_text('Просмотр: ' . pn_kb_lead_title($l)),
        'DESCRIPTION:' . pn_ics_text('Платформа недвижимости. Телефон менеджера: ' . ($s['phone'] ?? '')),
        ...($addr !== '' ? ['LOCATION:' . pn_ics_text('Екатеринбург, ' . $addr)] : []),
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . pn_ics_text('Просмотр через 2 часа'), 'TRIGGER:-PT2H', 'END:VALARM',
        'END:VEVENT', 'END:VCALENDAR'];
    return implode("\r\n", array_map('pn_ics_fold', $lines)) . "\r\n";
}
// Текст для .ics (RFC 5545): обратная косая, «;», «,» и переводы строк экранируются.
function pn_ics_text(string $v): string {
    return strtr($v, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\r\n" => '\n', "\n" => '\n']);
}
// Строки длиннее 75 байт переносятся (пробел в начале продолжения), не разрывая буквы UTF-8.
function pn_ics_fold(string $line): string {
    if (strlen($line) <= 75) return $line;
    $out = []; $cur = '';
    foreach (mb_str_split($line) as $ch) {
        if (strlen($cur) + strlen($ch) > ($out ? 74 : 75)) { $out[] = $cur; $cur = ''; }
        $cur .= $ch;
    }
    $out[] = $cur;
    return implode("\r\n ", $out);
}
// Запись для кабинета и API.
function pn_kb_viewing_item(array $l): array {
    $state = viewing_status($l);
    return ['id' => (int) $l['id'], 'kind' => (string) $l['kind'], 'state' => $state, 'status' => (string) $l['status'], 'title' => pn_kb_lead_title($l),
        'href' => preg_match('~^(kvartiry|doma)/[a-z0-9-]+/?$~', (string) $l['object_ref']) ? '/' . rtrim((string) $l['object_ref'], '/') . '/' : '',
        'slot' => ($l['client_via'] ?? null) === 'phone' ? '' : (string) $l['slot'], 'viewing_at' => $l['viewing_at'], 'created_at' => (string) $l['created_at'],
        'can_cancel' => $l['kind'] === 'viewing' && in_array($state, ['requested', 'confirmed'], true),
        'photo' => pn_kb_obj_photo((string) $l['object_ref']), 'addr' => $l['kind'] === 'viewing' ? pn_kb_obj_addr((string) $l['object_ref']) : ''];
}
function pn_kb_lead_title(array $l): string {
    if (preg_match('~^kvartiry/([a-z0-9-]+)/?$~', (string) $l['object_ref'], $m))
        foreach (Repo::apartments(false) as $a) if ($a['slug'] === $m[1]) return pn_apt_title($a);
    if (preg_match('~^doma/([a-z0-9-]+)/?$~', (string) $l['object_ref'], $m))
        foreach (Repo::houses() as $h) if (($h['slug'] ?? '') === $m[1]) return 'Проект дома «' . ($h['name'] ?? $m[1]) . '»';
    $w = ($l['client_via'] ?? null) === 'phone' ? '' : trim((string) $l['want']);       // привязана по номеру — текст мог написать кто угодно
    return $l['kind'] === 'viewing' ? 'Просмотр' . ($w !== '' ? ': ' . $w : '') : lead_kind_ru((string) $l['kind']) . ($w !== '' && $w !== lead_kind_ru((string) $l['kind']) ? ': ' . $w : '');
}
// Время в базе (UTC, created_at) → местное «ГГГГ-ММ-ДД ЧЧ:ММ» Екатеринбурга.
function pn_kb_local(string $utc): string {
    try { return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Yekaterinburg'))->format('Y-m-d H:i'); }
    catch (Throwable $e) { return $utc; }
}
// «2026-12-05 18:30» → «5 декабря, 18:30».
function pn_kb_date(string $dt): string {
    $d = DateTime::createFromFormat('Y-m-d H:i', substr($dt, 0, 16)) ?: DateTime::createFromFormat('Y-m-d H:i:s', $dt);
    if (!$d) return $dt;
    $mon = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'][(int) $d->format('n') - 1];
    return $d->format('j') . " $mon, " . $d->format('H:i');
}
// Картинка из pn_img_attrs с путями от корня: в кабинете нет <base>, как на страницах сайта.
function pn_kb_img(string $name, string $sizes = '(min-width: 900px) 360px, 100vw'): string {
    return (string) preg_replace('~(src="|srcset="|, )(uploads/|assets/)~', '$1/$2', pn_img_attrs($name, $sizes));
}

function pn_cabinet_route(string $method, string $path, string $query, array $post): array {
    if ($path === '/kabinet/vhod/') {
        if (ClientAuth::current()) return [302, ['Location' => pn_kb_next($query)], ''];
        parse_str($query, $qv);                                                  // ?deleted=1 — после удаления аккаунта
        return pn_kb_page('vhod', 'Вход в личный кабинет', '', ['next' => pn_kb_next($query), 'deleted' => !empty($qv['deleted'])], null);
    }
    if ($path === '/kabinet/smotreli/')                                          // кусок «Вы смотрели» для «Главной» приложения (kabinet.js)
        return [200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store'], pn_kb_seen_part($query)];
    if (($path === '/kabinet/' || $path === '/kabinet/izbrannoe/') && !ClientAuth::current())   // гость (приложение): Главная и Избранное без входа
        return $path === '/kabinet/' ? pn_kb_page('home_guest', 'Главная', 'home', pn_kb_guest_home_vars(), null)
            : pn_kb_page('izbrannoe', 'Избранное', 'fav', pn_kb_guest_fav_vars($query), null);
    $c = ClientAuth::requirePage($path);
    $cid = (int) $c['id'];
    if (preg_match('~^/kabinet/fajl/(\d+)/$~', $path, $m)) {                    // документ сделки — только хозяину
        $f = deal_file_send((int) $m[1], $cid);
        return $f ? pn_file_response($f) : pn_kb_page('404', 'Страница не найдена', '', [], $c, 404);
    }
    if (preg_match('~^/kabinet/zapisi/(\d+)/ics/$~', $path, $m)) {               // подтверждённый просмотр — в календарь телефона
        $ics = viewing_ics($cid, (int) $m[1]);
        return $ics === null ? pn_kb_page('404', 'Страница не найдена', '', [], $c, 404)
            : [200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="prosmotr-' . (int) $m[1] . '.ics"'], $ics];
    }
    if ($path === '/kabinet/sdelka/') {
        $ds = deals_for_client($cid);
        if (count($ds) === 1) return [302, ['Location' => '/kabinet/sdelka/' . (int) $ds[0]['id'] . '/'], ''];
        return pn_kb_page('sdelki', 'Сделки', 'deal', ['items' => $ds], $c);
    }
    if (preg_match('~^/kabinet/sdelka/(\d+)/otzyv/$~', $path, $m)) {                    // отзыв по завершённой сделке (app/reviews.php)
        $d = deal_get((int) $m[1], $cid);
        if (!$d || $d['status'] !== 'done') return pn_kb_page('404', 'Страница не найдена', '', [], $c, 404);
        return pn_kb_page('otzyv', 'Отзыв о сделке', 'deal', ['d' => $d, 'review' => deal_review_get((int) $d['id'])], $c);
    }
    if (preg_match('~^/kabinet/sdelka/(\d+)/$~', $path, $m)) {
        $d = deal_get((int) $m[1], $cid);
        if (!$d) return pn_kb_page('404', 'Страница не найдена', '', [], $c, 404);
        return pn_kb_page('sdelka', $d['title'], 'deal', ['d' => $d, 'progress' => deal_progress($d)], $c);
    }
    $p = pn_kb_pages()[$path] ?? null;
    if (!$p) return pn_kb_page('404', 'Страница не найдена', '', [], $c, 404);
    [$tpl, $title, $tab, $fn] = $p;
    return pn_kb_page($tpl, $title, $tab, ($fn)($c), $c);
}
