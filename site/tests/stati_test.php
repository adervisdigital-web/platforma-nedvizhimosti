<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_as_manager()
// 05.12, «что улучшить на сайте» №4: статьи для поиска (/stati/, /stati/<slug>/). Ведутся в админке («Статьи»); пять черновиков —
// скрыты, пока заказчик не проверит факты и не отметит «Опубликовать». Разметка текста: «## » — подзаголовок, «- » и «1. » — списки,
// **жирный**, [текст](/kvartiry/) — ссылка (свои — относительные, через <base>; внешние — только https). Всё остальное экранируется.
function pn_ar_fixture(): void { pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }

pn_t('статьи: пять черновиков — скрыты; нет опубликованных — /stati/ 404, в подвале и sitemap ничего', function () {
    pn_ar_fixture();
    pn_eq([(int) pn_db()->query('select count(*) from articles')->fetchColumn(), (int) pn_db()->query('select count(*) from articles where published = 1')->fetchColumn()], [5, 0]);
    pn_eq(pn_route('GET', '/stati/')[0], 404);
    $slug = pn_db()->query('select slug from articles limit 1')->fetchColumn();
    pn_eq(pn_route('GET', "/stati/$slug/")[0], 404, 'черновик не открывается');
    pn_ok(!str_contains(pn_route('GET', '/kvartiry/')[2], 'href="stati/"'), 'подвал');
    pn_ok(!str_contains(pn_route('GET', '/sitemap.xml')[2], 'stati/'), 'sitemap');
});
pn_t('статьи: опубликованная — в списке, своя страница (подзаголовки, списки, ссылки, экранирование), JSON-LD, подвал, sitemap', function () {
    pn_ar_fixture();
    pn_db()->exec("insert into articles(slug, title, lead, body, published, created_at, updated_at) values ('test-statya', 'Как выбрать квартиру', 'Коротко о главном',
        '## Первый шаг' || char(10) || char(10) || 'Смотрите **документы** и [каталог](/kvartiry/), а ещё [наш.дом.рф](https://наш.дом.рф/) и [плохая](javascript:alert(1)).' || char(10) || char(10) ||
        '- раз' || char(10) || '- два' || char(10) || char(10) || '1. первый' || char(10) || '2. второй' || char(10) || char(10) || '<script>alert(1)</script>', 1, datetime('now'), datetime('now'))");
    [$c, , $h] = pn_route('GET', '/stati/');
    pn_ok($c === 200 && str_contains($h, 'Как выбрать квартиру') && str_contains($h, 'href="stati/test-statya/"'), 'список');
    [$c, , $h] = pn_route('GET', '/stati/test-statya/');
    pn_eq($c, 200);
    pn_ok(str_contains($h, '<h1') && str_contains($h, 'Как выбрать квартиру') && str_contains($h, '<h2>Первый шаг</h2>'), 'заголовки');
    pn_ok(str_contains($h, '<b>документы</b>') && str_contains($h, '<a href="kvartiry/">каталог</a>'), 'жирный и своя ссылка относительная');
    pn_ok(str_contains($h, 'href="https://наш.дом.рф/" target="_blank" rel="noopener"') && !str_contains($h, 'javascript:'), 'внешняя https, javascript — нет');
    pn_ok(str_contains($h, '<ul><li>раз</li><li>два</li></ul>') && str_contains($h, '<ol><li>первый</li><li>второй</li></ol>'), 'списки');
    pn_ok(!str_contains($h, '<script>alert(1)') && str_contains($h, '&lt;script&gt;'), 'экранирование');
    pn_ok(str_contains($h, '"@type":"Article"'), 'JSON-LD');
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], 'href="stati/"'), 'подвал: «Статьи»');
    pn_ok(str_contains(pn_route('GET', '/sitemap.xml')[2], 'stati/test-statya/'), 'sitemap');
    pn_eq(pn_route('GET', '/stati/net-takoy/')[0], 404);
});
pn_t('статьи: раздел админки — список и новая статья; адрес из заголовка, если не задан', function () {
    pn_ar_fixture(); pn_deal_fixture(); pn_as_manager();
    pn_ok(str_contains(pn_route('GET', '/admin/articles')[2], 'Как проверить застройщика'), 'черновики в списке');
    pn_ok(str_contains(pn_route('GET', '/admin/overview')[2], 'cp-nav-articles'), 'пункт меню');
    [$c] = pn_route('POST', '/admin/articles/new', ['do' => 'save', 'title' => 'Ипотека без взноса', 'slug' => '', 'lead' => 'Кратко', 'body' => 'Текст статьи.', '_csrf' => csrf_token()]);
    pn_eq($c, 302);
    pn_eq(pn_db()->query("select slug from articles where title = 'Ипотека без взноса'")->fetchColumn(), 'ipoteka-bez-vznosa');
});
// Проверка 06.12: своя ссылка «/путь» выводится относительной (ltrim «/») — «/javascript:…» превращалась в настоящую javascript:-ссылку,
// «/data:…» — в data:, «/\host» — в ссылку на чужой сайт. Своя ссылка — только путь без «:» и «\».
pn_t('статьи: «/javascript:», «/data:», «/\host» — не ссылки; обычные свои и https — как были', function () {
    foreach (['/javascript:alert%281%29', '/data:text/html,x', '/\evil.example/x', '/JavaScript:alert(1)'] as $u) {
        $h = pn_article_inline("[жми]($u)");
        pn_ok(!str_contains($h, '<a '), "$u → $h");
        pn_ok(str_contains($h, 'жми'), 'текст ссылки остаётся');
    }
    pn_eq(pn_article_inline('[каталог](/kvartiry/rayon/akademicheskiy/?r=2#list)'), '<a href="kvartiry/rayon/akademicheskiy/?r=2#list">каталог</a>');
    pn_eq(pn_article_inline('[ипотека](/ipoteka/)'), '<a href="ipoteka/">ипотека</a>');
    pn_eq(pn_article_inline('[квартиры](/kvartiry/?q=Академический)'), '<a href="kvartiry/?q=Академический">квартиры</a>', 'кириллица в поиске');
    pn_ok(str_contains(pn_article_inline('[банк](https://example.com/a?b=1)'), 'href="https://example.com/a?b=1" target="_blank" rel="noopener"'), 'внешняя https');
});
