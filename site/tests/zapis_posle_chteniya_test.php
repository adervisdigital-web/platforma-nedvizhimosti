<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12: в журнале сервера — «database is locked» на /kabinet/ (три в одну секунду): ClientAuth::find() читал сессию одной строкой
// (запрос остаётся открытым и держит «снимок» базы WAL) и затем писал last_seen_at. Приложение подгружает несколько экранов кабинета
// параллельно: соседний запрос успевает записать — и запись падает сразу, без busy_timeout (SQLITE_BUSY_SNAPSHOT), посетитель видит 500.
// Тот же шаблон «одна строка → запись» нашёлся ещё в 23 местах (вход и код в кабинете, вход в админку, плитки карты, сделки, чат…).
// Правило: после чтения одной строки — pn_row()/pn_val() (app/db.php) или closeCursor().
function pn_zp_other(): void {   // «соседний запрос» успел записать
    $o = new PDO($GLOBALS['PN_DSN']); $o->exec('PRAGMA busy_timeout = 2000');
    $o->exec("update settings set value = value || 'x' where key = 'zp_snap'"); $o = null;
}
pn_t('чтение одной строки → запись: открытый запрос — «database is locked»; pn_val/pn_row закрывают его — запись проходит', function () {
    pn_test_db(); $db = pn_db();
    $db->exec("insert into settings(key, value) values ('zp_snap', '1')");
    $sql = "select value from settings where key = 'zp_snap'"; $up = "update settings set value = 'y' where key = 'zp_snap'";
    $st = $db->prepare($sql); $st->execute(); $st->fetchColumn();
    pn_zp_other();
    $err = ''; try { $db->exec($up); } catch (PDOException $e) { $err = $e->getMessage(); }
    $st = null;
    pn_ok(str_contains($err, 'locked'), 'так падало: ' . ($err ?: 'не упало — проверка не воспроизводит сбой'));
    $st = $db->prepare($sql); $st->execute(); pn_val($st); pn_zp_other();
    $err = ''; try { $db->exec($up); } catch (PDOException $e) { $err = $e->getMessage(); }
    pn_eq($err, '', 'pn_val');
    $st = $db->prepare($sql); $st->execute(); pn_ok(is_array(pn_row($st)), 'pn_row вернул строку'); pn_zp_other();
    $err = ''; try { $db->exec($up); } catch (PDOException $e) { $err = $e->getMessage(); }
    pn_eq($err, '', 'pn_row');
});
const PN_ZP_WRITERS = '~(?<![\w>$:])(notify|notify_send|chat_manager_send|chat_to_managers|audit|deal_create|deal_on_done|viewing_on_confirmed|client_link_leads|login_manager_code|tg_send|tg_api|pn_http|sel_tg|pn_setting_set|deliver_lead)\(|::issueSession\(~';
pn_t('в коде сайта нет «одна строка → запись» без закрытого запроса', function () {
    $bad = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app', FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() !== 'php') continue;
        $open = [];
        foreach (explode("\n", file_get_contents((string) $f)) as $i => $ln) {
            $n = $i + 1;
            if (preg_match('~^\s*(?:(?:public|private|protected)\s+)?(?:static\s+)?function\s+\w+~', $ln)) $open = [];
            if (preg_match_all('~(\$\w+)->(?:fetch|fetchColumn)\(~', $ln, $m)) foreach ($m[1] as $v) if ($v !== '$db') $open[$v] = $n;
            foreach ($open as $v => $at) {
                $q = preg_quote($v, '~');
                if ($at !== $n && preg_match('~' . $q . '(->(closeCursor|fetchAll|execute)\(|\s*=[^=])~', $ln)) unset($open[$v]);
                elseif ($at === $n && preg_match('~' . $q . '->closeCursor\(~', $ln)) unset($open[$v]);
            }
            // запись прямым SQL или вызов функции, которая пишет в базу (или ходит наружу и пишет после): проверка 06.12 нашла
            // «одна строка → notify()/audit()/chat_manager_send()» — уведомление уходило дважды, менеджер получал 500
            if ($open && (preg_match('~(prepare|exec|query)\(\s*[\'"]\s*(update|insert|delete|replace)\b~i', $ln) || preg_match(PN_ZP_WRITERS, $ln))) {
                $bad[] = substr((string) $f, strlen(__DIR__ . '/../app/')) . ":$n"; $open = [];
            }
        }
    }
    pn_eq($bad, [], 'чтение одной строки и запись без pn_row()/pn_val()/closeCursor(): ' . implode(', ', $bad));
});
