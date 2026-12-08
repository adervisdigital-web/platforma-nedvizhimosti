<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Аудит 2026-12-04: свой шрифт вместо Google Fonts, своя Leaflet вместо unpkg, фото — копии WebP, страница ошибки 403 — своя.
function pn_au_fixture(): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
}
$au_root = fn() => pn_config()['root'];

pn_t('шрифт — свой файл: ни одна страница не ходит в Google Fonts', function () use ($au_root) {
    pn_au_fixture();
    $css = file_get_contents($au_root() . '/public/assets/css/fonts.css');
    pn_ok(str_contains($css, '@font-face') && str_contains($css, 'url(../fonts/manrope.woff)') && str_contains($css, 'font-weight:200 800'), '@font-face');
    pn_ok(filesize($au_root() . '/public/assets/fonts/manrope.woff') > 20000, 'файл шрифта');
    foreach (['/', '/kvartiry/', '/kabinet/vhod/', '/admin/login', '/offline.html'] as $p) {
        $h = pn_route('GET', $p)[2];
        pn_ok(!str_contains($h, 'fonts.googleapis') && !str_contains($h, 'fonts.gstatic'), "без Google: $p");
        pn_ok(str_contains($h, 'assets/css/fonts.css') && str_contains($h, 'assets/fonts/manrope.woff'), "свой шрифт и предзагрузка: $p");
    }
    foreach (['/kabinet/', '/admin/'] as $p) pn_ok(!str_contains(pn_security_headers($p, true)['Content-Security-Policy'], 'google'), "CSP без Google: $p");
    pn_ok(in_array(pn_asset_v('/assets/fonts/manrope.woff'), pn_pwa_shell(), true) || in_array('/assets/fonts/manrope.woff', pn_pwa_shell(), true), 'шрифт — в сервис-воркере');
});

pn_t('карта — своя Leaflet 1.9.4 (контрольные суммы официального выпуска), без сторонних CDN', function () use ($au_root) {
    $v = $au_root() . '/public/assets/vendor/leaflet/';
    pn_eq(base64_encode(hash_file('sha256', $v . 'leaflet.js', true)), '20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=', 'leaflet.js');
    pn_eq(base64_encode(hash_file('sha256', $v . 'leaflet.css', true)), 'p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=', 'leaflet.css');
    foreach (['app/templates', 'public/assets/js', 'src/js'] as $d) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($au_root() . '/' . $d, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if (preg_match('~\.(php|js)$~', $f->getFilename()) && preg_match('~unpkg\.com|cdn\.jsdelivr|cdnjs\.cloudflare~', file_get_contents($f->getPathname())))
            pn_ok(false, 'сторонний CDN: ' . $f->getPathname());
    }
    pn_au_fixture();
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], 'assets/vendor/leaflet/leaflet.css'), 'стили карты — свои');
});

pn_t('фото: у каждого JPG есть копии WebP 480/960/1600 — PN.img и pn_img_attrs берут их', function () use ($au_root) {
    $img = $au_root() . '/public/assets/img';
    $miss = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($img, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $n = $f->getFilename();
        if (!str_ends_with($n, '.jpg') || preg_match('~-\d{3,4}\.jpg$|^og-~', $n)) continue;
        foreach ([480, 960, 1600] as $w) if (!is_file(substr($f->getPathname(), 0, -4) . "-$w.webp")) $miss[] = "$n -$w";
    }
    pn_eq($miss, [], 'нет копий — запустить py -3 site/tools/make_webp.py');
    $js = file_get_contents($au_root() . '/public/assets/js/data.js');
    pn_ok(str_contains($js, '.webp`') && str_contains($js, "w >= 1600 ? 1600 : w > 480 ? 960 : 480"), 'PN.img — WebP');
    pn_au_fixture();
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($h, 'assets/img/ekb_aerial-960.webp 960w'), 'фото-шапка — WebP');
    pn_ok(!preg_match('~<img[^>]+src="assets/img/kv_[a-z0-9_]+\.jpg"~', $h), 'карточки — без полных JPG');
    pn_ok(str_contains(file_get_contents($au_root() . '/public/assets/js/page.js'), "getAttribute('srcset')"), 'фото на весь экран — самая крупная копия');
});

pn_t('отказ .htaccess (403) — своя страница, не страница хостинга', function () use ($au_root) {
    $ht = file_get_contents($au_root() . '/public/.htaccess');
    pn_ok(str_contains($ht, 'ErrorDocument 403 /index.php'), 'ErrorDocument 403');
});

