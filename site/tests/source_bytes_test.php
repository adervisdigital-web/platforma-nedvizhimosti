<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 04.12: правки скриптами через оболочку несколько раз вписали в исходники настоящие управляющие символы вместо \x00, \r\n
// (в app/data.php — байты NUL в регулярном выражении: работало, но файл стал «двоичным» для grep и редакторов). Следим.
pn_t('исходники: нет управляющих символов, кроме табуляции и переводов строк', function () {
    $root = pn_config()['root']; $bad = [];
    $files = array_merge(glob("$root/app/*.php"), glob("$root/app/*/*.php"), glob("$root/app/templates/*/*.php"), glob("$root/src/js/*.js"),
        glob("$root/public/assets/js/*.js"), glob("$root/public/assets/css/*.css"), glob("$root/tests/*.php"), glob("$root/app/pwa/*.js"));
    foreach ($files as $f) {
        if (basename($f) === 'app.js') continue;
        if (preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', file_get_contents($f), $m, PREG_OFFSET_CAPTURE)) $bad[] = basename($f) . ' @' . $m[0][1];
    }
    pn_eq($bad, []);
});
