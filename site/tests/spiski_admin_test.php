<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/auth_test.php';   // pn_auth_fixture()
// 05.12, репетиция запуска на фиде ~2000 квартир: (1) поиск в админке не находил «академический» у «Академический» — SQLite LIKE
// без учёта регистра только для латиницы; (2) раздел «Квартиры» выводил все 2052 строки одной страницей (1,7 МБ) — фид всего
// Н-маркета даст десятки тысяч; (3) заявки обрезались на 500 без поиска — старую заявку по телефону было не найти.
function pn_sa_apts(int $n): void {
    $db = pn_db(); $ins = $db->prepare("insert into apartments(slug, market, rooms, area, floor, floors, price, finish, district, address, published) values (?, 'new', 1, 40, 3, 9, 5000000, 'without', ?, ?, 1)");
    for ($i = 1; $i <= $n; $i++) $ins->execute(["sa-$i", $i % 2 ? 'Академический' : 'Уралмаш', "ул. Тестовая, $i"]);
}
pn_t('админка: поиск по-русски без учёта регистра (квартиры, ЖК, клиенты)', function () {
    pn_auth_fixture(); pn_sa_apts(6); Auth::login('mgr', 'пароль-менеджера');
    $_GET = ['q' => 'академический']; [$c, , $h] = pn_route('GET', '/admin/apartments'); $_GET = [];
    pn_eq($c, 200); pn_ok(substr_count($h, 'ул. Тестовая,') === 3, 'строчными нашлись три «Академический»');
    $_GET = ['q' => 'УРАЛМАШ']; $h = pn_route('GET', '/admin/apartments')[2]; $_GET = [];
    pn_ok(substr_count($h, 'ул. Тестовая,') === 3, 'прописными — три «Уралмаш»');
    pn_db()->prepare("insert into clients(phone, name) values ('+79001110001', 'Ирина Петрова')")->execute();
    $_GET = ['q' => 'ирина']; $h = pn_route('GET', '/admin/clients')[2]; $_GET = [];
    pn_ok(str_contains($h, 'Ирина Петрова'), 'клиент по имени строчными');
});
pn_t('админка: длинный список — по 100 строк, страницы сохраняют поиск', function () {
    pn_auth_fixture(); pn_sa_apts(230); Auth::login('mgr', 'пароль-менеджера');
    $total = (int) pn_db()->query('select count(*) from apartments')->fetchColumn();
    $h = pn_route('GET', '/admin/apartments')[2];
    pn_eq(substr_count($h, '<tr data-href='), 100, 'первая страница — 100 строк');
    pn_ok(str_contains($h, "Всего: $total"), 'в счётчике — все записи, не только страница');
    pn_ok(str_contains($h, 'href="/admin/apartments?p=2"') && str_contains($h, 'Страница 1 из 3'), 'ссылка на следующую страницу');
    $_GET = ['p' => '3']; $h = pn_route('GET', '/admin/apartments')[2]; $_GET = [];
    pn_eq(substr_count($h, '<tr data-href='), $total - 200, 'последняя страница — остаток');
    $_GET = ['p' => '99']; $h = pn_route('GET', '/admin/apartments')[2]; $_GET = [];
    pn_ok(str_contains($h, 'Страница 3 из 3'), 'номер за пределами — последняя страница');
    $_GET = ['q' => 'академический']; $h = pn_route('GET', '/admin/apartments')[2]; $_GET = [];
    $ak = (int) pn_db()->query("select count(*) from apartments where district = 'Академический'")->fetchColumn();   // 115 своих + демо из начальных данных
    pn_ok($ak > 100 && str_contains($h, "Всего: $ak") &&str_contains($h, 'href="/admin/apartments?q=%D0%B0%D0%BA%D0%B0%D0%B4%D0%B5%D0%BC%D0%B8%D1%87%D0%B5%D1%81%D0%BA%D0%B8%D0%B9&amp;p=2"'), 'в ссылке страницы — поиск');
    pn_ok(!str_contains(pn_route('GET', '/admin/developers')[2], 'Страница 1 из'), 'короткий список — без страниц');
});
pn_t('заявки: поиск по телефону и имени, страницы вместо обрезки на 500', function () {
    pn_auth_fixture(); Auth::login('mgr', 'пароль-менеджера');
    $db = pn_db(); $ins = $db->prepare("insert into leads(kind, name, phone, status, note) values ('callback', ?, ?, 'closed', ?)");
    for ($i = 1; $i <= 520; $i++) $ins->execute(["Клиент $i", '+7900' . str_pad((string) $i, 7, '0', STR_PAD_LEFT), $i === 3 ? 'Хочет двушку у метро' : '']);
    $h = pn_route('GET', '/admin/leads')[2];
    pn_eq(substr_count($h, '<tr class="ld-'), 100, 'первая страница — 100 заявок');
    pn_ok(str_contains($h, 'Страница 1 из 6'), 'все 520 — по страницам');
    $_GET = ['q' => '900 000-00-03']; $h = pn_route('GET', '/admin/leads')[2]; $_GET = [];
    pn_ok(substr_count($h, '<tr class="ld-') === 1 && str_contains($h, 'Клиент 3<'), 'старая заявка — по телефону в любом виде');
    $_GET = ['q' => 'клиент 51']; $h = pn_route('GET', '/admin/leads')[2]; $_GET = [];
    pn_ok(substr_count($h, '<tr class="ld-') === 11, 'по имени строчными: «Клиент 51» и 510–519');
    $_GET = ['q' => 'двушку']; $h = pn_route('GET', '/admin/leads')[2]; $_GET = [];
    pn_ok(substr_count($h, '<tr class="ld-') === 1, 'по заметке');
    $_GET = ['q' => 'клиент 51', 'st' => 'closed', 'p' => '1']; $h = pn_route('GET', '/admin/leads')[2]; $_GET = [];
    pn_ok(str_contains($h, 'action="/admin/leads/519?st=closed&amp;q=%D0%BA%D0%BB%D0%B8%D0%B5%D0%BD%D1%82+51"'), 'сохранение заявки возвращает к тому же поиску');
    $id = (int) $db->query("select id from leads where name = 'Клиент 519'")->fetchColumn();
    $_GET = ['st' => 'closed', 'q' => 'клиент 51', 'p' => '1'];
    [$c, $hd] = pn_route('POST', "/admin/leads/$id", ['do' => 'status', 'status' => 'work', 'note' => '', '_csrf' => csrf_token()]); $_GET = [];
    pn_eq($c, 302); pn_ok(str_contains($hd['Location'] ?? '', '?st=closed&q=') , 'после сохранения — тот же фильтр и поиск');
});
