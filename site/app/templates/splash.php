<?php /** Заставка «П.» — главная сайта, страницы сайта и кабинет. Видна только при html.pn-splash: его ставит appmode.js при запуске
 *  приложения (раз за сеанс окна) или splash.js на главной сайта (раз в 30 минут). Стили — assets/css/splash.css, поведение — assets/js/splash.js.
 *  @var bool $site — главная сайта (своё правило показа); @var bool $inline — скрипт в странице (сайт) или файлом (кабинет: CSP без встроенных). */
$site = !empty($site); $inline = !empty($inline); ?>
<div class="ldr" id="ldr" aria-hidden="true" data-site="<?= $site ? 1 : 0 ?>">
  <div class="ldr-in"><svg class="ldr-mark" viewBox="0 0 76 72"><path class="ldr-arch" d="M0 72 V24 A24 24 0 0 1 48 24 V72 H33 V26 A9 9 0 0 0 15 26 V72 Z"/><circle class="ldr-dot" cx="67" cy="63" r="9"/></svg>
    <div class="ldr-word"><b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small></div></div>
  <span class="ldr-city">Екатеринбург</span><span class="ldr-pc" id="ldrPc">0 %</span><div class="ldr-bar"><i id="ldrBar"></i></div>
</div>
<?php if ($inline): ?><script><?= pn_inline_js('splash') ?></script>
<?php else: ?><script src="/assets/js/splash.js" defer></script>
<?php endif ?>
