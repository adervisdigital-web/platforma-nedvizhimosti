<?php
require_once __DIR__ . '/../app/bootstrap.php';
// Привязка домена к Android-приложению (TWA): /.well-known/assetlinks.json из настроек (задача 11 плана 2026-12-02).
function pn_al_fp(string $pair): string { return implode(':', str_split(str_repeat($pair, 32), 2)); }

pn_t('assetlinks: пакет и отпечатки из настроек, JSON по стандарту', function () {
    pn_test_db();
    pn_ok(isset(pn_settings_fields()['android_package'], pn_settings_fields()['android_sha256'], pn_settings_fields()['app_name']), 'раздел «Приложения» в настройках');
    pn_setting_set('android_package', 'ru.platforma.kabinet');
    pn_setting_set('android_sha256', ['  ' . strtolower(pn_al_fp('AB')) . ' ', str_repeat('cd', 32), 'мусор', '', pn_al_fp('AB')]);
    [$code, $h, $body] = pn_route('GET', '/.well-known/assetlinks.json');
    pn_eq($code, 200);
    pn_ok(str_starts_with($h['Content-Type'], 'application/json'), 'тип — JSON');
    pn_eq(json_decode($body, true), [[
        'relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => ['namespace' => 'android_app', 'package_name' => 'ru.platforma.kabinet', 'sha256_cert_fingerprints' => [pn_al_fp('AB'), pn_al_fp('CD')]],
    ]], 'отпечатки — заглавные пары через двоеточие, без повторов и мусора');
    pn_setting_set('android_sha256', pn_al_fp('EF') . "\n zz");                      // сохранено одной строкой текста
    pn_eq(json_decode(pn_route('GET', '/.well-known/assetlinks.json')[2], true)[0]['target']['sha256_cert_fingerprints'], [pn_al_fp('EF')]);
});
pn_t('assetlinks: без настроек → 404', function () {
    pn_test_db();
    pn_eq(pn_route('GET', '/.well-known/assetlinks.json')[0], 404);
    pn_setting_set('android_package', 'ru.platforma.kabinet');
    pn_eq(pn_route('GET', '/.well-known/assetlinks.json')[0], 404, 'нет отпечатков');
    pn_setting_set('android_sha256', ['12:34', 'zz']);
    pn_eq(pn_route('GET', '/.well-known/assetlinks.json')[0], 404, 'отпечатки неправильные');
    pn_setting_set('android_sha256', [pn_al_fp('AB')]);
    foreach (['platforma', 'ru.1platforma', 'ru.platforma.new', 'ru.plat-forma'] as $bad) {
        pn_setting_set('android_package', $bad);
        pn_eq(pn_route('GET', '/.well-known/assetlinks.json')[0], 404, "имя пакета неправильное: $bad");
    }
});
pn_t('настройки: отпечатки в форме — по строке, без «Array»; повторное сохранение их не портит', function () {
    pn_test_db();
    pn_db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['a', password_hash('p', PASSWORD_DEFAULT), 'admin']);
    $_SESSION = []; Auth::login('a', 'p');
    pn_setting_set('android_sha256', [pn_al_fp('AB'), pn_al_fp('CD')]);
    $warn = []; set_error_handler(function ($no, $s) use (&$warn) { $warn[] = $s; return true; });
    try { $html = pn_route('GET', '/admin/settings')[2]; } finally { restore_error_handler(); }
    pn_eq($warn, [], 'без предупреждений PHP');
    pn_ok(str_contains($html, pn_al_fp('AB') . "\n" . pn_al_fp('CD')), 'оба отпечатка, каждый в своей строке');
    pn_ok(!preg_match('~<textarea[^>]*name="android_sha256"[^>]*>Array~', $html), 'не «Array»');
    // ошибка в другом поле → форма возвращается с введёнными отпечатками, а не с «Array»
    $warn = []; set_error_handler(function ($no, $s) use (&$warn) { $warn[] = $s; return true; });
    try {
        [, , $html] = pn_route('POST', '/admin/settings', ['do' => 'save', 'phone' => '+7 965 500-29-18', 'renovation_prices' => 'плохо',
            'mortgage_programs' => 'Семейная | 6', 'android_sha256' => pn_al_fp('EF'), '_csrf' => csrf_token()]);
    } finally { restore_error_handler(); }
    pn_eq($warn, [], 'без предупреждений PHP при ошибке');
    pn_ok(str_contains($html, pn_al_fp('EF')), 'введённый отпечаток вернулся в форму');
});
