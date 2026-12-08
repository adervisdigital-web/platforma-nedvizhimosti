<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Функции приложения после анализа (docs/АНАЛИЗ_ПРИЛОЖЕНИЯ.md, пачка B): запись — «Перенести», «В календарь», адрес;
// «Вы смотрели» на главной приложения; несколько вариантов комнат в каталоге; сравнение с кухней, этажом и районом; дома в избранном.
function pn_pb_fixture(string $phone = '+79123456700'): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; $_SESSION = []; unset($_SERVER['HTTP_X_CSRF']);
    $id = (int) ClientAuth::findOrCreate($phone)['id'];
    ClientAuth::issueSession($id);
    return $id;
}
function pn_pb_lead(int $cid, string $ref = 'kvartiry/test/'): int {
    $r = lead_accept(['kind' => 'viewing', 'name' => 'Анна', 'phone' => '+7 912 345-67-00', 'consent' => '1', 'hp' => '', 't0' => 1_000_000 - 30,
        'object_ref' => $ref, 'slot' => 'Завтра, вечер'], '7.7.7.7', 1_000_000, $cid);
    pn_ok($r['ok'], 'заявка принята: ' . ($r['error'] ?? ''));
    return (int) $r['id'];
}

pn_t('запись: «Перенести» — только своя, понятное время, не чаще 3 раз в час; подтверждённое время сбрасывается', function () {
    $c = pn_pb_fixture(); $l = pn_pb_lead($c);
    viewing_confirm($l, '2026-12-05T18:30', 1);
    pn_eq(viewing_move($c, $l, 'ок'), 'bad_slot', 'слишком коротко');
    pn_eq(viewing_move($c + 1, $l, 'Завтра, утро'), 'not_found', 'чужая запись');
    pn_eq(viewing_move($c, $l, '<b>Завтра, утро</b>'), 'ok');
    $row = pn_db()->query("select * from leads where id = $l")->fetch();
    pn_eq([$row['slot'], $row['viewing_at'], viewing_status($row)], ['bЗавтра, утро/b', null, 'requested'], 'без угловых скобок, время снова ждёт менеджера');
    pn_ok(str_contains((string) $row['note'], 'Клиент просит перенести просмотр'), 'в заметке менеджеру');
    pn_eq(viewing_move($c, $l, 'В выходные, день'), 'ok');
    pn_eq(viewing_move($c, $l, 'Сегодня, вечер'), 'ok');
    pn_eq(viewing_move($c, $l, 'Завтра, день'), 'often', 'четвёртый раз за час');
    viewing_cancel($c, $l, 1_000_000);
    pn_eq(viewing_move($c, $l, 'Завтра, день'), 'not_found', 'отменённую не переносим');
});
pn_t('запись: API переноса — 200 / 400 / 404, с заголовком X-CSRF', function () {
    $c = pn_pb_fixture(); $l = pn_pb_lead($c);
    pn_eq(pn_route('POST', "/api/me/viewings/$l/move", ['slot' => 'Завтра, утро'])[0], 403, 'без X-CSRF');
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    $r = pn_route('POST', "/api/me/viewings/$l/move", ['slot' => 'Завтра, утро']);
    pn_eq([$r[0], json_decode($r[2], true)['ok']], [200, true]);
    pn_eq(pn_route('POST', "/api/me/viewings/$l/move", ['slot' => ''])[0], 400);
    pn_eq(pn_route('POST', '/api/me/viewings/99999/move', ['slot' => 'Завтра, утро'])[0], 404);
    pn_eq(pn_route('POST', "/api/me/viewings/$l/move", ['slot' => ['x']])[0], 400, 'не строка — не падаем');
    unset($_SERVER['HTTP_X_CSRF']);
});
pn_t('запись: файл календаря — только подтверждённый просмотр и только хозяину; время в UTC, напоминание за 2 часа', function () {
    $apt = Repo::apartments()[0];
    $c = pn_pb_fixture(); $l = pn_pb_lead($c, 'kvartiry/' . $apt['slug'] . '/');
    pn_eq(viewing_ics($c, $l), null, 'время ещё не подтверждено');
    viewing_confirm($l, '2026-12-05T18:30', 1);
    $ics = viewing_ics($c, $l);
    pn_ok(str_starts_with($ics, "BEGIN:VCALENDAR\r\n") && str_ends_with($ics, "END:VCALENDAR\r\n"), 'формат и CRLF');
    pn_ok(str_contains($ics, "DTSTART:20261205T133000Z\r\n") && str_contains($ics, "DTEND:20261205T143000Z\r\n"), '18:30 Екатеринбург = 13:30 UTC, час');
    pn_ok(str_contains($ics, 'TRIGGER:-PT2H'), 'напоминание за 2 часа');
    if (trim((string) $apt['address']) !== '') pn_ok(str_contains(str_replace("\r\n ", '', $ics), 'LOCATION:Екатеринбург\, '), 'адрес дома');
    foreach (explode("\r\n", $ics) as $line) pn_ok(strlen($line) <= 75, 'строка не длиннее 75 байт: ' . $line);
    pn_eq(viewing_ics($c + 1, $l), null, 'чужому — нет');
    [$code, $h, $body] = pn_route('GET', "/kabinet/zapisi/$l/ics/");
    pn_eq([$code, $h['Content-Type'] ?? ''], [200, 'text/calendar; charset=utf-8']);
    pn_ok(str_contains($h['Content-Disposition'] ?? '', 'prosmotr-' . $l . '.ics') && $body === $ics, 'скачивается файлом');
    pn_eq(pn_route('GET', '/kabinet/zapisi/99999/ics/')[0], 404);
    pn_eq(pn_ics_text("a;b,c\\d\ne"), 'a\;b\,c\\\\d\ne', 'экранирование RFC 5545');
});
pn_t('запись: на странице — адрес, «Как доехать», «В календарь» (если время подтверждено), «Перенести»', function () {
    $apt = null;
    foreach (Repo::apartments() as $a) if (trim((string) $a['address']) !== '') { $apt = $a; break; }
    pn_ok($apt !== null, 'есть квартира с адресом');
    $c = pn_pb_fixture(); $l = pn_pb_lead($c, 'kvartiry/' . $apt['slug'] . '/');
    $html = pn_route('GET', '/kabinet/zapisi/')[2];
    pn_ok(str_contains($html, 'data-kb-move="' . $l . '"') || str_contains($html, 'aria-controls="kb-mv' . $l . '"'), '«Перенести»');
    pn_ok(!str_contains($html, "/kabinet/zapisi/$l/ics/"), 'без подтверждённого времени — без календаря');
    pn_ok(str_contains($html, 'class="kb-zaddr"') && str_contains($html, 'https://yandex.ru/maps/?text='), 'адрес и «Как доехать»');
    viewing_confirm($l, '2026-12-05T18:30', 1);
    $html = pn_route('GET', '/kabinet/zapisi/')[2];
    pn_ok(str_contains($html, 'href="/kabinet/zapisi/' . $l . '/ics/" download'), '«В календарь» — файл');
    pn_ok(preg_match('~<input[^>]*class="kb-move-date"~', $html) === 1, 'выбор даты в переносе');
    $home = pn_route('GET', '/kabinet/')[2];
    pn_ok(str_contains($home, "/kabinet/zapisi/$l/ics/") && str_contains($home, 'Перенести или отменить'), 'на главной кабинета — то же');
    $js = file_get_contents(__DIR__ . '/../public/assets/js/kabinet.js');
    pn_ok(str_contains($js, "api('viewings/' + ") && str_contains($js, "/move'"), 'kabinet.js отправляет перенос');
});

