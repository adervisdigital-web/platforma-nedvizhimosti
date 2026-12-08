<?php
/** «Главная» приложения: поиск, быстрые подборки, разделы, ленты квартир, ипотека, проекты домов (данные — pn_kb_discover_vars()).
 *  Видна только в приложении (.pa-only), оформление — assets/css/appscreens.css, макет — docs/app_mockup/.
 *  @var int $count, $minPay; @var array $chips, $cats, $best, $ready, $progs, $houses; @var bool $guest */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$S = 'fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"';
$dot = fn($x, $y) => '<circle cx="' . $x . '" cy="' . $y . '" r="2.2" fill="#F5553C"/>';
$ico = [
    'c-new' => '<path d="M6 21V7.5l6-3.5V21M12 10h6v11M4 21h16M8.5 10h1M8.5 13.5h1M8.5 17h1M14.7 13.5h.6M14.7 17h.6" ' . $S . '/>' . $dot(19.5, 5.5),
    'c-sec' => '<circle cx="8.5" cy="15.5" r="4" ' . $S . '/><path d="m11.4 12.6 7.6-7.6M15.8 8.2l2.4 2.4M13.6 10.4l1.9 1.9" ' . $S . '/>' . $dot(19.3, 19.3),
    'c-house' => '<path d="M3.8 11.6 12 5l8.2 6.6M6.2 9.8v10.7h11.6V9.8M10 20.5v-5h4v5" ' . $S . '/>' . $dot(19.6, 4.6),
    'c-rem' => '<rect x="3.5" y="4" width="13" height="5.2" rx="1.6" ' . $S . '/><path d="M16.5 6.6h3v5.2h-8.3v2.8M9.8 14.6h2.8v6.2H9.8z" ' . $S . '/>' . $dot(19.4, 19.3),
];
$kv = fn(int $n) => $n . "\u{00a0}" . pn_ru_plural($n, 'квартира', 'квартиры', 'квартир');
$sub = fn(string $t, int $n) => match ($t) { 'Дома' => $n . "\u{00a0}" . pn_ru_plural($n, 'проект', 'проекта', 'проектов'), 'Ремонт' => 'под ключ', default => $kv($n) };
$rail = function (array $list) { echo pn_render('kabinet/_rail', ['list' => $list]); };   // те же карточки — у «Вы смотрели» (pn_kb_seen_part)
?>
<div class="ap pa-only">
  <form class="ap-search" action="/kvartiry/" method="get" role="search" aria-label="Поиск квартир">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5" <?= $S ?>/><path d="M16 16l4.5 4.5" <?= $S ?>/></svg>
    <input type="search" name="q" placeholder="ЖК, район или улица" autocomplete="off" enterkeyhint="search" aria-label="ЖК, район или улица">
    <a class="ap-sf" href="/kvartiry/#filters" aria-label="Фильтры каталога"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9.5M18.5 7H20M4 17h3.5M12.5 17H20" <?= $S ?>/><circle cx="16" cy="7" r="2.3" <?= $S ?>/><circle cx="10" cy="17" r="2.3" <?= $S ?>/></svg></a>
  </form>
  <?php if ($chips): ?>
  <nav class="ap-chips" aria-label="Быстрые подборки"><?php foreach ($chips as [$h, $t, $n]): ?><a href="<?= $e($h) ?>"><?= $e($t) ?> <small><?= $n ?></small></a><?php endforeach ?></nav>
  <?php endif ?>
  <nav class="ap-cats" aria-label="Разделы">
    <?php foreach ($cats as [$h, $i, $t, $n]): ?>
    <a href="<?= $e($h) ?>"><i><svg viewBox="0 0 24 24" aria-hidden="true"><?= $ico[$i] ?></svg></i><span><b><?= $e($t) ?></b><small><?= $e($sub($t, $n)) ?></small></span></a>
    <?php endforeach ?>
  </nav>

  <section class="ap-sec" aria-labelledby="ap-seen" data-kb-seen hidden><?php // «Вы смотрели» — с этого телефона (pn_seen), карточки подгружает kabinet.js ?>
    <div class="ap-sh"><h2 id="ap-seen">Вы смотрели</h2></div>
    <div class="ap-rail" role="list" data-kb-seen-l></div>
  </section>

  <?php if ($best): ?>
  <section class="ap-sec" aria-labelledby="ap-best">
    <div class="ap-sh"><h2 id="ap-best">Выгодные предложения</h2><a href="/kvartiry/skidki/">Все</a></div>
    <div class="ap-rail" role="list"><?php $rail($best) ?></div>
  </section>
  <?php endif ?>

  <?php if ($minPay > 0): ?>
  <a class="ap-mort" href="/ipoteka/">
    <span class="ap-mk"><i></i>Ипотека</span>
    <b class="ap-mh">Платёж от <?= $e(pn_rub((int) (floor($minPay / 100) * 100))) ?> в&nbsp;месяц</b>
    <span class="ap-mp">Посчитайте платёж и подайте заявку сразу в несколько банков — бесплатно.</span>
    <?php if ($progs): ?><span class="ap-rates"><?php foreach ($progs as [$n, $r]): ?><span><?= $e($n) ?> <b><?= $e($r) ?></b></span><?php endforeach ?></span><?php endif ?>
    <span class="ap-go">Посчитать платёж</span>
  </a>
  <?php endif ?>

  <?php if ($ready): ?>
  <section class="ap-sec" aria-labelledby="ap-ready">
    <div class="ap-sh"><h2 id="ap-ready">Дом уже сдан</h2><a href="/kvartiry/gotovye-novostroyki/">Все</a></div>
    <div class="ap-rail" role="list"><?php $rail($ready) ?></div>
  </section>
  <?php endif ?>

  <?php if ($houses): ?>
  <section class="ap-sec" aria-labelledby="ap-houses">
    <div class="ap-sh"><h2 id="ap-houses">Проекты домов</h2><a href="/doma/">Все</a></div>
    <div class="ap-rail" role="list"><?php foreach ($houses as $h): ?>
      <a class="ap-card ap-house" href="<?= $e($h['href']) ?>" role="listitem"><span class="ap-ph"><img <?= pn_kb_img($h['img'], '210px') ?> alt="" loading="lazy"></span>
        <b class="ap-pr"><?= $e($h['title']) ?></b><span class="ap-wh"><?= $e($h['line']) ?></span></a>
    <?php endforeach ?></div>
  </section>
  <?php endif ?>

  <?php if ($guest): ?>
  <a class="ap-inv" href="/kabinet/vhod/"><i><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-user"/></svg></i>
    <span><b>Войдите по номеру</b><small>Избранное и записи — на всех устройствах</small></span><span class="ap-go">Войти</span></a>
  <?php endif ?>
</div>
