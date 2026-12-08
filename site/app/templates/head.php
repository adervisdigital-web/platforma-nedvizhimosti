<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><?= $base_tag ?? "" ?>
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php if (!pn_config()['demo']): ?><script src="assets/js/appmode.js"></script><?php else: ?><script>document.documentElement.classList.add("js")</script><?php endif ?>
<?= $seo_head ?>
<?php if (!pn_config()['demo']): ?><?= pn_webmaster_meta() ?><?php endif ?>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='-6 -6 88 84'%3E%3Crect x='-6' y='-6' width='88' height='84' rx='18' fill='%230E0E0F'/%3E%3Cpath d='M0 72 V24 A24 24 0 0 1 48 24 V72 H33 V26 A9 9 0 0 0 15 26 V72 Z' fill='%23F4F2EE'/%3E%3Ccircle cx='67' cy='63' r='9' fill='%23F5553C'/%3E%3C/svg%3E">
<?php if (isset($order)): ?><link rel="preload" as="image" href="assets/img/ekb_dusk-1600.webp" imagesrcset="assets/img/ekb_dusk-960.webp 960w, assets/img/ekb_dusk-1600.webp 1600w, assets/img/ekb_dusk-1920.webp 1920w, assets/img/ekb_dusk.jpg 2880w" imagesizes="100vw" fetchpriority="high"><?php endif; ?>
<link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
<?php if (pn_config()['demo']): ?><link rel="manifest" href="assets/icons/site.webmanifest">
<?php else: ?><link rel="manifest" href="manifest.webmanifest">
<?php endif ?>
<?= $jsonld ?>
<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
<link rel="preload" href="assets/fonts/manrope.woff" as="font" type="font/woff" crossorigin><link rel="stylesheet" href="assets/css/fonts.css">
<link rel="stylesheet" href="assets/css/site.css"><link rel="stylesheet" href="assets/css/lq.css">
<link rel="stylesheet" href="assets/css/fx.css">
<?php if (!pn_config()['demo']): ?><link rel="stylesheet" href="assets/css/appshell.css"><?= pn_ios_startup_links('') ?><?php endif ?>
<link rel="stylesheet" href="assets/css/appscreens.css"><link rel="stylesheet" href="assets/css/splash.css"><link rel="stylesheet" href="assets/css/install.css"><?php /* и в витрине: прячет разметку экранов приложения (.pa-only) */ ?>
<script src="assets/js/fx.js" defer></script>
<?php /* подборка: в адресе — ключ к ней, в заголовке — имя клиента; в Метрику не отдаём */ ?>
<?php if (!pn_config()['demo'] && ($ym = pn_metrika_id()) !== '' && !str_starts_with((string) ($GLOBALS['PN_PATH'] ?? ''), '/podborka/')): ?><script src="assets/js/metrika.js" data-ym="<?= $ym ?>" defer></script><?php endif ?>
<?php if (!pn_config()['demo']): ?><?= pn_spec_tag() ?><script src="assets/js/kbsync.js" defer></script><script src="assets/js/pwa.js" defer></script><script src="assets/js/appshell.js" defer></script><?php endif ?>
</head>