pn_t('«Вы смотрели»: квартиры с этого устройства — по порядку, только опубликованные, не больше 8, без входа', function () {
    pn_pb_fixture(); ClientAuth::logout(); ClientAuth::reset(); $_COOKIE = [];
    $ids = array_column(Repo::apartments(), 'id');
    [$a, $b, $d] = [$ids[2], $ids[0], $ids[1]];
    [$code, $h, $html] = pn_route('GET', '/kabinet/smotreli/?' . "ids=$a,$b,x,-1,$d");
    pn_eq([$code, $h['Cache-Control'] ?? ''], [200, 'no-store']);
    preg_match_all('~href="/kvartiry/([a-z0-9-]+)/"~', $html, $m);
    $slug = []; foreach (Repo::apartments() as $x) $slug[(int) $x['id']] = $x['slug'];
    pn_eq(array_values(array_unique($m[1])), [$slug[$a], $slug[$b], $slug[$d]], 'порядок просмотра');
    pn_db()->prepare('update apartments set published = 0 where id = ?')->execute([$b]);
    pn_ok(!str_contains(pn_route('GET', '/kabinet/smotreli/?' . "ids=$a,$b")[2], '/kvartiry/' . $slug[$b] . '/'), 'снятая — не показывается');
    pn_eq(pn_route('GET', '/kabinet/smotreli/?' . 'ids=abc')[2], '', 'мусор — пусто');
    pn_eq(pn_route('GET', '/kabinet/smotreli/?' . 'ids[]=1')[2], '', 'массив — пусто, без предупреждений');
    $many = implode(',', array_slice($ids, 0, 12));
    preg_match_all('~class="ap-card~', pn_route('GET', '/kabinet/smotreli/?' . "ids=$many")[2], $mm);
    pn_ok(count($mm[0]) <= 8, 'не больше 8');
    $disc = file_get_contents(__DIR__ . '/../app/templates/kabinet/_discover.php');
    pn_ok(str_contains($disc, 'data-kb-seen hidden') && str_contains($disc, 'data-kb-seen-l'), 'блок на главной приложения, скрыт, пока пусто');
    $page = file_get_contents(__DIR__ . '/../public/assets/js/page.js');
    pn_ok(str_contains($page, 'pn_seen') && str_contains(file_get_contents(__DIR__ . '/../app/templates/apartment.php'), 'data-pn-seen='), 'страница квартиры запоминает просмотр');
});

