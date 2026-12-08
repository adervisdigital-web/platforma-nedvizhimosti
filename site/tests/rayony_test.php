<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';   // pn_auth_fixture()
// 05.12, план улучшений №14: свои описания районов для страниц «Квартиры в районе …» (вместо одной строки из цифр) — черновики на проверку
// заказчику. Черновик на сайте не виден, пока в админке («Районы») не отмечено «Опубликовать».
pn_t('районы: черновики описаний для районов из данных — все скрыты, на странице района их нет', function () {
    pn_test_db();
    $rows = pn_db()->query('select name, published, length(body) as n from districts order by name')->fetchAll();
    $names = array_column($rows, 'name');
    foreach (['Академический', 'Ботанический', 'ВИЗ', 'Пионерский', 'Старая Сортировка', 'Уралмаш', 'Центр', 'Широкая речка', 'Юго-Западный'] as $d)
        pn_ok(in_array($d, $names, true), "черновик «{$d}»");
    pn_eq(array_sum(array_column($rows, 'published')), 0, 'все — черновики');
    pn_ok(min(array_column($rows, 'n')) > 300, 'не пустые');
    $h = pn_route('GET', '/kvartiry/rayon/uralmash/')[2];
    pn_ok(!str_contains($h, 'О районе'), 'черновик не показан');
    pn_eq(pn_district_html('Уралмаш'), '', 'текст района — только опубликованный');
});
pn_t('районы: опубликованное описание — блок «О районе» на странице района, текст экранирован', function () {
    pn_test_db();
    pn_db()->prepare('update districts set published = 1, body = ? where name = ?')->execute(["Первый абзац <script>x</script>.\n\n## Транспорт\n\n- метро рядом", 'Уралмаш']);
    $h = pn_route('GET', '/kvartiry/rayon/uralmash/')[2];
    pn_ok(str_contains($h, 'О районе Уралмаш') && str_contains($h, '<p>Первый абзац &lt;script&gt;'), 'блок и абзац');
    pn_ok(str_contains($h, '<h3>Транспорт</h3>') && str_contains($h, '<li>метро рядом</li>'), 'подзаголовок и список');
    [$c, , $h2] = pn_route('GET', '/kvartiry/rayon/' . pn_slug('ВИЗ') . '/');
    pn_ok($c === 200 && !str_contains($h2, 'О районе'), 'у другого района — нет');
    pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'О районе'), 'в общем каталоге — нет');
});
pn_t('районы: раздел админки — список, правка, публикация', function () {
    pn_auth_fixture(); Auth::login('mgr', 'пароль-менеджера');
    [$c, , $h] = pn_route('GET', '/admin/districts');
    pn_eq($c, 200); pn_ok(str_contains($h, 'Академический') && str_contains($h, 'Районы'), 'список');
    pn_ok(str_contains(pn_route('GET', '/admin/overview')[2], 'admin/districts'), 'пункт меню');
    $id = (int) pn_db()->query("select id from districts where name = 'ВИЗ'")->fetchColumn();
    [$c] = pn_route('POST', "/admin/districts/$id", ['name' => 'ВИЗ', 'body' => 'Проверенный текст про ВИЗ.', 'published' => '1', '_csrf' => csrf_token()]);
    pn_eq($c, 302);
    pn_eq(pn_db()->query("select body || '|' || published from districts where id = $id")->fetchColumn(), 'Проверенный текст про ВИЗ.|1');
    pn_ok(str_contains(pn_district_html('ВИЗ'), 'Проверенный текст про ВИЗ.'), 'на сайте');
});
