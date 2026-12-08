<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Кабинет в дизайне сайта и ссылки сайта на кабинет (2026-12-02): шапка-капсула с полным логотипом, подвал «Ставим точку.»,
// главная — сделка/табло или плитки «с чего начать»; на главной сайта — снимки настоящего кабинета вместо демо, «Войти»/«Кабинет».

function pn_kbd_fixture(bool $login = false): ?int {                            // как pn_kb_fixture в cabinet_pages_test.php
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000; unset($_SERVER['HTTP_X_CSRF']);
    if (!$login) return null;
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id);
    return $id;
}

pn_t('кабинет: полный логотип, «На сайт», подвал «Ставим точку.» с реквизитами и политикой', function () {
    pn_kbd_fixture(true);
    $html = pn_route('GET', '/kabinet/')[2];
    pn_ok(str_contains($html, '<b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small>'), 'логотип как на сайте');
    pn_ok(str_contains($html, 'class="kb-site" href="/"'), 'ссылка «На сайт»');
    pn_ok(str_contains($html, 'class="kb-foot"') && str_contains($html, 'Ставим точку'), 'подвал сайта');
    pn_ok(str_contains($html, 'ИНН ') && str_contains($html, 'href="/privacy/"'), 'реквизиты и политика в подвале');
    pn_ok(!preg_match('~(src|srcset)="(uploads|assets)/~', $html), 'в кабинете нет <base> — пути картинок от корня');
});
pn_t('вход: справа — что внутри кабинета (фото от корня), подвал есть', function () {
    pn_kbd_fixture();
    $html = pn_route('GET', '/kabinet/vhod/')[2];
    pn_ok(str_contains($html, 'class="kb-lvis"') && str_contains($html, 'src="/assets/img/ekb_dusk-960.webp"'), 'панель с фото');
    pn_ok(str_contains($html, 'Ставим точку'), 'подвал');
    pn_ok(!str_contains($html, 'kb-tabs'), 'без входа нижнего меню нет');
});
pn_t('главная кабинета без сделки — плитки «с чего начать»; со сделкой — тёмный блок, этапы по сегментам, табло', function () {
    $id = pn_kbd_fixture(true);
    $html = pn_route('GET', '/kabinet/')[2];
    pn_ok(str_contains($html, 'class="kb-tiles pa-web"') && str_contains($html, 'href="/doma/"'), 'плитки без сделки (в браузере; в приложении — разделы «Главной»)');
    pn_ok(!str_contains($html, 'kb-dhero'), 'блока сделки нет');
    $d = deal_create($id, 'remont', 'Ремонт квартиры', '', 'ул. Амундсена, 1', null);
    payments_split($d, 900000, '2030-01-15', 3);
    ClientAuth::reset();
    $html = pn_route('GET', '/kabinet/')[2];
    pn_ok(str_contains($html, 'kb-dhero') && !str_contains($html, 'class="kb-tiles"'), 'блок сделки вместо плиток');
    pn_eq(substr_count($html, '<li class="is-'), 6, 'шкала: сегмент на каждый из 6 этапов ремонта');
    pn_ok(str_contains($html, 'Следующий платёж') && str_contains($html, '300 000 ₽') && str_contains($html, 'Оплачено'), 'табло платежей');
});
pn_t('табло сделки: акт ждёт подтверждения — выделенная плитка; без платежей — только документы', function () {
    $id = pn_kbd_fixture(true);
    $d = deal_get(deal_create($id, 'remont', 'Ремонт', '', '', null));
    $st = pn_kb_deal_stats($d);
    pn_eq(array_column($st, 0), ['Документы'], 'без платежей и актов');
    $d['files'][] = ['act_state' => 'pending']; $d['files'][] = ['act_state' => 'confirmed'];
    $st = pn_kb_deal_stats($d);
    pn_eq([$st[0][0], $st[0][1], $st[0][2], $st[0][3]], ['Ждут вашего подтверждения', '1', 'акт', true]);
    pn_eq($st[1][1], '1', 'подтверждённый акт — среди документов');
});
pn_t('рабочий сайт: «Кабинет» в меню — гость на вход, вошедший в кабинет; демо-файла kabinet.html нет нигде', function () {
    pn_kbd_fixture();
    $html = pn_route('GET', '/')[2];
    pn_ok(!str_contains($html, 'kabinet.html'), 'ни ссылок, ни iframe с демо');
    pn_ok(!str_contains($html, 'href="#cab"'), 'меню не ведёт к разделу на главной');
    pn_ok(preg_match('~<nav class="main"[^>]*>.*?<a href="kabinet/vhod/">Кабинет</a>~s', $html) === 1, 'главное меню: гость — на вход');
    pn_ok(preg_match('~<nav class="wt" id="tabbar"[^>]*>.*?</nav>~s', $html, $tb) && str_contains($tb[0], 'href="kabinet/vhod/"') && !str_contains($tb[0], 'kabinet.html'), 'нижнее меню телефона — как вкладки приложения: гость «Войти» → вход (2026-12-03)');
    pn_ok(str_contains($html, 'src="assets/img/kabinet-pc-960.webp"') && str_contains($html, 'src="assets/img/kabinet-tel-960.webp"'), 'снимки настоящего кабинета');
    pn_ok(!str_contains($html, 'Камера 24/7'), 'не обещаем камеру, которой ещё нет');
    foreach (['kabinet-pc.jpg', 'kabinet-tel.jpg'] as $f) pn_ok(is_file(dirname(__DIR__) . "/public/assets/img/$f"), "файл $f");
    $sub = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($sub, '<a href="kabinet/vhod/">Кабинет</a>') && !str_contains($sub, './#cab'), 'меню подстраниц');
    $_COOKIE['pn_in'] = '1';
    pn_ok(preg_match('~<nav class="main"[^>]*>.*?<a href="kabinet/">Кабинет</a>~s', pn_route('GET', '/')[2]) === 1, 'вошедший — в кабинет');
    unset($_COOKIE['pn_in']);
});
pn_t('кнопка в шапке сайта: до входа «Войти», после входа (метка pn_in) — «Кабинет»', function () {
    pn_kbd_fixture();
    pn_ok(preg_match('~class="hb-cab"[^>]*>.*?<span>Войти</span></a>~s', pn_route('GET', '/')[2]) === 1, 'гость');
    $_COOKIE['pn_in'] = '1';
    pn_ok(preg_match('~class="hb-cab"[^>]*>.*?<span>Кабинет</span></a>~s', pn_route('GET', '/')[2]) === 1, 'вошедший');
    unset($_COOKIE['pn_in']);
});
