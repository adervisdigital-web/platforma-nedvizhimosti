<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Аудит 2026-12-04, S7: на страницах сайта CSP запрещает чужие и встроенные скрипты (кроме двух известных — по хешу):
// если XSS всё же найдётся, внедрённый <script> или onerror= не выполнится. Обработчики on…= в разметке не используем.
function pn_csp_fixture(): void { pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true; }

pn_t('CSP сайта: script-src без unsafe-inline, встроенные скрипты страниц — по хешу', function () {
    pn_csp_fixture();
    $csp = pn_security_headers('/kvartiry/', true)['Content-Security-Policy'];
    pn_ok(preg_match("~script-src 'self'~", $csp) && !str_contains($csp, 'unsafe-inline') && !str_contains($csp, 'unsafe-eval'), $csp);
    pn_ok(str_contains($csp, "frame-ancestors 'self'") && str_contains($csp, "object-src 'none'") && str_contains($csp, "base-uri 'self'"), 'прежние правила на месте');
    pn_ok(str_contains($csp, "'inline-speculation-rules'"), 'предзагрузка экранов в приложении (appshell.js) — разрешена');
    $apt = Repo::apartments()[0]; $cx = pn_db()->query('select slug from complexes limit 1')->fetchColumn(); $house = Repo::houses()[0]['slug'];
    foreach (['/', '/kvartiry/', '/kvartiry/' . $apt['id'] . '-' . $apt['slug'] . '/', '/zhk/' . $cx . '/', '/doma/', '/doma/' . $house . '/', '/ipoteka/', '/remont/',
              '/rieltoram/', '/privacy/', '/offline.html', '/nesushchestvuet/'] as $p) {
        [$code, , $h] = pn_route('GET', $p);
        $csp = pn_security_headers(parse_url($p, PHP_URL_PATH), true)['Content-Security-Policy'];
        preg_match_all('~<script(?![^>]*\bsrc=)(?![^>]*type="application/(?:ld\+)?json")[^>]*>(.*?)</script>~s', $h, $m);
        // браузер считает хеш по тексту после разбора HTML: CRLF → LF (файлы из Windows — с CRLF; так и пропустили в первый раз)
        foreach ($m[1] as $js) pn_ok(str_contains($csp, "'sha256-" . base64_encode(hash('sha256', str_replace(["\r\n", "\r"], "\n", $js), true)) . "'"), "$p ($code): встроенный скрипт разрешён хешем");
        pn_ok(!preg_match('~<[a-z][^>]*\son[a-z]+\s*=~i', $h), "$p: без обработчиков on…= в разметке");
    }
});

pn_t('CSP сайта: в скриптах нет разметки с on…= (их запретит CSP)', function () {
    $root = pn_config()['root'];
    foreach (array_merge(glob($root . '/src/js/*.js'), glob($root . '/public/assets/js/*.js')) as $f) {
        if (basename($f) === 'app.js') continue;                                        // сборка из src/js
        pn_ok(!preg_match('~\son(?:click|submit|load|error|change|input)\s*=\s*["\']~', file_get_contents($f)), basename($f));
    }
    pn_ok(str_contains(file_get_contents($root . '/public/assets/js/catalog.js'), "addEventListener('submit'"), 'фильтры каталога: отправка формы — обработчиком, не onsubmit');
});

// Chrome 158 не учитывает 'inline-speculation-rules', если в политике есть хеши (нашла живая проверка):
// правила предзагрузки — в <head> страницы готовым текстом и тоже по хешу, на сайте и в кабинете.
pn_t('предзагрузка экранов: правила в <head> разрешены хешем (сайт и кабинет), appshell.js их не вставляет', function () {
    pn_csp_fixture();
    foreach (['/kvartiry/' => '/kvartiry/', '/kabinet/vhod/' => '/kabinet/vhod/', '/' => '/'] as $p => $path) {
        $h = pn_route('GET', $p)[2];
        pn_ok(preg_match('~<script type="speculationrules">(.*?)</script>~s', $h, $m) === 1, "$p: правила в странице");
        $rules = json_decode($m[1] ?? '', true);
        $skip = $rules['prefetch'][0]['where']['and'][1]['not']['href_matches'] ?? [];
        pn_ok(in_array('/kabinet/uvedomleniya/*', $skip, true) && in_array('/api/*', $skip, true), "$p: уведомления и API не предзагружаются");
        pn_ok(str_contains(pn_security_headers($path, true)['Content-Security-Policy'], "'sha256-" . base64_encode(hash('sha256', $m[1] ?? '', true)) . "'"), "$p: хеш в CSP");
    }
    pn_ok(!str_contains(file_get_contents(pn_config()['root'] . '/public/assets/js/appshell.js'), "s.type = 'speculationrules'"), 'appshell.js: встроенный скрипт больше не создаёт');
});
