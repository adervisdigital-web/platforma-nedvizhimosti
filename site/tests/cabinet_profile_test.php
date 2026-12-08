<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Профиль кабинета: имя, уведомления по каналам, удаление аккаунта; код входа от менеджера (задача 8 плана 2026-12-02).
function pn_pf_fixture(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-pf';
    pn_setting_set('tg_token', 'T');
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = [$u, $b]; return [200, '{"ok":true}']; };
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    return $id;
}
function pn_pf_json(array $r): array { return json_decode((string) $r[2], true) ?? []; }
function pn_pf_client(int $id): array { return pn_db()->query("select * from clients where id = $id")->fetch(); }
function pn_pf_count(string $table, int $cid): int { return (int) pn_db()->query("select count(*) from $table where client_id = $cid")->fetchColumn(); }

pn_t('имя: сохраняется, обрезается до 80 символов', function () {
    $c = pn_pf_fixture();
    $r = pn_route('POST', '/api/me/profile', ['name' => "  Анна \t  Петрова  "]);
    pn_eq([$r[0], pn_pf_json($r)['name']], [200, 'Анна Петрова'], 'пробелы схлопнуты');
    pn_eq(pn_pf_client($c)['name'], 'Анна Петрова');
    pn_route('POST', '/api/me/profile', ['name' => str_repeat('Я', 100)]);
    pn_eq(mb_strlen(pn_pf_client($c)['name']), 80, 'не длиннее 80');
    pn_route('POST', '/api/me/profile', ['name' => '<b>Анна</b>']);
    pn_eq(pn_pf_json(pn_route('GET', '/api/me/me'))['name'], 'Анна', 'теги убраны');
    [$code, , $html] = pn_route('GET', '/kabinet/profil/');
    pn_eq($code, 200);
    pn_ok(str_contains($html, 'value="Анна"'), 'имя в поле');
    pn_ok(str_contains($html, '+7 912 •••-••-89') && !str_contains($html, '345-67-89') && !str_contains($html, '+79123456789'), 'номер — только скрытый');
    pn_ok(str_contains($html, 'data-kb-logout="all"'), 'выход на всех устройствах');
    pn_ok(str_contains($html, 'href="/privacy/"'), 'политика ПДн');
    unset($_SERVER['HTTP_X_CSRF']);
    pn_eq(pn_route('POST', '/api/me/profile', ['name' => 'Чужой'])[0], 403, 'без CSRF');
    pn_eq(pn_pf_client($c)['name'], 'Анна');
});
pn_t('переключатели Telegram и push сохраняются', function () {
    $c = pn_pf_fixture();
    pn_db()->exec("update clients set name = 'Анна', tg_user_id = 5, tg_chat_id = 5 where id = $c"); ClientAuth::reset();
    pn_route('POST', '/api/me/profile', ['notify_tg' => 0]);
    $cl = pn_pf_client($c);
    pn_eq([(int) $cl['notify_tg'], (int) $cl['notify_push'], $cl['name']], [0, 1, 'Анна'], 'Telegram выключен, остальное не тронуто');
    $j = pn_pf_json(pn_route('POST', '/api/me/profile', ['notify_tg' => 1, 'notify_push' => 0]));
    pn_eq([$j['notify_tg'], $j['notify_push']], [1, 0]);
    $html = pn_route('GET', '/kabinet/profil/')[2];
    pn_ok(preg_match('~<input[^>]*data-kb-pref="notify_tg"[^>]*checked~', $html) === 1, 'Telegram — включён');
    pn_ok(preg_match('~<input[^>]*data-kb-pref="notify_push"[^>]*checked~', $html) === 0, 'push — выключен');
    // Telegram не подключён (вход был по коду менеджера) — кнопка «Подключить Telegram»: ссылка на бота, как при входе
    pn_db()->exec("update clients set tg_user_id = null, tg_chat_id = null where id = $c"); ClientAuth::reset();   // следующий запрос
    pn_setting_set('tg_bot_name', 'platforma_bot');
    $html = pn_route('GET', '/kabinet/profil/')[2];
    pn_ok(!str_contains($html, 'data-kb-tglink'), 'data-kb-tglink — только у ссылки «Открыть Telegram» на странице входа (иначе её нажатие уходит в /api/me/tg/link)');
    pn_ok(str_contains($html, 'data-kb-tgconnect') && !str_contains($html, 'data-kb-pref="notify_tg"'), 'вместо переключателя — подключение');
    $j = pn_pf_json(pn_route('POST', '/api/me/tg/link', []));
    pn_ok($j['ok'] && str_starts_with($j['link'], 'https://t.me/platforma_bot?start='), 'ссылка на бота с токеном');
});
pn_t('удаление без сделок: данные удалены, телефон обезличен; тот же номер → новый клиент', function () {
    $c = pn_pf_fixture();
    pn_db()->exec("update clients set name = 'Анна', email = 'a@example.ru', tg_user_id = 5, tg_chat_id = 5 where id = $c");
    $apt = (int) pn_db()->query('select id from apartments order by id limit 1')->fetchColumn();
    fav_toggle($c, $apt, true);
    push_subscribe($c, 'https://fcm.googleapis.com/fcm/send/x', 'ua');
    pn_db()->prepare('insert into devices(client_id, platform, token) values (?, ?, ?)')->execute([$c, 'ios', 'tok']);
    notify($c, 'doc', 'Документ', '', '/kabinet/', 1_000_000);
    login_manager_code('+79123456789', 1, 1_000_000);
    pn_db()->prepare("insert into leads(created_at, kind, name, phone, client_id) values (?, 'viewing', 'Анна', '+79123456789', ?)")->execute([gmdate('Y-m-d H:i:s', 1_000_000), $c]);
    $r = pn_route('POST', '/api/me/account/delete', []);
    pn_eq([$r[0], pn_pf_json($r)['result']], [200, 'deleted']);
    foreach (['client_sessions', 'favorites', 'push_subscriptions', 'devices', 'notifications'] as $t) pn_eq(pn_pf_count($t, $c), 0, "удалено: $t");
    pn_eq((int) pn_db()->query("select count(*) from login_tokens where phone = '+79123456789' or client_id = $c")->fetchColumn(), 0, 'коды входа удалены');
    $cl = pn_pf_client($c);
    pn_eq([$cl['phone'], $cl['name'], $cl['email'], $cl['tg_user_id'], $cl['tg_chat_id']], ["deleted:$c", null, null, null, null], 'обезличен');
    pn_ok($cl['deleted_at'] !== null, 'отметка удаления');
    pn_eq(pn_pf_count('leads', $c), 1, 'заявки компании остаются');
    ClientAuth::reset();
    pn_eq(pn_route('GET', '/api/me/me')[0], 401, 'сессии больше нет');
    $n = ClientAuth::findOrCreate('+79123456789');
    pn_ok((int) $n['id'] !== $c && $n['deleted_at'] === null, 'тот же номер — новый клиент');
    pn_eq(fav_list((int) $n['id']), [], 'с чистого листа');
});
pn_t('удаление при активной сделке: заявка менеджеру, аккаунт цел', function () {
    $c = pn_pf_fixture();
    pn_db()->exec("update clients set name = 'Анна' where id = $c");
    $d = deal_create($c, 'remont', 'Ремонт квартиры', '', '', 1);
    $apt = (int) pn_db()->query('select id from apartments order by id limit 1')->fetchColumn();
    fav_toggle($c, $apt, true);
    $r = pn_route('POST', '/api/me/account/delete', []);
    $j = pn_pf_json($r);
    pn_eq([$r[0], $j['result']], [200, 'request']);
    pn_ok(str_contains($j['message'], 'сделк'), 'объяснение клиенту');
    $l = pn_db()->query("select kind, want, name, phone from leads where client_id = $c")->fetchAll();
    pn_eq($l, [['kind' => 'callback', 'want' => 'Удаление аккаунта', 'name' => 'Анна', 'phone' => '+79123456789']], 'заявка менеджеру');
    $cl = pn_pf_client($c);
    pn_eq([$cl['phone'], $cl['deleted_at']], ['+79123456789', null], 'аккаунт цел');
    pn_eq(fav_list($c), [$apt]);
    pn_eq(pn_route('GET', '/api/me/me')[0], 200, 'сессия на месте');
    pn_route('POST', '/api/me/account/delete', []);
    pn_eq(pn_pf_count('leads', $c), 1, 'повторное нажатие не плодит заявки');
    pn_db()->exec("update deals set status = 'done' where id = $d");
    pn_eq(pn_pf_json(pn_route('POST', '/api/me/account/delete', []))['result'], 'deleted', 'сделка завершена — удаление проходит');
    pn_eq((int) pn_db()->query("select count(*) from deals where id = $d")->fetchColumn(), 1, 'документы сделки остаются у компании');
});
pn_t('админка: «Выдать код входа» доступна менеджеру, код 6 цифр', function () {
    $c = pn_pf_fixture();
    pn_db()->prepare('insert or ignore into users(login, password_hash, role) values (?, ?, ?)')->execute(['mgr-pf', password_hash('пароль-менеджера', PASSWORD_DEFAULT), 'manager']);
    pn_ok(Auth::login('mgr-pf', 'пароль-менеджера'), 'вход менеджера');
    pn_ok(str_contains(pn_route('GET', "/admin/clients/$c")[2], 'Выдать код входа'), 'кнопка в карточке клиента');
    $html = pn_route('POST', "/admin/clients/$c", ['do' => 'code', '_csrf' => csrf_token()])[2];
    pn_ok(preg_match('~class="cp-code">(\d{6})<~', $html, $m) === 1, 'код 6 цифр');
    ClientAuth::reset(); $_COOKIE = [];
    pn_ok(login_check_code('+79123456789', $m[1], true, '127.0.0.1', 1_000_000)['ok'] ?? false, 'клиент входит этим кодом');
    // клиента ещё нет (первый вход без Telegram) — код по номеру со страницы «Клиенты», карточка создаётся
    pn_ok(str_contains(pn_route('GET', '/admin/clients')[2], 'name="phone"'), 'поле номера на странице «Клиенты»');
    $html = pn_route('POST', '/admin/clients', ['do' => 'code', 'phone' => '8 (900) 555-44-33', '_csrf' => csrf_token()])[2];
    pn_ok(preg_match('~class="cp-code">(\d{6})<~', $html, $m2) === 1, 'код новому клиенту');
    $nid = (int) pn_db()->query("select id from clients where phone = '+79005554433'")->fetchColumn();
    pn_ok($nid > 0 && str_contains($html, "/admin/clients/$nid"), 'карточка создана, ссылка на неё');
    pn_ok(login_check_code('+79005554433', $m2[1], true, '127.0.0.1', 1_000_000)['ok'] ?? false, 'новый клиент входит этим кодом');
    pn_ok(str_contains(pn_route('POST', '/admin/clients', ['do' => 'code', 'phone' => '123', '_csrf' => csrf_token()])[2], 'cp-err'), 'неверный номер — ошибка');
    ClientAuth::delete($c, 1_000_000);
    $html = pn_route('GET', "/admin/clients/$c")[2];
    pn_ok(!str_contains($html, 'Выдать код входа') && str_contains($html, 'Аккаунт удалён'), 'удалённому — кода нет');
    pn_ok(!str_contains($html, "deleted:$c"), 'служебный номер не показывается');
});
