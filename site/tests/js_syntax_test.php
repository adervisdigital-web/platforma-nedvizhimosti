<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12: правка data.js с комментарием «//» посреди строки закомментировала её конец — сломались бы все формы заявок, а тесты
// (они проверяют текст файлов) это пропустили. Синтаксис всех скриптов сайта — через node --check (если Node есть на машине; на хостинге его нет).
pn_t('JS: синтаксис скриптов сайта, кабинета, админки и исходников главной (node --check)', function () {
    $node = trim((string) @shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
    if ($node === '') { pn_ok(true, 'Node не найден — проверка пропущена'); return; }
    $root = pn_config()['root'];
    $tmp = sys_get_temp_dir() . '/pn_app_check.js';
    file_put_contents($tmp, pn_bundle_js());                                    // собранный app.js — из src/js, как его делает bundle
    $files = array_merge(glob("$root/public/assets/js/*.js"), [$tmp, "$root/app/pwa/offline.js"]);
    $bad = [];
    foreach ($files as $f) {
        if (basename($f) === 'app.js') continue;                                 // сборка на диске может быть старой — проверяем свежую ($tmp)
        exec('node --check ' . escapeshellarg($f) . ' 2>&1', $out, $code);
        if ($code !== 0) $bad[] = basename($f) . ': ' . implode(' ', array_slice($out, 0, 4));
        $out = [];
    }
    @unlink($tmp);
    pn_eq($bad, [], 'ошибки синтаксиса');
});
