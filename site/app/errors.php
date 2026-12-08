<?php
// Журнал ошибок сервера: site/data/errors.log (data/ закрыта от веба, права 700). Пишет public/index.php, когда маршрут упал с необработанной
// ошибкой (раньше — пустой ответ 500 и никаких следов: так и не узнали бы, что упало при всплеске запросов плиток 04.12).
// Только время, метод, путь без параметров (в параметрах могут быть данные посетителя), класс, текст и место ошибки. Больше 2 МБ — в .1.
function pn_error_log_file(): string { return $GLOBALS['PN_ERROR_LOG'] ?? pn_config()['root'] . '/data/errors.log'; }
function pn_log_error(Throwable $e, string $method, string $uri): void {
    $f = pn_error_log_file();
    if (is_file($f) && filesize($f) > 2 * 1024 * 1024) @rename($f, "$f.1");
    $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
    $line = gmdate('Y-m-d H:i:s') . " UTC  $method " . mb_substr($path, 0, 200) . '  ' . get_class($e) . ': '
        . str_replace(["\r", "\n"], ' ', mb_substr($e->getMessage(), 0, 500)) . '  @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    @file_put_contents($f, $line, FILE_APPEND | LOCK_EX);
}
// Ошибки за последние сутки: число и текст последней (по времени в начале строки журнала). Для «Обзора» админки.
function pn_errors_recent(int $now): array {
    $f = pn_error_log_file(); $n = 0; $last = '';
    if (!is_file($f)) return ['n' => 0, 'last' => ''];
    $edge = gmdate('Y-m-d H:i:s', $now - 86400);
    foreach (array_slice(file($f, FILE_IGNORE_NEW_LINES) ?: [], -500) as $line)
        if (strlen($line) > 19 && substr($line, 0, 19) >= $edge) { $n++; $last = $line; }
    return ['n' => $n, 'last' => mb_substr($last, 0, 300)];
}
function pn_admin_errors_check(int $now): array {
    $r = pn_errors_recent($now);
    return [['Ошибок сервера за сутки: ' . $r['n'], $r['n'] === 0, 'Последняя: ' . $r['last'] . ' — журнал site/data/errors.log на сервере', '']];
}
