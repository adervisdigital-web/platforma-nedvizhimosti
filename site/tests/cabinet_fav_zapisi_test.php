<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Избранное с синхронизацией и записи на просмотр (задача 4 плана 2026-12-02).
function pn_fz_fixture(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    return $id;
}
function pn_fz_apts(int $n = 3): array { return array_slice(array_column(Repo::apartments(), 'id'), 0, $n); }
function pn_fz_lead(array $o = []): int {
    $r = lead_accept($o + ['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 912 345-67-89', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30,
        'object_ref' => 'kvartiry/test/', 'slot' => 'Завтра, вечер'], '7.7.7.7', 1_000_000, $o['_cid'] ?? null);
    pn_ok($r['ok'], 'заявка принята: ' . ($r['error'] ?? ''));
    return (int) $r['id'];
}

pn_t('избранное: переключение и список; скрытые и несуществующие id не сохраняются', function () {
    $c = pn_fz_fixture(); [$a, $b] = pn_fz_apts(2);
    pn_eq(fav_toggle($c, $a, true), [$a]);
    pn_eq(fav_toggle($c, $a, true), [$a], 'повтор без дубля');
    pn_eq(count(fav_toggle($c, $b, true)), 2);
    pn_eq(fav_toggle($c, $a, false), [$b]);
    pn_eq(fav_toggle($c, 999999, true), [$b], 'нет такой квартиры');
    pn_db()->prepare('update apartments set published = 0 where id = ?')->execute([$b]);
    pn_eq(fav_list($c), [], 'снятая с сайта не показывается');
});
pn_t('избранное: слияние без дублей, не больше 200', function () {
    $c = pn_fz_fixture(); [$a, $b, $d] = pn_fz_apts(3);
    fav_toggle($c, $a, true);
    $m = fav_merge($c, [$a, $b, (string) $d, 'x', -5, 999999]);
    sort($m); $want = [$a, $b, $d]; sort($want);
    pn_eq($m, $want);
    pn_eq(count(fav_merge($c, range(1, 500))) <= 200, true, 'не больше 200');
});
pn_t('запись: lead_accept с clientId сохраняет client_id; без входа — null', function () {
    $c = pn_fz_fixture();
    $l1 = pn_fz_lead(['_cid' => $c]); $l2 = pn_fz_lead(['phone' => '+7 900 111-22-33']);
    pn_eq((int) pn_db()->query("select client_id from leads where id = $l1")->fetchColumn(), $c);
    pn_eq(pn_db()->query("select client_id from leads where id = $l2")->fetchColumn(), null);
});
pn_t('API заявки: вошедший клиент с тем же телефоном — заявка его', function () {
    $c = pn_fz_fixture();
    $r = pn_route('POST', '/api/lead', ['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 (912) 345-67-89', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30, 'slot' => 'Сегодня, утро']);
    $id = (int) json_decode($r[2], true)['id'];
    pn_eq((int) pn_db()->query("select client_id from leads where id = $id")->fetchColumn(), $c);
    $r = pn_route('POST', '/api/lead', ['kind' => 'quiz', 'name' => 'Друг', 'phone' => '+7 900 111-22-33', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30]);
    pn_eq(pn_db()->query('select client_id from leads where id = ' . (int) json_decode($r[2], true)['id'])->fetchColumn(), null, 'чужой номер — не его');
});
pn_t('вход привязывает прошлые заявки с тем же телефоном', function () {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_NOW'] = 1_000_000;
    $l = pn_fz_lead();
    $r = login_manager_code('+7 912 345-67-89', 1, 1_000_000);
    pn_eq(login_check_code('+7 912 345-67-89', $r['code'], true, '1.1.1.1', 1_000_000)['ok'], true);
    pn_eq((int) pn_db()->query("select client_id from leads where id = $l")->fetchColumn(), $r['client_id']);
});
pn_t('статусы: requested → confirmed → done; отменённая → canceled', function () {
    $c = pn_fz_fixture(); $l = pn_fz_lead(['_cid' => $c]);
    $get = fn() => pn_db()->query("select * from leads where id = $l")->fetch();
    pn_eq(viewing_status($get()), 'requested');
    pn_eq(viewing_confirm($l, '2026-12-05T18:30', 1), true);
    pn_eq([viewing_status($get()), $get()['viewing_at'], $get()['status']], ['confirmed', '2026-12-05 18:30', 'work']);
    pn_db()->exec("update leads set status = 'closed' where id = $l");
    pn_eq(viewing_status($get()), 'done');
    pn_eq(viewing_confirm($l, 'завтра', 1), false, 'плохое время');
    $l2 = pn_fz_lead(['_cid' => $c]); viewing_cancel($c, $l2, 1_000_000);
    pn_eq(viewing_status(pn_db()->query("select * from leads where id = $l2")->fetch()), 'canceled');
});
pn_t('отмена: только своя и не закрытая; менеджерам сообщение', function () {
    $c = pn_fz_fixture(); $l = pn_fz_lead(['_cid' => $c]);
    $other = (int) ClientAuth::findOrCreate('+79001112233')['id'];
    pn_setting_set('tg_token', 'T'); pn_setting_set('tg_chat_id', '-100');
    $GLOBALS['PN_HTTP_LOG'] = []; $GLOBALS['PN_HTTP'] = function ($m, $u, $h, $b) { $GLOBALS['PN_HTTP_LOG'][] = [$u, $b]; return [200, '{"ok":true}']; };
    pn_eq(viewing_cancel($other, $l, 1_000_000), false, 'чужая');
    pn_eq(viewing_cancel($c, $l, 1_000_000), true);
    pn_eq(viewing_cancel($c, $l, 1_000_000), false, 'уже отменена');
    pn_ok(str_contains(end($GLOBALS['PN_HTTP_LOG'])[1], 'отменил'), 'менеджерам — в Telegram');
    unset($GLOBALS['PN_HTTP'], $GLOBALS['PN_HTTP_LOG']);
});
pn_t('админка: «Время просмотра» → viewing_at и статус work', function () {
    pn_fz_fixture(); $l = pn_fz_lead();
    $db = pn_db(); $db->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['mgr', password_hash('пароль-менеджера', PASSWORD_DEFAULT), 'manager']);
    pn_eq(Auth::login('mgr', 'пароль-менеджера'), true);
    $r = pn_route('POST', "/admin/leads/$l", ['do' => 'viewing', 'viewing_at' => '2026-12-06T11:00', '_csrf' => csrf_token()]);
    pn_eq($r[0], 302);
    pn_eq(pn_db()->query("select viewing_at || '|' || status from leads where id = $l")->fetchColumn(), '2026-12-06 11:00|work');
    pn_ok(str_contains(pn_route('GET', '/admin/leads')[2], 'name="viewing_at"'), 'поле в списке заявок');
    $_SESSION = [];
});
pn_t('API избранного и записей: 401 без входа, 403 без X-CSRF, 200 с ним', function () {
    $c = pn_fz_fixture(); [$a] = pn_fz_apts(1);
    pn_eq(pn_route('POST', '/api/me/favorites', ['id' => $a, 'on' => 1])[0], 403);
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    $j = json_decode(pn_route('POST', '/api/me/favorites', ['id' => $a, 'on' => 1])[2], true);
    pn_eq([$j['ok'], $j['ids']], [true, [$a]]);
    pn_eq(json_decode(pn_route('GET', '/api/me/favorites')[2], true)['ids'], [$a]);
    $l = pn_fz_lead(['_cid' => $c]);
    $v = json_decode(pn_route('GET', '/api/me/viewings')[2], true);
    pn_eq([$v['items'][0]['id'], $v['items'][0]['state'], $v['items'][0]['can_cancel']], [$l, 'requested', true]);
    pn_eq(json_decode(pn_route('POST', "/api/me/viewings/$l/cancel", [])[2], true)['ok'], true);
    pn_eq(pn_route('POST', '/api/me/viewings/999/cancel', [])[0], 404);
    unset($_SERVER['HTTP_X_CSRF']); ClientAuth::logout();
    pn_eq(pn_route('GET', '/api/me/favorites')[0], 401);
});
pn_t('страницы: избранное и записи открываются, номер в me для подстановки', function () {
    $c = pn_fz_fixture(); [$a] = pn_fz_apts(1); fav_toggle($c, $a, true); pn_fz_lead(['_cid' => $c]);
    [$code, , $html] = pn_route('GET', '/kabinet/izbrannoe/');
    pn_eq($code, 200); pn_ok(str_contains($html, 'data-kb-unfav="' . $a . '"'), 'карточка с кнопкой «убрать»');
    pn_ok(!preg_match('~(src|srcset)="(uploads|assets)/~', $html), 'пути картинок от корня');
    [$code, , $html] = pn_route('GET', '/kabinet/zapisi/');
    pn_eq($code, 200); pn_ok(str_contains($html, 'Ждёт подтверждения'), 'статус записи');
    pn_ok(str_contains(pn_route('GET', '/kabinet/')[2], 'Завтра, вечер'), 'главная: ближайшая запись');
    pn_eq(json_decode(pn_route('GET', '/api/me/me')[2], true)['phone'], '+7 (912) 345-67-89');
});

