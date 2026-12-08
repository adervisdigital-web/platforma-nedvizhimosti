<?php
/** Экран «Нет сети»: сервис-воркер показывает его вместо страницы, когда интернета нет и сохранённой копии тоже. Телефон — из настроек.
 *  Скрипт внизу показывает, какие экраны сохранены (кэш pn-pages сервис-воркера) — их можно открыть без сети. @var array $s */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$tel = (string) ($s['phone'] ?? '+7 965 500-29-18'); $telHref = (string) ($s['phone_tel'] ?? '+79655002918');
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#0E0E0F">
<title>Нет сети · Платформа недвижимости</title>
<link rel="icon" href="/favicon.ico">
<link rel="preload" href="/assets/fonts/manrope.woff" as="font" type="font/woff" crossorigin><link rel="stylesheet" href="/assets/css/fonts.css">
<style>
  * { box-sizing: border-box; }
  body {
    margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; grid-template-columns: minmax(0, 1fr);
    padding: calc(24px + env(safe-area-inset-top, 0px)) 20px calc(24px + env(safe-area-inset-bottom, 0px));
    background: #F4F2EE; color: #0E0E0F; font: 400 17px/1.5 Manrope, system-ui, -apple-system, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased;
  }
  main { width: 100%; max-width: 520px; min-width: 0; }
  .mk { display: flex; align-items: center; gap: 12px; margin-bottom: 44px; }
  .mk svg { width: 38px; height: 36px; flex: none; }
  .mk span { font-weight: 300; font-size: 15px; letter-spacing: .42em; }
  .rub { margin: 0 0 8px; font-size: 13px; font-weight: 600; letter-spacing: .06em; color: #6B675F; }
  .rub i, h1 i { display: inline-block; border-radius: 50%; background: #F5553C; }
  .rub i { width: 7px; height: 7px; margin: 0 2px; vertical-align: 1px; }
  h1 { margin: 0 0 14px; font-weight: 300; font-size: clamp(42px, 12vw, 68px); line-height: 1.02; letter-spacing: -.02em; }
  h1 i { width: .17em; height: .17em; margin-left: .06em; }
  p { margin: 0 0 28px; color: #6B675F; max-width: 34ch; }
  .row { display: flex; flex-wrap: wrap; gap: 10px; }
  .btn {
    display: inline-flex; align-items: center; justify-content: center; min-height: 50px; padding: 0 24px; border-radius: 999px;
    background: #D83C24; color: #fff; font-weight: 600; font-size: 16px; text-decoration: none; white-space: nowrap;
  }
  .btn:hover { background: #C4331D; }
  .btn.gh { background: transparent; color: #0E0E0F; box-shadow: inset 0 0 0 1.5px #0E0E0F; }
  .btn:focus-visible { outline: 3px solid rgba(245, 85, 60, .55); outline-offset: 2px; }
  .saved { margin-top: 36px; }
  .saved[hidden] { display: none; }
  .saved h2 { margin: 0 0 10px; font-size: 13px; font-weight: 600; letter-spacing: .06em; color: #6B675F; }
  .saved ul { margin: 0; padding: 0; list-style: none; border-top: 1px solid #E2DED7; }
  .saved a { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-height: 52px; padding: 10px 2px; border-bottom: 1px solid #E2DED7;
    color: #0E0E0F; text-decoration: none; font-weight: 500; }
  .saved a small { color: #6B675F; font-weight: 400; font-size: 13px; white-space: nowrap; }
  .saved a span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>
</head>
<body>
<main>
  <div class="mk"><svg viewBox="0 0 76 72" aria-hidden="true"><path d="M0 72 V24 A24 24 0 0 1 48 24 V72 H33 V26 A9 9 0 0 0 15 26 V72 Z" fill="#0E0E0F"/><circle cx="67" cy="63" r="9" fill="#F5553C"/></svg><span>ПЛАТФОРМА</span></div>
  <p class="rub">[ <i></i> Платформа недвижимости ]</p>
  <h1>Нет сети<i></i></h1>
  <p>Проверьте интернет — страница откроется, как только связь вернётся. Позвонить менеджеру можно и без интернета.</p>
  <div class="row">
    <a class="btn" href="">Обновить</a>
    <a class="btn gh" href="tel:<?= $e($telHref) ?>"><?= $e($tel) ?></a>
  </div>
  <section class="saved" id="saved" hidden aria-labelledby="savedH"><h2 id="savedH">ОТКРОЮТСЯ БЕЗ СЕТИ</h2><ul></ul></section>
</main>
<script><?= pn_inline_js('offline') ?></script>
</body>
</html>
