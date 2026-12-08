<?php
// PWA: сервис-воркер /sw.js и экран «Нет сети» /offline.html отдаёт PHP; манифест — статичный public/manifest.webmanifest.
// /sw.js собирается из app/pwa/sw.js: VERSION — хеш файлов оболочки (поменялся файл — у всех установленных приложений новый кэш),
// SHELL — что скачать при установке, NO_CACHE — личное, что идёт только через сеть.
const PN_SW_NO_CACHE = ['/api/', '/kabinet/fajl/', '/admin', '/tg/'];
const PN_SW_PAGES_KB = ['/kabinet/', '/kabinet/izbrannoe/'];   // экраны кабинета, копия которых открывается без сети (стираются при выходе)

// Стартовые экраны iPhone (apple-touch-startup-image): [ширина, высота экрана в точках, плотность] — без них при запуске
// с экрана «Домой» сначала белый экран, потом тёмная заставка. Картинки — site/tools/make_ios_startup.py (тёмные, #0E0E0F).
const PN_IOS_STARTUP = [[440, 956, 3], [420, 912, 3], [402, 874, 3], [430, 932, 3], [393, 852, 3], [428, 926, 3], [390, 844, 3],
    [375, 812, 3], [360, 780, 3], [414, 896, 3], [414, 896, 2], [414, 736, 3], [375, 667, 2]];
function pn_ios_startup_links(string $base): string {
    $o = '';
    foreach (PN_IOS_STARTUP as [$w, $h, $r])
        $o .= '<link rel="apple-touch-startup-image" href="' . $base . 'assets/icons/startup/ios-' . ($w * $r) . 'x' . ($h * $r) . '.png" media="(device-width: '
            . $w . 'px) and (device-height: ' . $h . 'px) and (-webkit-device-pixel-ratio: ' . $r . ') and (orientation: portrait)">';
    return $o;
}

function pn_pwa_shell(): array {                                     // стили и скрипты — с той же версией (?v=), что и на страницах
    return array_merge(['/offline.html', '/manifest.webmanifest', '/favicon.ico', '/assets/icons/icon-192.png', '/assets/icons/badge-96.png'],
        array_map('pn_asset_v', ['/assets/css/kabinet.css', '/assets/js/kabinet.js', '/assets/js/pwa.js', '/assets/js/appmode.js', '/assets/js/appshell.js', '/assets/css/appshell.css', '/assets/css/appscreens.css', '/assets/css/splash.css', '/assets/js/splash.js', '/assets/css/install.css', '/assets/css/fonts.css', '/assets/fonts/manrope.woff']));
}
// Хеш содержимого файлов и строки $extra (телефон на экране «Нет сети») — 12 знаков.
function pn_sw_hash(array $files, string $extra): string {
    $h = hash_init('sha1');
    foreach ($files as $f) hash_update($h, $f . "\0" . (is_file($f) ? md5_file($f) : '-') . "\0");
    hash_update($h, $extra);
    return substr(hash_final($h), 0, 12);
}
function pn_sw_version(): string {
    $pub = pn_config()['root'] . '/public';
    $files = [__DIR__ . '/templates/pwa/offline.php', __DIR__ . '/pwa/offline.js'];
    foreach (pn_pwa_shell() as $u) if ($u !== '/offline.html') $files[] = $pub . strtok($u, '?');
    // стили и скрипты сайта сервис-воркер кэширует на лету — их правка тоже должна обновить кэш
    $files = array_merge($files, glob("$pub/assets/css/*.css") ?: [], glob("$pub/assets/js/*.js") ?: []);
    $files = array_values(array_unique($files)); sort($files);
    return pn_sw_hash($files, (string) (Repo::settingsAll()['phone'] ?? ''));
}
function pn_sw_js(): string {
    return strtr((string) file_get_contents(__DIR__ . '/pwa/sw.js'), [
        '{{VERSION}}' => pn_sw_version(),
        '{{SHELL}}' => json_encode(pn_pwa_shell(), JSON_UNESCAPED_SLASHES),
        '{{NO_CACHE}}' => json_encode(PN_SW_NO_CACHE, JSON_UNESCAPED_SLASHES),
        '{{PAGES_KB}}' => json_encode(PN_SW_PAGES_KB, JSON_UNESCAPED_SLASHES),
    ]);
}
function pn_offline_html(): string { return pn_render('pwa/offline', ['s' => Repo::settingsAll()]); }
