<?php /** Нижнее меню сайта на телефоне в браузере (app/appshell.php → pn_web_tabbar): вкладки и вид — как в приложении,
 * иконки — из набора оболочки (appbar.php). id="tabbar" — его прячут при прокрутке вниз shell.js и src/js/46. В приложении скрыто.
 * @var array $tabs; @var bool $rel (страницы сайта — ссылки от <base>, кабинет — от корня) */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$u = fn(string $h) => $rel ? ($h === '/' ? './' : ltrim($h, '/')) : $h; ?>
<nav class="wt" id="tabbar" aria-label="Меню"><?php foreach ($tabs as $t): ?><a class="pa-tab" data-tab="<?= $t['key'] ?>" href="<?= $e($u($t['href'])) ?>"<?= $t['on'] ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#<?= $t['icon'] ?>"/></svg><span><?= $e($t['label']) ?></span></a><?php endforeach ?></nav>
