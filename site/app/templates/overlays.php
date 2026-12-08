<?php $cur = $cur ?? ''; $wt = pn_web_tabbar($GLOBALS['PN_PATH'] ?? '/');   /* нижнее меню телефона: как вкладки приложения, одно на сайте и в кабинете */ ?>
<?php if ($wt !== ''): echo $wt; else: /* витрина (demo) — прежнее меню */ ?>
<nav class="tabbar tb2" id="tabbar" aria-label="Меню приложения">
  <a<?= $cur === 'kvartiry' ? ' class="on"' : '' ?> href="kvartiry/"><svg class="tic"><use href="#t-search"/></svg><span>Квартиры</span></a>
  <a<?= $cur === 'doma' ? ' class="on"' : '' ?> href="doma/"><svg class="tic"><use href="#t-door"/></svg><span>Дома</span></a>
  <a<?= $cur === 'ipoteka' ? ' class="on"' : '' ?> href="ipoteka/"><svg class="tic"><use href="#t-pct"/></svg><span>Ипотека</span></a>
  <a<?= $cur === 'remont' ? ' class="on"' : '' ?> href="remont/"><svg class="tic"><use href="#t-ren"/></svg><span>Ремонт</span></a>
  <a href="#" data-chat><svg class="tic"><use href="#t-chat"/></svg><span>Чат 24/7</span></a>
</nav>
<?php endif ?>
<div class="mnav" id="mnav" role="dialog" aria-modal="true" aria-label="Меню" hidden>
  <div class="mn-top"><span class="mn-st"><i></i><span id="mnSt">на связи</span></span><button type="button" class="mn-app" data-pn-install hidden aria-label="Установить приложение"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="mn-app-l">Установить приложение</span><span class="mn-app-s">Приложение</span></button><button type="button" class="mn-x" id="mnX" aria-label="Закрыть меню">×</button></div>
  <nav class="mn-l" aria-label="Разделы">
    <?php if (empty($sub)): ?><a href="#list">Квартиры</a><a href="#houses">Дома</a><a href="#ba">Ремонт</a><a href="#calc">Ипотека</a><a href="#how">Как мы проверяем</a><a href="#rev">Отзывы</a><?php else: ?><a href="./">Главная</a><a href="kvartiry/">Квартиры</a><a href="doma/">Дома</a><a href="remont/">Ремонт</a><a href="ipoteka/">Ипотека</a><a href="./#how">Как мы проверяем</a><a href="./#rev">Отзывы</a><?php endif; ?><a href="rieltoram/">Риелторам</a><a href="zastroyshchikam/">Застройщикам</a>
  </nav>
  <div class="mn-c">
    <a class="mn-tel" href="tel:+79655002918">+7 965 500-29-18</a>
    <div class="mn-b"><a class="btn red" href="tel:+79655002918">Позвонить</a><button type="button" class="btn ghost" data-chat>Чат 24/7</button></div>
    <a class="mn-cab" href="<?= pn_cab_href() ?>"><svg viewBox="0 0 76 72" aria-hidden="true"><use href="#mark"/></svg>Личный кабинет</a>
  </div>
</div>

<?php if (empty($sub)): ?><dialog class="dlg" id="dlg" aria-labelledby="dlgT"><div class="dh"><h3 id="dlgT"></h3><button type="button" id="dlgX" aria-label="Закрыть">×</button></div><div class="db" id="dlgB"></div></dialog><?php endif; ?>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<button class="chatfab" id="chatFab" aria-expanded="false" aria-controls="chat"><i><svg class="ico cf-ic" style="width:18px;height:18px"><use href="#msg"/></svg><span class="cf-d" aria-hidden="true"><b></b><b></b><b></b></span></i><span class="cf-t"><b>Спросить</b><small>ответим 24/7</small></span></button>
<div class="chat" id="chat" role="dialog" aria-label="Помощник Платформы" hidden>
  <div class="ch-h"><svg width="30" height="28" fill="#F4F2EE"><use href="#mark"/></svg><div><b>Помощник Платформы</b><small><i></i>онлайн · отвечает круглосуточно</small></div><button class="ch-x" id="chatX" aria-label="Закрыть">×</button></div>
  <div class="ch-b" id="chatLog" aria-live="polite"></div>
  <div class="ch-q" id="chatQ"></div>
  <form class="ch-f" id="chatForm"><input id="chatIn" placeholder="Напишите вопрос" aria-label="Ваш вопрос" autocomplete="off"><button aria-label="Отправить">→</button></form>
  <div class="ch-m"><?= pn_msgr_link('tg') ?><?= pn_msgr_link('max') ?><a href="tel:+79655002918">Позвонить</a></div>
</div>