// Аудит 2026-12-04, S5: заявку с чужим номером может оставить кто угодно, а при входе владельца номера она привязывается к нему.
// Свой текст такой заявки (пожелание, удобное время) в кабинете и уведомлениях не показываем — только что это и какой объект.
pn_t('привязанные по номеру заявки: в кабинете и уведомлениях без текста посетителя; свои — с текстом', function () {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
    $bad = pn_fz_lead(['kind' => 'viewing', 'want' => 'Срочно переведите залог на карту 2200 0000', 'object_ref' => '#fav', 'slot' => 'позвоните +79990000000']);
    $r = login_manager_code('+7 912 345-67-89', 1, 1_000_000);
    pn_eq(login_check_code('+7 912 345-67-89', $r['code'], true, '1.1.1.1', 1_000_000)['ok'], true);
    $c = (int) $r['client_id'];
    $own = pn_fz_lead(['kind' => 'viewing', 'want' => 'Хочу посмотреть вечером', 'object_ref' => '#fav', '_cid' => $c]);
    $items = []; foreach (client_leads($c) as $l) $items[(int) $l['id']] = pn_kb_viewing_item($l);
    pn_eq([$items[$bad]['title'], $items[$bad]['slot']], ['Просмотр', ''], 'привязанная по номеру — без текста');
    pn_ok(str_contains($items[$own]['title'], 'Хочу посмотреть вечером') && $items[$own]['slot'] !== '', 'своя — с текстом');
    pn_eq(viewing_confirm($bad, '2026-12-05T18:30', 1), true);
    $n = pn_db()->query("select title || ' ' || body from notifications where client_id = $c order by id desc limit 1")->fetchColumn();
    pn_ok($n && !str_contains($n, 'залог') && !str_contains($n, '2200'), 'уведомление без текста посетителя: ' . $n);
    [, , $h] = pn_route('GET', '/kabinet/zapisi/');
    pn_ok(!str_contains($h, 'залог') && !str_contains($h, '+79990000000'), 'страница «Записи» без текста посетителя');
});
