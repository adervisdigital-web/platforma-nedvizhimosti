<?php // «Перейти к содержанию» (WCAG 2.4.1): у подстраниц <base href="/"> — в ссылке текущий адрес, иначе «#main» вёл бы на главную
$skipTo = empty($sub) ? '#main' : pn_e(ltrim((string) ($GLOBALS['PN_PATH'] ?? ''), '/') . (($qs = (string) ($_SERVER['QUERY_STRING'] ?? '')) !== '' ? '?' . $qs : '')) . '#main'; ?>
<a class="skipto" href="<?= $skipTo ?>">Перейти к содержанию</a>
<header class="<?= empty($sub) ? 'ontop' : (!empty($hero) ? 'sc ontop' : 'sc') ?>"><div class="w hd">
  <a class="logo" href="<?= !empty($sub) ? './' : '#' ?>" aria-label="Платформа недвижимости — на главную"><svg width="38" height="36" fill="#161617"><use href="#mark"/></svg><span><b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small></span></a>
  <?php if (empty($sub)): ?>
  <nav class="main" aria-label="Разделы"><i class="nd" aria-hidden="true"></i><a class="on" href="#list">Квартиры</a><a href="#calc">Ипотека</a><a href="#houses">Дома</a><a href="#ba">Ремонт</a><a href="<?= pn_cab_href() ?>">Кабинет</a><a href="#rev">Отзывы</a></nav>
  <?php else: $cur = $cur ?? ''; $nl = ['kvartiry' => ['kvartiry/', 'Квартиры'], 'ipoteka' => ['ipoteka/', 'Ипотека'], 'doma' => ['doma/', 'Дома'], 'remont' => ['remont/', 'Ремонт'], 'cab' => [pn_cab_href(), 'Кабинет'], 'rev' => ['./#rev', 'Отзывы']]; ?>
  <nav class="main" aria-label="Разделы"><i class="nd" aria-hidden="true"></i><?php foreach ($nl as $k => [$h, $t]): ?><a<?= $k === $cur ? ' class="on" aria-current="page"' : '' ?> href="<?= $h ?>"><?= $t ?></a><?php endforeach; ?></nav>
  <?php endif; ?>
  <span class="sp"></span>
  <button type="button" class="hicon tel-m" id="mnBtn" aria-label="Открыть меню" aria-expanded="false" aria-controls="mnav"><svg class="ico"><use href="#t-menu"/></svg></button>
  <div class="hb" role="group" aria-label="Связь, сравнение, избранное и кабинет">
    <div class="hb-call">
      <button type="button" class="hb-ph" id="hbPh" aria-expanded="false" aria-controls="hbPop">
        <span class="hb-st"><i class="hb-dot" id="hbDot"></i><span id="hbStatus">на связи</span><span class="hb-clk">Екб <b id="hbClk">--:--</b></span></span>
        <span class="hb-num">+7 965 500-29-18<svg class="hb-car" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5l3 3 3-3"/></svg></span>
      </button>
      <div class="hb-pop" id="hbPop" hidden>
        <a class="hb-it" href="tel:+79655002918"><span class="hb-i"><svg class="ico"><use href="#phone"/></svg></span><span><b>Позвонить</b><small>+7 965 500-29-18</small></span></a>
        <form class="hb-cb" id="hbCb" novalidate><label for="hbTel"><b>Перезвоним в течение 15 минут</b><small id="hbCbNote">Оставьте номер — менеджер наберёт сам</small></label>
          <div class="hb-row"><input id="hbTel" type="tel" autocomplete="tel" placeholder="+7 (___) ___-__-__"><button type="submit" aria-label="Заказать звонок"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8.5 4.5L12 8l-3.5 3.5"/></svg></button></div><label class="cns" id="hbCcL"><input type="checkbox" id="hbCc"> <span>Даю <a href="soglasie/" target="_blank">согласие на обработку персональных данных</a> и принимаю <a href="privacy/" target="_blank">политику</a></span></label></form>
        <button type="button" class="hb-it" data-chat><span class="hb-i"><svg class="ico"><use href="#msg"/></svg></span><span><b>Написать в чат</b><small>отвечаем сразу, 24/7</small></span></button>
        <?php $adr = trim((string) (pn_site_settings()['address'] ?? '')); ?><div class="hb-hrs"><span>Офис<?= $adr !== '' ? ' · ' . pn_e($adr) : '' ?></span><span>ежедневно 9:00–21:00</span></div>
      </div>
    </div>
    <span class="hb-sep" aria-hidden="true"></span>
    <?php if (!pn_config()['demo']): ?><button type="button" class="hb-ic hb-chat" data-chat aria-label="Чат 24/7"><svg class="ico"><use href="#msg"/></svg></button><?php endif ?>
    <button type="button" class="hb-ic" id="favBtn" aria-label="Избранное"><svg class="ico"><use href="#heart"/></svg><span class="hb-tx">Избранное</span><span class="cnt" id="favCnt">0</span></button>
    <button type="button" class="hb-ic" id="cmpBtn" aria-label="Сравнение"><svg class="ico"><use href="#cmp"/></svg><span class="hb-tx">Сравнить</span><span class="cnt" id="cmpCnt">0</span></button>
    <span class="hb-sep" aria-hidden="true"></span>
    <a class="hb-cab" href="<?= pn_cab_href() ?>"><span class="hb-av"><svg viewBox="0 0 76 72" aria-hidden="true"><use href="#mark"/></svg></span><span><?= pn_cab_label() ?></span></a>
  </div>
</div></header>

