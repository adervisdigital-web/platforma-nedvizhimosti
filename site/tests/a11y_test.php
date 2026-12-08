<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 06.12, проверка доступности (клавиатура, экранный диктор) ключевых сценариев: окно заявки, вход в кабинет, чат, шторка фильтров
// в приложении, просмотр фото, ссылка «Перейти к содержанию». Поведение проверено в Chrome (CDP: Enter/Tab/Esc, дерево доступности);
// здесь — чтобы правки не потерялись.
function pn_a11y_js(string $f): string { return (string) file_get_contents(pn_config()['root'] . '/' . $f); }

pn_t('доступность: «Перейти к содержанию» — первая ссылка страницы; на подстранице с <base> — текущий адрес с параметрами', function () {
    pn_test_db(); $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
    $keep = $_SERVER['QUERY_STRING'] ?? null; $_SERVER['QUERY_STRING'] = 'r=2';
    $h = pn_route('GET', '/kvartiry/?r=2')[2];
    if ($keep === null) unset($_SERVER['QUERY_STRING']); else $_SERVER['QUERY_STRING'] = $keep;
    pn_ok(str_contains($h, '<a class="skipto" href="kvartiry/?r=2#main">Перейти к содержанию</a>'), 'подстраница');
    pn_ok(str_contains($h, '<main class="pg-m w" id="main" tabindex="-1">'), 'цель ссылки');
    pn_ok(strpos($h, 'class="skipto"') < strpos($h, '<header'), 'до шапки');
    $m = pn_render('main_open');
    pn_ok(str_contains($m, '<main id="main" tabindex="-1">'), 'главная: цель ссылки');
});
pn_t('доступность: окно заявки — ошибка объявляется (role=alert), поле помечено aria-invalid и описано текстом ошибки', function () {
    $js = pn_a11y_js('public/assets/js/lead.js');
    pn_ok(str_contains($js, 'id="lqN" role="alert"'), 'role=alert');
    pn_ok(str_contains($js, "setAttribute('aria-invalid', 'true')") && str_contains($js, "setAttribute('aria-describedby', 'lqN')"), 'aria-invalid + describedby');
});
pn_t('доступность: вход в кабинет — после ошибки фокус на поле (не в начало страницы), поле помечено', function () {
    $js = pn_a11y_js('public/assets/js/kabinet.js');
    pn_ok(str_contains($js, "r.error === 'phone' ? phoneI : r.error === 'consent' ? consentI"), 'поле по коду ошибки');
    pn_ok(str_contains($js, "field.setAttribute('aria-invalid', 'true')") && str_contains($js, 'if (!fld) btn.focus()'), 'aria-invalid, фокус на кнопке без поля');
});
pn_t('доступность: чат — закрыли, фокус туда, откуда открыли (главная и подстраницы)', function () {
    foreach (['src/js/10-pomoshchnik-24-7-na-makete-otvety-po-got.js', 'public/assets/js/shell.js'] as $f)
        pn_ok(str_contains(pn_a11y_js($f), 'chatFrom = document.activeElement'), $f);
});
pn_t('доступность: шторка фильтров в приложении и просмотр фото — остальное inert, фокус возвращается', function () {
    $c = pn_a11y_js('public/assets/js/catalog.js');
    pn_ok(str_contains($c, 'sheetModal(o)') && str_contains($c, 'sib.inert = true') && str_contains($c, 'sib !== shade'), 'шторка: inert, затемнение — нет');
    $p = pn_a11y_js('public/assets/js/page.js');
    pn_ok(str_contains($p, 'c.inert = true') && str_contains($p, 'inertL.forEach(c => { c.inert = false; })'), 'просмотр фото');
});
