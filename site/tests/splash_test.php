<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Заставка «П.» (2026-12-03): в приложении — при каждом запуске (раз за сеанс окна), на главной сайта — как раньше (раз в 30 минут).
// Показ решается до первой отрисовки: класс html.pn-splash ставит appmode.js в <head> (приложение) или splash.js сразу за разметкой (главная).
function pn_sp_fixture(): void {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = 1_000_000;
    $GLOBALS['PN_DEMO'] = false; $GLOBALS['PN_CONFIG_RESET'] = true;
}
$sp_root = fn() => pn_config()['root'];

pn_t('заставка: правила главной сайта (до 2,5 с, раз в 30 минут, не при переходе по сайту)', function () use ($sp_root) {
    $t = file_get_contents($sp_root() . '/public/assets/js/splash.js');
    pn_ok(str_contains($t, 'MAX = 2500') && str_contains($t, 'MIN = reduce ? 500 : 1800'), 'от 1,8 с (точка успевает встать) до 2,5 с');
    pn_ok(str_contains($t, "'pn_ldr_t'") && str_contains($t, '30 * 60 * 1000') && str_contains($t, 'document.referrer'), 'раз за визит');
    pn_ok(str_contains($t, "L.dataset.site === '1'") && str_contains($t, "!html.classList.contains('pn-app')"), 'это правило — только для главной сайта в браузере');
    pn_ok(str_contains($t, 'getAnimations()') && str_contains($t, 'performance.now() - t0'), 'время — с появления заставки: знак успевает дорисоваться');
});

pn_t('заставка в приложении: при запуске, один раз за сеанс окна, решение в <head>', function () use ($sp_root) {
    $js = file_get_contents($sp_root() . '/public/assets/js/appmode.js');
    pn_ok(str_contains($js, "sessionStorage.getItem('pn_app_splash')") && str_contains($js, "sessionStorage.setItem('pn_app_splash', '1')"), 'один раз за сеанс');
    pn_ok(str_contains($js, "h.classList.add('pn-splash')"), 'класс до первой отрисовки');
    pn_ok(strpos($js, "pn-splash") > strpos($js, "h.classList.add('pn-app')"), 'только в приложении');
    $css = str_replace(' ', '', file_get_contents($sp_root() . '/public/assets/css/appshell.css'));
    pn_ok(!str_contains($css, '.pn-app#ldr'), 'оболочка приложения заставку больше не прячет');
});

pn_t('заставка: по умолчанию скрыта, видна только при html.pn-splash, страховка 4 с', function () use ($sp_root) {
    $css = str_replace(' ', '', file_get_contents($sp_root() . '/public/assets/css/splash.css'));
    pn_ok(preg_match('~\.ldr\{display:none;~', $css) === 1, 'скрыта по умолчанию — на других экранах нет даже вспышки');
    pn_ok(str_contains($css, 'html.pn-splash.ldr{display:flex}'), 'видна при pn-splash');
    pn_ok(str_contains($css, '@keyframesldr-safe') && str_contains($css, 'visibility:hidden'), 'скрипт не загрузился — уходит сама');
    pn_ok(str_contains($css, 'env(safe-area-inset-bottom'), 'полоска — над полоской «домой» iPhone');
    pn_ok(!str_contains(file_get_contents($sp_root() . '/public/assets/css/site.css'), '.ldr{'), 'стили — в одном файле');
});

pn_t('заставка подключена: главная и страницы сайта — скрипт в странице, кабинет — файлом (CSP)', function () {
    pn_sp_fixture();
    $main = pn_route('GET', '/')[2];
    pn_ok(str_contains($main, 'id="ldr" aria-hidden="true" data-site="1"') && str_contains($main, 'assets/css/splash.css'), 'главная');
    $cat = pn_route('GET', '/kvartiry/')[2];
    pn_ok(str_contains($cat, 'data-site="0"') && str_contains($cat, "classList.contains('pn-splash')") && str_contains($cat, 'assets/css/splash.css'), 'страница сайта');
    $kb = pn_route('GET', '/kabinet/');
    pn_ok(str_contains($kb[2], 'data-site="0"') && preg_match('~<script src="/assets/js/splash\.js[^"]*" defer>~', $kb[2]) === 1 && str_contains($kb[2], '/assets/css/splash.css'), 'кабинет — файлом');
    pn_ok(preg_match('~<script>(?!</script>)~', $kb[2]) === 0, 'в кабинете нет встроенных скриптов: CSP их не пустит');
    pn_ok(in_array(pn_asset_v('/assets/js/splash.js'), pn_pwa_shell(), true) && in_array(pn_asset_v('/assets/css/splash.css'), pn_pwa_shell(), true), 'сервис-воркер берёт заставку при установке');
});
