<?php
/** Каркас страницы кабинета. @var string $title, $tab, $body, $csrf, $masked; @var ?array $client; @var array $s */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$op = pn_operator($s);                                                          // телефон, адрес, реквизиты — из настроек, как в подвале сайта
$tabs = [
    'home' => ['/kabinet/', 'Главная', 't-door'],
    'fav'  => ['/kabinet/izbrannoe/', 'Избранное', 't-fav'],
    'zap'  => ['/kabinet/zapisi/', 'Записи', 't-cal'],
    'chat' => ['/kabinet/chat/', 'Чат', 't-msg'],
    'prof' => ['/kabinet/profil/', 'Профиль', 't-user'],
];
if (!empty($hasDeal)) $tabs = array_slice($tabs, 0, 3, true) + ['deal' => ['/kabinet/sdelka/', 'Сделка', 't-act']] + array_slice($tabs, 3, null, true);
$chatN = (int) ($chatUnread ?? 0);                                                // непрочитанные ответы менеджера — число у «Чат»
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<script src="/assets/js/appmode.js"></script>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#F4F2EE">
<title><?= $e($title) ?> · Платформа недвижимости</title>
<link rel="icon" href="/favicon.ico">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Платформа">
<?= pn_ios_startup_links('/') ?>
<link rel="preload" href="/assets/fonts/manrope.woff" as="font" type="font/woff" crossorigin><link rel="stylesheet" href="/assets/css/fonts.css">
<link rel="stylesheet" href="/assets/css/kabinet.css">
<link rel="stylesheet" href="/assets/css/appshell.css">
<link rel="stylesheet" href="/assets/css/appscreens.css">
<link rel="stylesheet" href="/assets/css/splash.css">
<link rel="stylesheet" href="/assets/css/install.css">
<script src="/assets/js/pwa.js" defer></script>
<script src="/assets/js/kabinet.js" defer></script>
<?= pn_spec_tag() ?><script src="/assets/js/appshell.js" defer></script>
</head>
<body class="kb<?= $client ? ' kb-in' : '' ?>" data-csrf="<?= $e($csrf) ?>"<?= !empty($vapid) ? ' data-vapid="' . $e($vapid) . '"' : '' ?>>
<?= pn_render('splash', ['inline' => false]) ?>
<svg class="kb-sprite" aria-hidden="true" focusable="false">
  <symbol id="mark" viewBox="0 0 76 72"><path d="M0 72 V24 A24 24 0 0 1 48 24 V72 H33 V26 A9 9 0 0 0 15 26 V72 Z"/><circle cx="67" cy="63" r="9" fill="#F5553C"/></symbol>
  <symbol id="t-door" viewBox="0 0 24 24"><path d="M4.5 21V10a6 6 0 0 1 12 0v11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M8.5 21v-9.5a2 2 0 0 1 4 0V21" fill="none" stroke="currentColor" stroke-width="1.6"/><circle class="td" style="fill:var(--td,currentColor)" cx="20" cy="19" r="2.2"/></symbol>
  <symbol id="t-fav" viewBox="0 0 24 24"><path d="M12 20s-7.5-4.4-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 2-1 3.8-2.4 5.3" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="17.6" cy="18.6" r="2.2"/></symbol>
  <symbol id="t-cal" viewBox="0 0 24 24"><rect x="3.5" y="5.5" width="17" height="15" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3.5 10h17M8 3.5v4M16 3.5v4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="15.5" cy="15.5" r="2"/></symbol>
  <symbol id="t-act" viewBox="0 0 24 24"><path d="M6 3.5h8l4 4V20.5H6z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8.8 13.5l2 2 3.5-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="18" cy="19" r="2.4"/></symbol>
  <symbol id="t-user" viewBox="0 0 24 24"><circle cx="11" cy="8" r="3.6" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M4 20.5c.6-3.6 3.4-5.7 7-5.7 1.6 0 3 .4 4.2 1.2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="18.6" cy="19" r="2.2"/></symbol>
  <symbol id="t-doc" viewBox="0 0 24 24"><path d="M5.5 3.5h9l4 4V20.5h-13z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8.5 11.5h7M8.5 15h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="16.5" cy="15" r="1.6"/></symbol>
  <symbol id="t-pct" viewBox="0 0 24 24"><path d="M18 5L6 19" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle cx="7" cy="7" r="2.6" fill="none" stroke="currentColor" stroke-width="1.6"/><circle class="td" style="fill:var(--td,currentColor)" cx="17" cy="17" r="2.8"/></symbol>
  <symbol id="t-bell" viewBox="0 0 24 24"><path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="12" cy="21" r="1.7"/></symbol>
  <symbol id="t-app" viewBox="0 0 24 24"><rect x="6" y="2.8" width="12" height="18.4" rx="2.6" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M10.2 5.8h3.6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="12" cy="17" r="1.7"/></symbol>
  <symbol id="t-pin" viewBox="0 0 24 24"><path d="M12 21s-6.5-5.9-6.5-11a6.5 6.5 0 0 1 13 0c0 5.1-6.5 11-6.5 11z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="12" cy="10" r="2.2"/></symbol>
  <symbol id="t-phone" viewBox="0 0 24 24"><path d="M7.5 3.5h3l1.5 4.5-2.2 1.6a10.5 10.5 0 0 0 4.6 4.6l1.6-2.2 4.5 1.5v3A2 2 0 0 1 18.4 20.5 15 15 0 0 1 3.5 5.6 2 2 0 0 1 5.5 3.5z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></symbol>
  <symbol id="t-msg" viewBox="0 0 24 24"><path d="M4 5.5h16v10.5H10l-4.5 3.5V16H4z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="15.5" cy="10.8" r="1.4"/><circle cx="8.5" cy="10.8" r="1" fill="currentColor"/><circle cx="12" cy="10.8" r="1" fill="currentColor"/></symbol>
  <symbol id="t-send" viewBox="0 0 24 24"><path d="M4 12 20 4l-4.5 16-3.5-6.5z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M12 13.5 20 4" fill="none" stroke="currentColor" stroke-width="1.6"/></symbol>
  <symbol id="t-heart" viewBox="0 0 24 24"><path d="M12 20.3s-8-4.7-8-10.6A4.6 4.6 0 0 1 12 6.9a4.6 4.6 0 0 1 8 2.8c0 5.9-8 10.6-8 10.6z" fill="currentColor"/></symbol>
  <symbol id="t-tg" viewBox="0 0 24 24"><path d="M20.5 4.5 3.8 11.1c-.9.4-.9 1.6.1 1.9l4.1 1.3 1.6 5c.3.8 1.3 1 1.9.4l2.3-2.3 4.4 3.2c.7.5 1.7.1 1.9-.8l2.6-13.6c.2-1.1-.9-2-2.2-1.7z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m8 14.3 9.3-6.2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></symbol>