pn_t('каталог: несколько вариантов комнат — выбор в шторке, «1,2» в ссылке; в подборке по комнатам выбора нет', function () {
    pn_test_db();
    $apts = Repo::apartments();
    $rooms = pn_ct_rooms_ui('all', $apts);
    pn_ok(count($rooms) > 1 && max($rooms) <= 4, 'варианты из данных, 4+ — одной кнопкой');
    pn_eq(pn_ct_rooms_ui('rooms', $apts), [], 'на странице «2-комнатные» выбора нет');
    pn_eq(pn_ct_rooms_ui('all', array_slice(array_values(array_filter($apts, fn($a) => (int) $a['rooms'] === 1)), 0, 3)), [], 'один вариант — выбора нет');
    $html = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($html, 'data-ct-rooms') && substr_count($html, 'data-ct-room=') === count($rooms), 'кнопки комнат в шторке');
    pn_ok(str_contains($html, 'class="ct-f ct-rmf pa-only"'), 'только в приложении');
    $two = count(array_filter($apts, fn($a) => in_array(min(4, (int) $a['rooms']), [1, 2], true)));
    $shown = pn_route('GET', '/kvartiry/?' . 'r=1,2')[2];
    pn_eq(preg_match_all('~<article class="ct-card~', $shown), $two, 'комнаты из ссылки отбирает сервер');
    pn_ok(str_contains($shown, 'name="r" value="1,2" data-ct-rooms') && !str_contains($shown, 'name="r" value="1,2" data-ct-extra'), 'комнаты из ссылки — в поле выбора, без второго поля r');
    $js = file_get_contents(__DIR__ . '/../public/assets/js/catalog.js');
    pn_ok(str_contains($js, "k.r && k.r.length && !k.r.includes(Math.min(4, +d.r))"), 'фильтр в браузере — по списку комнат');
    pn_ok(str_contains($js, "roomsIn.value.split(',').some(x => !roomsPre.includes(x))") && str_contains($js, "roomsIn.value = ''; setTimeout(roomsSync, 0);"), 'другие комнаты — загрузка заново; сброс очищает выбор');
    $css = file_get_contents(__DIR__ . '/../public/assets/css/appscreens.css');
    pn_ok(str_contains($css, '.pn-app .ct-rch{display:flex;'), 'кнопки — в стилях приложения');
});

pn_t('сравнение: площадь, кухня, этаж, район; на телефоне — две колонки', function () {
    pn_test_db();
    $a = null; foreach (Repo::apartments() as $x) if (!empty($x['kitchen_area'])) { $a = $x; break; }
    if ($a) pn_eq(pn_item_proto($a)['k'], pn_num($a['kitchen_area']), 'кухня в данных главной');
    $js = file_get_contents(__DIR__ . '/../src/js/04-sravnenie-i-izbrannoe.js');
    foreach (['Площадь', 'Кухня', 'Этаж', 'Район', 'ctab-w', '--n:'] as $w) pn_ok(str_contains($js, $w), "в таблице: $w");
    $css = file_get_contents(__DIR__ . '/../public/assets/css/site.css');
    pn_ok(str_contains($css, 'repeat(var(--n,2),calc(50% - 6px))'), 'на телефоне по две квартиры на экран');
});