pn_t('PWA: строка состояния светлая, на время заставки — тёмная', function () use ($au_root) {
    pn_au_fixture();
    pn_ok(str_contains(pn_route('GET', '/kabinet/vhod/')[2], '<meta name="theme-color" content="#F4F2EE">'), 'кабинет — светлая, как панель приложения');
    $am = file_get_contents($au_root() . '/public/assets/js/appmode.js');
    pn_ok(str_contains($am, "tc.content = '#0E0E0F'") && str_contains($am, 'document.head.prepend(tc)'), 'заставка — тёмная (первая meta важнее)');
    pn_ok(str_contains(file_get_contents($au_root() . '/public/assets/js/splash.js'), "getElementById('pnTc')"), 'заставка ушла — снова цвет экрана');
});

pn_t('PWA: стартовые экраны iPhone — тёмные, под каждый размер экрана', function () use ($au_root) {
    pn_au_fixture();
    foreach (PN_IOS_STARTUP as [$w, $h, $r]) {
        $f = $au_root() . '/public/assets/icons/startup/ios-' . ($w * $r) . 'x' . ($h * $r) . '.png';
        pn_ok(is_file($f) && getimagesize($f)[0] === $w * $r && getimagesize($f)[1] === $h * $r, basename($f));
    }
    $kb = pn_route('GET', '/kabinet/vhod/')[2];
    pn_eq(substr_count($kb, 'rel="apple-touch-startup-image"'), count(PN_IOS_STARTUP), 'кабинет (стартовый экран приложения)');
    pn_ok(str_contains($kb, 'href="/assets/icons/startup/ios-1179x2556.png" media="(device-width: 393px) and (device-height: 852px) and (-webkit-device-pixel-ratio: 3)'), 'размер и медиа-запрос');
    pn_ok(str_contains(pn_route('GET', '/kvartiry/')[2], 'href="assets/icons/startup/ios-1170x2532.png"'), 'страницы сайта — тоже (добавить на экран можно с любой)');
});

pn_t('PWA: число непрочитанных — на значке приложения', function () use ($au_root) {
    $js = file_get_contents($au_root() . '/public/assets/js/appshell.js');
    pn_ok(str_contains($js, 'navigator.setAppBadge(n)') && str_contains($js, 'navigator.clearAppBadge()'), 'экран с колокольчиком');
    $sw = file_get_contents($au_root() . '/app/pwa/sw.js');
    pn_ok(str_contains($sw, 'self.navigator.setAppBadge(d.unread)'), 'push — число из ответа сервера');
});

pn_t('PWA: манифест — снимки экранов для окна установки, описание приложения', function () use ($au_root) {
    $m = json_decode(file_get_contents($au_root() . '/public/manifest.webmanifest'), true);
    pn_eq($m['id'], '/kabinet/', 'id прежний — установленные приложения не «теряются»');
    pn_ok(count($m['screenshots'] ?? []) >= 3, 'снимки');
    foreach ($m['screenshots'] as $s) {
        $f = $au_root() . '/public' . $s['src'];
        [$w, $h] = getimagesize($f);
        pn_ok($s['form_factor'] === 'narrow' && $s['sizes'] === "{$w}x{$h}" && $s['label'] !== '', $s["src"] . " ({$w}×{$h})");
    }
    pn_ok(str_contains($m['description'], 'каталог') && $m['display_override'] === ['standalone'], 'описание и display_override');
});

pn_t('главная и «Ремонт»: фото из шаблонов — WebP с размерами, без полных JPG (до/после, отзывы, направления, кабинет)', function () {
    pn_au_fixture();
    foreach (['/', '/remont/'] as $p) {
        $h = pn_route('GET', $p)[2];
        preg_match_all('~<img[^>]+\bsrc="(assets/img/[^"]+\.jpg[^"]*)"~', $h, $m);
        pn_eq($m[1], [], "$p: полные JPG");
    }
    $h = pn_route('GET', '/')[2];
    pn_ok(str_contains($h, 'assets/img/ba_after-1920.webp 1920w'), 'до/после на всю ширину — и копия 1920');
    pn_ok(str_contains($h, 'assets/img/kabinet-pc-960.webp'), 'снимок кабинета');
});

pn_t('вход в кабинет: фото — WebP с размерами, не JPG 1280', function () {
    pn_au_fixture();
    $h = pn_route('GET', '/kabinet/vhod/')[2];
    pn_ok(!preg_match('~<img[^>]+src="/assets/img/[^"]+\.jpg~', $h), 'без JPG');
    pn_ok(str_contains($h, '/assets/img/ekb_dusk-960.webp') && str_contains($h, '/assets/img/ekb_dusk-1920.webp 1920w'), 'WebP со srcset');
});
