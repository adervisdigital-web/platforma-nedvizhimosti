<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12, репетиция запуска на фиде ~2000 квартир: на главной в красной плитке поиска «1206 квартир» — слово обрезалось краем плитки
// (1280 px — «кварти»): с демо-данными чисел больше двух цифр не было. С 4+ цифрами на ПК слово переносится под число, число — меньше.
pn_t('главная: плитка «Показать N квартир» — при 4+ цифрах слово под числом (ПК), правило есть в JS и CSS', function () {
    $js = file_get_contents(__DIR__ . '/../src/js/45-poisk-status-skaner-perekat-schyotchika.js');
    pn_ok(str_contains($js, "btn.classList.toggle('g3-long', v >= 1000)"), 'класс по числу');
    $css = file_get_contents(__DIR__ . '/../public/assets/css/site.css');
    pn_ok((bool) preg_match('~@media\(min-width:801px\)\{\.go3\.g3-long \.g3-n\{flex-direction:column~', $css), 'на ПК — столбиком');
    pn_ok((bool) preg_match('~\.go3\.g3-long \.g3-n b\{font-size:clamp\(40px,3\.1vw,54px\)\}~', $css), 'число не крупнее 54 px — помещается по высоте плитки (137 px)');
});
