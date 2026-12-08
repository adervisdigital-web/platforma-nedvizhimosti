<?php
// JS-исходники site/src/js/NN-*.js склеиваются в один public/assets/js/app.js в порядке order.json:
// в прототипе функции вызываются раньше объявления (hoisting внутри одного скрипта).
function pn_bundle_js(): string {
    $dir = pn_config()['root'] . '/src/js';
    $order = json_decode(file_get_contents("$dir/order.json"), true, 8, JSON_THROW_ON_ERROR);
    return implode('', array_map(fn($f) => file_get_contents("$dir/$f"), $order));
}
function pn_write_bundle(): string {
    $out = pn_config()['root'] . '/public/assets/js/app.js';
    file_put_contents($out, pn_bundle_js());
    return $out;
}

// Версия файла в ссылке (?v= — 8 знаков хеша содержимого): после выкладки и браузер, и сервис-воркер берут новый файл.
// Без версии сервис-воркер отдавал старый скрипт из кэша к новой странице — одну загрузку форма жила без обработчика.
function pn_asset_v(string $url): string {
    static $memo = [];
    if (str_contains($url, '?')) return $url;
    $rel = preg_replace('~^(?:\.\./)*/?~', '', $url);
    if (!array_key_exists($rel, $memo)) {
        $f = pn_config()['root'] . '/public/' . $rel;
        $memo[$rel] = is_file($f) ? substr(md5_file($f), 0, 8) : '';
    }
    return $memo[$rel] === '' ? $url : $url . '?v=' . $memo[$rel];
}
// Во всём HTML-ответе: href/src на assets/css|js (относительные, с ../ или от корня) получают версию.
function pn_html_versions(string $html): string {
    return preg_replace_callback('~((?:href|src)=")((?:\.\./)*/?assets/(?:css|js)/[\w.-]+\.(?:css|js))"~',
        fn($m) => $m[1] . pn_asset_v($m[2]) . '"', $html);
}
