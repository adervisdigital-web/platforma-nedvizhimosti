<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12, план улучшений №2: новые фильтры каталога — «Метро до 1 км» и «Школа до 500 м» (по «Что рядом» у ЖК), этаж (не первый / не последний),
// срок сдачи (сдан или до конца года), сортировка «Сначала новые». Сервер (pn_ct_filter, большой каталог) и браузер (catalog.js по data-*) — одинаково.
function pn_cf_apts(): array {
    $a = fn(int $id, string $zk, int $fl, int $fls, int $due, string $m = 'new') => ['id' => $id, 'complex' => $zk, 'district' => 'Центр', 'address' => '', 'price' => 5e6, 'area' => 40,
        'rooms' => 1, 'finish' => 'with', 'market' => $m, 'due' => $due, 'floor' => $fl, 'floors' => $fls, 'slug' => "a$id"];
    return [$a(1, 'ЖК Близко', 1, 10, 0), $a(2, 'ЖК Близко', 10, 10, 202706), $a(3, 'ЖК Далеко', 5, 10, 202803), $a(4, '', 3, 5, 0, 'secondary')];
}
function pn_cf_cx(): array {
    return ['ЖК Близко' => ['name' => 'ЖК Близко', 'slug' => 'blizko', 'nearby' => json_encode(['metro' => ['n' => 1, 'm' => 800, 'name' => 'Динамо'], 'school' => ['n' => 2, 'm' => 300, 'name' => 'Школа']])],
        'ЖК Далеко' => ['name' => 'ЖК Далеко', 'slug' => 'daleko', 'nearby' => json_encode(['metro' => ['n' => 1, 'm' => 2200, 'name' => 'Ботаническая'], 'school' => ['n' => 1, 'm' => 900, 'name' => 'Школа']])]];
}
function pn_cf_ids(array $q): array { return array_map(fn($a) => $a['id'], pn_ct_filter(pn_cf_apts(), $q, pn_cf_cx())); }

pn_t('фильтры: метро до 1 км и школа до 500 м — по данным ЖК; без данных (вторичка без ЖК) — не подходит', function () {
    pn_test_db();
    pn_eq(pn_cf_ids(['metro' => '1']), [1, 2]);
    pn_eq(pn_cf_ids(['school' => '1']), [1, 2]);
});
pn_t('фильтры: этаж не первый / не последний / ни то ни другое; срок сдачи — сдан или до конца года', function () {
    pn_test_db();
    pn_eq(pn_cf_ids(['fl' => 'nf']), [2, 3, 4]);
    pn_eq(pn_cf_ids(['fl' => 'nl']), [1, 3, 4]);
    pn_eq(pn_cf_ids(['fl' => 'nfnl']), [3, 4]);
    pn_eq(pn_cf_ids(['due' => '2027']), [1, 2, 4]);
    pn_eq(pn_cf_ids(['due' => '2028']), [1, 2, 3, 4]);
    pn_eq(array_map(fn($a) => $a['id'], pn_ct_sort(pn_cf_apts(), 'new')), [4, 3, 2, 1], 'сначала новые');
});
pn_t('фильтры: в каталоге — поля, сортировка «Сначала новые», данные карточек для браузера; в сохранённом поиске — подписи', function () {
    pn_test_db();
    $z = array_values(pn_complexes_full())[0];
    pn_db()->prepare('update complexes set nearby = ? where slug = ?')->execute([json_encode(['metro' => ['n' => 1, 'm' => 800, 'name' => 'Динамо'], 'school' => ['n' => 1, 'm' => 300, 'name' => '']]), $z['slug']]);
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($h, 'name="metro"') && str_contains($h, 'name="school"') && str_contains($h, 'name="fl"') && str_contains($h, 'name="due"'), 'поля');
    pn_ok(str_contains($h, '<option value="new">Сначала новые</option>'), 'сортировка');
    pn_ok(preg_match('~data-metro="800"[^>]*data-school="300"~', $h) === 1 && str_contains($h, 'data-fl="') && str_contains($h, 'data-due="') && str_contains($h, 'data-id="'), 'data-*');
    $t = search_title('kvartiry/', 'metro=1&school=1&fl=nfnl&due=2027', search_ctx());
    pn_ok(str_contains($t, 'метро до 1 км') && str_contains($t, 'школа до 500 м') && str_contains($t, 'не первый и не последний этаж') && str_contains($t, 'сдача до конца 2027'), $t);
});