pn_t('дома в избранном: список, слияние, не больше 30, скрытый проект не показывается', function () {
    $c = pn_pb_fixture();
    $hs = array_column(Repo::houses(), 'slug');
    pn_ok(count($hs) >= 2, 'есть проекты');
    pn_eq(fav_house_toggle($c, $hs[0], true), [$hs[0]]);
    pn_eq(fav_house_toggle($c, $hs[0], true), [$hs[0]], 'без дубля');
    pn_eq(fav_house_toggle($c, 'net-takogo', true), [$hs[0]], 'нет такого проекта');
    pn_eq(fav_house_toggle($c, '../x', true), [$hs[0]], 'не адрес проекта');
    $m = fav_house_merge($c, [$hs[1], $hs[0], 5, ['x'], 'NOPE']);
    sort($m); $want = [$hs[0], $hs[1]]; sort($want);
    pn_eq($m, $want, 'слияние без дублей и мусора');
    pn_eq(fav_house_toggle($c, $hs[0], false), [$hs[1]]);
    pn_db()->prepare('update houses set published = 0 where slug = ?')->execute([$hs[1]]);
    pn_eq(fav_houses($c), [], 'снятый проект не показывается');
    pn_eq(fav_list($c), [], 'квартиры не задеты');
    pn_eq(count(fav_house_slugs(array_map(fn($i) => "p-$i", range(1, 50)))), PN_HFAV_MAX, 'не больше 30 с устройства');
});
pn_t('дома в избранном: API, страница «Избранное» клиента и гостя', function () {
    $c = pn_pb_fixture();
    $h = Repo::houses()[0];
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    $j = json_decode(pn_route('POST', '/api/me/favorites', ['house' => $h['slug'], 'on' => 1])[2], true);
    pn_eq($j['houses'], [$h['slug']]);
    pn_eq(json_decode(pn_route('POST', '/api/me/favorites', ['house' => ['x'], 'on' => 1])[2], true)['houses'], [$h['slug']], 'не строка — не падаем');
    pn_eq(json_decode(pn_route('GET', '/api/me/favorites')[2], true)['houses'], [$h['slug']]);
    $apt = Repo::apartments()[0]['id'];
    $j = json_decode(pn_route('POST', '/api/me/favorites/merge', ['ids' => [$apt], 'houses' => [$h['slug']]])[2], true);
    pn_eq([$j['ids'], $j['houses']], [[$apt], [$h['slug']]], 'слияние квартир и домов одним запросом');
    $html = pn_route('GET', '/kabinet/izbrannoe/')[2];
    pn_ok(str_contains($html, 'Проекты домов') && str_contains($html, 'data-kb-hfav="' . $h['slug'] . '"') && str_contains($html, 'data-kb-unhfav="' . $h['slug'] . '"'), 'блок домов у клиента');
    pn_ok(str_contains($html, 'href="/doma/' . $h['slug'] . '/"') && str_contains($html, 'тёплый контур'), 'ссылка на проект и цена');
    unset($_SERVER['HTTP_X_CSRF']); ClientAuth::logout(); ClientAuth::reset(); $_COOKIE = [];
    $g = pn_route('GET', '/kabinet/izbrannoe/?' . 'h=' . $h['slug'] . ',zzz,' . strtoupper($h['slug']))[2];
    pn_ok(str_contains($g, 'data-kb-unhfav-local="' . $h['slug'] . '"') && substr_count($g, 'data-kb-hfav=') === 1, 'гость: проект с телефона, мусор отброшен');
    pn_ok(str_contains(pn_route('GET', '/kabinet/izbrannoe/?' . 'h[]=x')[2], 'Пока пусто'), 'массив в h — пусто, без предупреждений');
});
pn_t('дома в избранном: ♡ на странице проекта в приложении и на карточках; синхронизация и выход', function () {
    pn_test_db();
    $h = Repo::houses()[0];
    $bar = pn_app_chrome('/doma/' . $h['slug'] . '/', 'Дом', null, ['client' => null]);
    pn_ok(str_contains($bar, 'data-hfav="' . $h['slug'] . '"') && str_contains($bar, 'data-share'), '♡ и «Поделиться» на панели');
    pn_ok(!str_contains(pn_app_chrome('/doma/', 'Дома', null, ['client' => null]), 'data-hfav='), 'на списке проектов на панели ♡ нет');
    $card = pn_render('dm_card', ['h' => $h, 'warm' => 95000]);
    pn_ok(str_contains($card, 'class="ib fav dm-fav pa-only" data-hfav="' . $h['slug'] . '"'), '♡ на карточке — только в приложении');
    $sh = file_get_contents(__DIR__ . '/../public/assets/js/shell.js');
    pn_ok(str_contains($sh, "closest('[data-hfav]')") && str_contains($sh, "localStorage.setItem('pn_hfav'"), 'shell.js: сердечко проекта');
    $sync = file_get_contents(__DIR__ . '/../public/assets/js/kbsync.js');
    pn_ok(str_contains($sync, "key: 'pn_hfav'") && str_contains($sync, "field: 'houses'"), 'kbsync.js: проекты — в аккаунт');
    $kb = file_get_contents(__DIR__ . '/../public/assets/js/kabinet.js');
    pn_eq(substr_count($kb, "localStorage.removeItem('pn_hfav')"), 2, 'выход и удаление аккаунта очищают проекты на устройстве');
    pn_ok(str_contains($kb, "api('favorites/merge'"), '«Избранное» кабинета само забирает отмеченное до входа');
    $ap = file_get_contents(__DIR__ . '/../public/assets/js/appshell.js');
    pn_ok(str_contains($ap, "'h=' + hs.join(',')"), 'вкладка «Избранное» гостя — с проектами');
});
