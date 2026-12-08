<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_client(), pn_as_manager()
// 04.12, «что улучшить» №7: ход строительства на странице ЖК. Менеджер в админке («Ход стройки») добавляет отчёт: ЖК, месяц, что сделано, фото;
// на странице ЖК — лента отчётов (новые сверху, фото на весь экран), у квартиры — ссылка «Ход стройки». У кого квартира этого ЖК в избранном —
// уведомление о новых фото (раз в час, днём; за раз — один отчёт на ЖК, даже если загрузили историю за год).
const PN_PG_T0 = 1796886000;   // 2026-12-10 07:00 UTC = 12:00 в Екатеринбурге
function pn_pg_zhk(): array {   // ЖК, в котором есть опубликованные квартиры, + одна из них
    foreach (pn_complexes_full() as $c) foreach (Repo::apartments() as $a) if ($a['complex'] === $c['name']) return [$c, $a];
    throw new Exception('нет ЖК с квартирами');
}
function pn_pg_cid(array $z): int { $st = pn_db()->prepare('select id from complexes where slug = ?'); $st->execute([$z['slug']]); return (int) $st->fetchColumn(); }
function pn_pg_add(int $cid, string $period, string $note = '', int $pub = 1, array $photos = ['kv_empty', 'zhk']): int {
    pn_db()->prepare('insert into complex_progress(complex_id, period, note, photos, published) values (?,?,?,?,?)')->execute([$cid, $period, $note, json_encode($photos), $pub]);
    return (int) pn_db()->lastInsertId();
}

pn_t('ход стройки: раздел админки — новый отчёт (ЖК, месяц из списка, текст, фото); без ЖК и месяца — нельзя', function () {
    pn_deal_fixture(); pn_as_manager(); [$z] = pn_pg_zhk(); $cid = pn_pg_cid($z);
    [$c, , $h] = pn_route('GET', '/admin/progress/new');
    pn_ok($c === 200 && str_contains($h, 'name="period"') && str_contains($h, 'name="complex_id"'), 'форма');
    $month = gmdate('Y-m', pn_now());
    pn_ok(str_contains($h, 'value="' . $month . '"'), 'текущий месяц в списке');
    pn_ok(str_contains(pn_route('GET', '/admin/overview')[2], 'cp-nav-progress'), 'пункт меню');
    [$c] = pn_route('POST', '/admin/progress/new', ['do' => 'save', 'complex_id' => '', 'period' => '', 'note' => 'x', '_csrf' => csrf_token()]);
    pn_eq([$c, (int) pn_db()->query('select count(*) from complex_progress')->fetchColumn()], [200, 0], 'ошибки — форма снова, ничего не сохранено');
    [$c] = pn_route('POST', '/admin/progress/new', ['do' => 'save', 'complex_id' => (string) $cid, 'period' => $month, 'note' => 'Залили фундамент второй секции.',
        'photos' => ['kv_empty'], 'published' => '1', '_csrf' => csrf_token()]);
    pn_eq($c, 302);
    $r = pn_db()->query('select * from complex_progress')->fetch();
    pn_eq([(int) $r['complex_id'], $r['period'], $r['note'], json_decode($r['photos'], true), (int) $r['published']], [$cid, $month, 'Залили фундамент второй секции.', ['kv_empty'], 1]);
    pn_eq(pn_route('GET', '/admin/progress')[0], 200, 'список');
});
pn_t('ход стройки: на странице ЖК — опубликованные отчёты, новые сверху, месяц словами, текст экранирован; нет отчётов — нет раздела', function () {
    pn_deal_fixture(); [$z] = pn_pg_zhk(); $cid = pn_pg_cid($z);
    pn_ok(!str_contains(pn_route('GET', '/' . $z['path'])[2], 'id="progress"'), 'без отчётов раздела нет');
    pn_pg_add($cid, '2026-10', 'Каркас <b>до 12 этажа</b>.');
    pn_pg_add($cid, '2026-11', 'Кровля и окна.');
    pn_pg_add($cid, '2026-12', 'Черновик — ещё не публикуем.', 0);
    $h = pn_route('GET', '/' . $z['path'])[2];
    pn_ok(str_contains($h, 'id="progress"') && str_contains($h, 'Ход строительства'), 'раздел');
    pn_ok(strpos($h, 'Ноябрь 2026') !== false && strpos($h, 'Ноябрь 2026') < strpos($h, 'Октябрь 2026'), 'новые сверху');
    pn_ok(!str_contains($h, 'Декабрь 2026') && !str_contains($h, 'Черновик — ещё'), 'неопубликованный не виден');
    pn_ok(str_contains($h, 'Каркас &lt;b&gt;до 12 этажа&lt;/b&gt;.'), 'текст экранирован');
    pn_ok(substr_count($h, 'data-prog-img') === 4, 'фото обоих отчётов');
});
pn_t('ход стройки: у квартиры этого ЖК — ссылка «Ход стройки» на раздел ЖК с последним месяцем', function () {
    pn_deal_fixture(); [$z, $a] = pn_pg_zhk(); $cid = pn_pg_cid($z);
    pn_pg_add($cid, '2026-11', 'Кровля.');
    $h = pn_route('GET', "/kvartiry/{$a['slug']}/")[2];
    pn_ok(str_contains($h, 'href="' . $z['path'] . '#progress"') && str_contains($h, 'ноябрь 2026'), 'ссылка с месяцем');
});
pn_t('ход стройки: уведомление тем, у кого квартира ЖК в избранном — один раз, за раз один отчёт на ЖК; черновик и ночь — нет', function () {
    [$a, $b] = pn_deal_fixture(); [$z, $apt] = pn_pg_zhk(); $cid = pn_pg_cid($z);
    fav_toggle($a, (int) $apt['id'], true);
    pn_pg_add($cid, '2026-12', 'Черновик', 0);
    pn_eq(progress_notify_run(PN_PG_T0), 0, 'неопубликованный — нет');
    pn_pg_add($cid, '2026-09', 'Старый'); pn_pg_add($cid, '2026-10', 'Старый 2'); pn_pg_add($cid, '2026-11', 'Кровля и окна.');
    pn_eq(progress_notify_run(PN_PG_T0 + 11 * 3600), 0, 'ночью — нет');
    pn_eq(progress_notify_run(PN_PG_T0), 1, 'одно уведомление на клиента и ЖК');
    $n = pn_db()->query("select * from notifications where kind = 'progress'")->fetchAll();
    pn_eq([count($n), (int) $n[0]['client_id'], $n[0]['link']], [1, $a, '/' . $z['path'] . '#progress']);
    pn_ok(str_contains($n[0]['title'], $z['name']) && str_contains($n[0]['body'], 'Ноябрь 2026') && str_contains($n[0]['body'], 'Кровля и окна.'), $n[0]['title'] . ' / ' . $n[0]['body']);
    pn_eq(progress_notify_run(PN_PG_T0 + 60), 0, 'повторно — нет');
    pn_db()->exec('update complex_progress set published = 1');
    pn_eq(progress_notify_run(PN_PG_T0 + 120), 1, 'черновик опубликовали — новый отчёт');
    pn_eq((int) pn_db()->query("select count(*) from notifications where kind = 'progress' and client_id = $b")->fetchColumn(), 0, 'без избранного в ЖК — нет');
});
