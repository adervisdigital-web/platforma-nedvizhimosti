<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Оформление приложения после анализа (docs/АНАЛИЗ_ПРИЛОЖЕНИЯ.md, «после запуска, без заказчика»): окно заявки — лист снизу,
// смахивание листов, чат как мессенджер, одна шкала заголовков, меньше красного, «Другие проекты» лентой, короткая заставка.
// Всё — только в режиме приложения (.pn-app): сайт в браузере не меняется.

pn_t('приложение: окно заявки — лист снизу без рубрики; лист и фильтры смахиваются вниз', function () {
    $css = file_get_contents(__DIR__ . '/../public/assets/css/appscreens.css');
    $lead = file_get_contents(__DIR__ . '/../public/assets/js/lead.js');
    $sh = file_get_contents(__DIR__ . '/../public/assets/js/appshell.js');
    $cat = file_get_contents(__DIR__ . '/../public/assets/js/catalog.js');
    pn_ok(str_contains($css, '.pn-app .lq{margin:auto 0 0;width:100%;max-width:100%;') && str_contains($css, '.pn-app .lq-r{display:none}'), 'лист снизу, рубрики нет');
    pn_ok(str_contains($css, '.lq-grab{display:none}'), 'ручка видна только в приложении');
    pn_ok(str_contains($lead, "lq.setAttribute('data-pa-sheet', '')") && str_contains($lead, "lq.addEventListener('pa:close', () => lq.close())"), 'окно заявки закрывается смахиванием');
    pn_ok(str_contains($cat, "form.setAttribute('data-pa-sheet', '')") && str_contains($cat, "form.addEventListener('pa:close'"), 'шторка фильтров закрывается смахиванием');
    pn_ok(str_contains($sh, "s.dispatchEvent(new CustomEvent('pa:close'))") && str_contains($sh, '[data-pa-sheet], dialog[open]'), 'жест в appshell.js; «потяни — обновить» с листа не срабатывает');
    pn_ok(str_contains($sh, "t.closest('input, select, textarea, button, a, label, [role=radio]')"), 'с полей и кнопок лист не тянется');
    $tpl = file_get_contents(__DIR__ . '/../app/templates/catalog.php');
    pn_ok(str_contains($tpl, 'class="ct-sh-h pa-only" data-pa-grip'), 'шапка шторки — за неё можно тянуть');
});
pn_t('приложение: чат — мессенджер, заголовки разделов без точки, меньше красного, дома лентой', function () {
    $css = file_get_contents(__DIR__ . '/../public/assets/css/appscreens.css');
    pn_ok(str_contains($css, '.pn-app body:has(.kb-chat) .pa-tabs{display:none}'), 'в чате вкладок нет');
    pn_ok(str_contains($css, '.pn-app .kb-chat-f{position:sticky;bottom:0;'), 'поле прижато к низу');
    pn_ok(str_contains($css, 'resize:none;field-sizing:content;'), 'без уголка растягивания, поле растёт с текстом');
    pn_ok(str_contains($css, '.pn-app .kb-h2 .kb-pt{display:none}') && str_contains($css, '.pn-app body.pg .ob-sim>h2::after{display:none}'), 'раздел — без точки');
    pn_ok(str_contains($css, '.pn-app .kb-sw input[type=checkbox]:checked{background:#1C1C1E}'), 'переключатели графитовые');
    pn_ok(str_contains($css, '.pn-app .kb .kb-apt-b .kb-row a.kb-btn{background:transparent;'), '«Записаться» в избранном — контурная');
    pn_ok(str_contains($css, '.pn-app .ob-sim .dm-oth{display:flex;') && str_contains($css, 'scroll-snap-type:x mandatory'), '«Другие проекты» лентой');
});
pn_t('приложение: повторный запуск — короткая заставка, первый — полная', function () {
    $am = file_get_contents(__DIR__ . '/../public/assets/js/appmode.js');
    $js = file_get_contents(__DIR__ . '/../public/assets/js/splash.js');
    $css = file_get_contents(__DIR__ . '/../public/assets/css/splash.css');
    pn_ok(str_contains($am, "if (localStorage.getItem('pn_app_seen')) h.classList.add('pn-splash-q'); else localStorage.setItem('pn_app_seen', '1');"), 'признак повторного запуска');
    pn_ok(str_contains($js, 'QMIN = 1100, QMAX = 1600') && str_contains($js, "html.classList.remove('pn-splash', 'pn-splash-q')"), 'короче на экране, класс снимается');
    pn_ok(str_contains($css, 'html.pn-splash-q .ldr-dot{animation-duration:.5s;animation-delay:.55s}'), 'точка встаёт на 1,05 с');
    pn_ok(str_contains($js, 'MIN = reduce ? 500 : 1800') && str_contains($js, 'MAX = 2500'), 'сайт и первый запуск — как раньше');
});
