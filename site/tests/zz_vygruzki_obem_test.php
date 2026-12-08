<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/feeds_test.php';
// Объём настоящего фида (Н-маркет, Екатеринбург — 15 тыс. квартир, десятки тысяч картинок). На хостинге SQLite 3.26: в одном запросе
// не больше 999 параметров (локально — 32766). Докачка картинок не должна передавать список картинок параметрами запроса.

pn_t('объём фида: докачка картинок не упирается в предел параметров SQLite', function () {
    $fid = feed_test_setup(); pn_feed_import($fid);
    $id = (int) feed_apt('101')['id'];
    $media = [];
    for ($i = 0; $i < 33000; $i++) $media[] = ['plan', "nm:BIG-$i", "https://img.test/big-$i.png"];   // больше предела и местного SQLite
    pn_db()->prepare('update apartments set feed_media = ? where id = ?')->execute([pn_json_enc($media), $id]);
    $r = pn_feed_images(3, 30);
    pn_eq($r['ok'], 3, 'скачаны три картинки — запрос со списком не упал');
    pn_ok($r['left'] > 30000, 'остальные ждут следующего запуска: ' . $r['left']);
    pn_eq((int) pn_db()->query("select count(*) from feed_images where key like 'nm:BIG-%'")->fetchColumn(), 33000, 'все записаны в очередь');
});

pn_t('объём фида: картинки скрытых квартир в очереди не скачиваются', function () {
    $fid = feed_test_setup(); pn_feed_import($fid);
    $db = pn_db();
    $db->exec("insert into feed_images(key, url) values ('nm:HIDDEN-1', 'https://img.test/hidden-1.png')");   // осталась от квартиры, которую потом скрыли
    feed_fake_fetch();
    pn_feed_images(50, 30);
    pn_ok(!array_filter($GLOBALS['PN_FETCH_LOG'], fn($u) => str_contains($u, 'HIDDEN-1')), 'картинка не нужна квартирам на сайте — не качаем');
    pn_eq($db->query("select status from feed_images where key = 'nm:HIDDEN-1'")->fetchColumn(), 'new');
});

// Фид из N одинаковых квартир (по образцу первой из фикстуры), у каждой свой номер и цена.
function feed_big_xml(int $n): string {
    $x = file_get_contents(PN_FEED_FIX);
    preg_match('~<offer internal-id="101">.*?</offer>~s', $x, $m);
    $out = '';
    for ($i = 1; $i <= $n; $i++)
        $out .= str_replace(['internal-id="101"', '<value>7500000</value>', 'PLAN-101'], ["internal-id=\"9$i\"", '<value>' . (7000000 + $i * 1000) . '</value>', "PLAN-9$i"], $m[0]) . "\n";
    return preg_replace('~<offer .*</offer>~s', $out, $x, 1);
}

pn_t('объём фида: пока фид разбирается, база свободна — заявка с сайта записывается', function () {
    $fid = feed_test_setup(); feed_fake_fetch(feed_big_xml(5));
    $file = pn_db()->query('pragma database_list')->fetch()['file'];
    $calls = 0; $errors = [];
    $GLOBALS['PN_FEED_PARSE_HOOK'] = function (int $n) use ($file, &$calls, &$errors) {
        if ($n < 3) return;                              // первые квартиры уже прочитаны — раньше к этому моменту база была занята записью
        $calls++;
        $other = new PDO('sqlite:' . $file); $other->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $other->exec('PRAGMA busy_timeout=0');            // не ждём: занята — сразу ошибка
        try { $other->exec("insert into login_attempts(key, at) values ('parse-hook', 0)"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
        $other = null;
    };
    try { $S = pn_feed_import($fid); } finally { unset($GLOBALS['PN_FEED_PARSE_HOOK']); }
    pn_ok($calls > 0, 'разбор дошёл до проверки');
    pn_eq($errors, [], 'запись соседнего запроса во время разбора');
    pn_eq($S['added'], 5);
});

pn_t('объём фида: квартиры пишутся порциями — больше порции загружаются все, пропавшие снимаются', function () {
    $fid = feed_test_setup(); feed_fake_fetch(feed_big_xml(1200));
    $S = pn_feed_import($fid);
    pn_eq($S['error'], null); pn_eq([$S['total'], $S['added']], [1200, 1200]);
    pn_eq((int) pn_db()->query("select count(*) from apartments where feed_id = $fid and published = 1")->fetchColumn(), 1200);
    pn_ok(!pn_db()->inTransaction(), 'транзакция закрыта');
    feed_fake_fetch(feed_big_xml(1100));
    $S = pn_feed_import($fid);
    pn_eq([$S['updated'], $S['gone']], [1100, 100], 'вторая загрузка: 100 пропали — сняты');
});

pn_t('объём фида: битый фид не меняет ничего — ошибка ловится при разборе, до записи', function () {
    $fid = feed_test_setup(); feed_fake_fetch(feed_big_xml(600)); pn_feed_import($fid);
    $x = feed_big_xml(600);
    $x = str_replace('<value>' . (7000000 + 300 * 1000) . '</value>', '<value>9999000</value>', $x);
    $broken = substr($x, 0, (int) (strlen($x) * 0.8)) . '<offer internal-id="bad"><type>прод';   // обрыв на середине
    feed_fake_fetch($broken);
    $before = pn_db()->query("select group_concat(price) from apartments where feed_id = $fid")->fetchColumn();
    $S = pn_feed_import($fid);
    pn_ok($S['error'] !== null, 'ошибка: ' . $S['error']);
    pn_eq(pn_db()->query("select group_concat(price) from apartments where feed_id = $fid")->fetchColumn(), $before, 'цены не тронуты');
    pn_eq((int) pn_db()->query("select count(*) from apartments where feed_id = $fid and published = 1")->fetchColumn(), 600);
});