</svg>
<a class="kb-skip" href="#main">К содержимому</a>
<header class="kb-top">
  <a class="kb-logo" href="<?= $client ? '/kabinet/' : '/' ?>" aria-label="<?= $client ? 'Личный кабинет — главная' : 'Платформа недвижимости — на сайт' ?>">
    <svg viewBox="0 0 76 72" aria-hidden="true"><use href="#mark"/></svg><span><b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small></span>
  </a>
  <?php if ($client): ?>
  <nav class="kb-nav" aria-label="Разделы кабинета">
    <?php foreach ($tabs as $k => [$href, $label]): ?><a href="<?= $href ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $label ?><?php if ($k === 'chat' && $chatN): ?><b class="kb-nav-n" aria-label="новых: <?= $chatN ?>"><?= $chatN > 9 ? '9+' : $chatN ?></b><?php endif ?></a><?php endforeach ?>
  </nav>
  <div class="kb-who">
    <a class="kb-site" href="/">На сайт</a><i class="kb-sep" aria-hidden="true"></i>
    <?php $un = (int) ($unread ?? 0); ?>
    <a class="kb-bell" href="/kabinet/uvedomleniya/" data-kb-unread="<?= $un ?>" aria-label="Уведомления<?= $un ? ': новых ' . $un : '' ?>"<?= $tab === '' && str_contains($title, 'Уведомления') ? ' aria-current="page"' : '' ?>>
      <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-bell"/></svg><?php if ($un): ?><b><?= $un > 9 ? '9+' : $un ?></b><?php endif ?>
    </a>
    <i class="kb-sep" aria-hidden="true"></i><span class="kb-ph"><?= $e($masked) ?></span>
    <button class="kb-out" type="button" data-kb-logout>Выйти</button>
  </div>
  <?php else: ?>
  <div class="kb-who">
    <a class="kb-site" href="tel:<?= $e($op['phone_tel']) ?>"><?= $e($op['phone']) ?></a>
    <a class="kb-out" href="/">На сайт</a>
  </div>
  <?php endif ?>
</header>
<main class="kb-main" id="main">
<?= $body ?>
</main>
<footer class="kb-foot"><div class="kb-foot-in">
  <p class="kb-fbig" aria-hidden="true">Ставим точку<i class="kb-pt"></i></p>
  <div class="kb-fgr">
    <div>
      <a class="kb-logo" href="/" aria-label="Платформа недвижимости — на сайт"><svg viewBox="0 0 76 72" aria-hidden="true"><use href="#mark"/></svg><span><b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small></span></a>
      <p class="kb-ftel"><a href="tel:<?= $e($op['phone_tel']) ?>"><?= $e($op['phone']) ?></a></p>
      <p><?= $e($op['address']) ?></p>
      <p>Ежедневно 9:00–21:00</p>
    </div>
    <nav aria-label="Сайт"><p class="kb-fh">Сайт</p><a href="/kvartiry/">Квартиры</a><a href="/doma/">Дома</a><a href="/remont/">Ремонт</a><a href="/ipoteka/">Ипотека</a></nav>
    <nav aria-label="Кабинет"><p class="kb-fh">Кабинет</p><?php if ($client): ?><?php foreach ($tabs as [$href, $label]): ?><a href="<?= $href ?>"><?= $label ?></a><?php endforeach ?><a href="/kabinet/uvedomleniya/">Уведомления</a><?php else: ?><a href="/kabinet/vhod/">Вход по номеру</a><a href="/privacy/">Персональные данные</a><?php endif ?></nav>
  </div>
  <div class="kb-fbot"><span><?= $e($op['name']) ?> · ИНН <?= $e($op['inn']) ?> · ОГРНИП <?= $e($op['ogrnip']) ?></span><a href="/privacy/">Политика обработки персональных данных</a><a href="/soglasie/">Согласие на обработку персональных данных</a></div>
</div></footer>
<?= pn_app_chrome($GLOBALS['PN_PATH'] ?? '/kabinet/', $title, null, ['client' => $client, 'deals' => (int) ($deals ?? 0), 'unread' => (int) ($unread ?? 0)]) ?>
<?= pn_web_tabbar($GLOBALS['PN_PATH'] ?? '/kabinet/', ['client' => $client, 'deals' => (int) ($deals ?? 0)]) ?>
</body>
</html>
