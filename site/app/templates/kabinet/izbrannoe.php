<?php
/** Избранное: квартиры, отмеченные на сайте (общий список для всех устройств клиента) — карточки как в каталоге сайта.
 *  Гость (приложение до входа): список с телефона (?ids= из pn_fav, ?h= из pn_hfav), «убрать» — только на телефоне.
 *  Проекты домов — отдельным блоком ниже квартир. @var array $items; @var array $houses; @var array $s; @var bool $guest */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$guest = !empty($guest); $login = '/kabinet/vhod/?next=%2Fkabinet%2Fizbrannoe%2F';
$houses = $houses ?? []; $warm = (int) ($s['warm_contour_from'] ?? 0);
?>
<section class="kb-hello" aria-labelledby="kb-fh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Избранное ]</p>
  <h1 id="kb-fh" class="kb-h1">Избранное<i class="kb-pt"></i></h1>
  <p class="kb-lead"><?= $guest ? 'Квартиры, которые вы отметили сердечком на этом устройстве.' : 'Квартиры, которые вы отметили сердечком на сайте, — на всех ваших устройствах.' ?></p>
</section>
<?php /* сравнение — список с этого телефона (pn_cmp); на сайте его открывает «Сравнить» в шапке, в приложении и кабинете — эта карточка */ ?>
<section class="kb-card kb-cmp" data-kb-cmp hidden aria-label="Сравнение">
  <p><b>Сравнение</b><span data-kb-cmp-n></span></p>
  <a class="kb-btn" href="/?open=cmp">Сравнить</a>
</section>
<?php if (!$guest && !empty($selections)) echo pn_render('kabinet/_selections', ['selections' => $selections]);   // подборки от менеджера ?>
<?php $srch = $guest ? null : ($searches ?? []);   // поиск с оповещениями: есть — сверху, нет — подсказка внизу
if ($srch) echo pn_render('kabinet/_searches', ['searches' => $srch]); ?>
<?php if (!$items && !$houses): ?>
<section class="kb-card kb-empty">
  <h2><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-fav"/></svg>Пока пусто</h2>
  <p>Нажмите сердечко на карточке квартиры или проекта дома — она появится здесь.</p>
  <div class="kb-row"><a class="kb-btn kb-btn-ghost" href="/kvartiry/">Выбрать квартиру</a><?php if ($guest): ?><a class="kb-btn" href="<?= $login ?>">Войти</a><?php endif ?></div>
</section>
<?php else: ?>
<?php if ($items): ?>
<?php if ($houses): ?><h2 class="kb-h2">Квартиры<i class="kb-pt"></i></h2><?php endif ?>
<div class="kb-grid" data-kb-favs>
  <?php foreach ($items as $a): $href = '/kvartiry/' . $a['slug'] . '/';
    $place = implode(' · ', array_filter([(string) $a['complex'], (string) $a['district'], $a['floor'] ? $a['floor'] . ($a['floors'] ? '/' . $a['floors'] : '') . ' эт.' : '']));
    $was = pn_price_was($a);                                                          // цена снижена за 30 дней (app/pricewatch.php)
    $tag = $a['special'] ? 'Спецпредложение' : ($a['discount_pct'] ? 'Ниже рынка на ' . $a['discount_pct'] . ' %' : ($was ? 'Подешевела на ' . str_replace(' ', "\u{00A0}", pn_rub($was - (int) $a['price'])) : ''));
    $ppm = (int) round($a['price'] / max(1, $a['area']));
    $pay = pn_apt_pay($a, $s); ?>
  <article class="kb-card kb-apt" data-kb-fav="<?= (int) $a['id'] ?>">
    <div class="kb-apt-top">
      <a class="kb-apt-ph" href="<?= $e($href) ?>" tabindex="-1" aria-hidden="true"><img <?= pn_kb_img($a['photos'][0] ?? 'kv_empty') ?> alt="" loading="lazy"></a>
      <?php if ($tag !== ''): ?><span class="kb-apt-tag"><?= $e($tag) ?></span><?php endif ?>
      <button class="kb-apt-heart" type="button" <?= $guest ? 'data-kb-unfav-local' : 'data-kb-unfav' ?>="<?= (int) $a['id'] ?>" aria-label="Убрать из избранного" title="Убрать из избранного"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-heart"/></svg></button>
    </div>
    <div class="kb-apt-b">
      <h2 class="kb-apt-t"><a href="<?= $e($href) ?>"><?= $e(pn_rooms((int) $a['rooms'])) ?>, <?= $e(pn_area($a['area'])) ?></a></h2>
      <?php if ($place !== ''): ?><p class="kb-muted"><?= $e($place) ?></p><?php endif ?>
      <p class="kb-apt-ok"><?= $a['market'] === 'new' ? 'Застройщик проверен' : 'Сделка проверена юристом' ?></p>
      <div class="kb-apt-foot">
        <p class="kb-apt-p"><b><?= $e(pn_rub((int) $a['price'])) ?></b><?php if ($was): ?><s><?= $e(pn_rub($was)) ?></s><?php endif ?><span><?= $e(pn_rub($ppm)) ?> за м²</span></p>
        <?php if ($pay > 0): ?><p class="kb-apt-pay"><span>В ипотеку</span><b>от <?= $e(pn_rub($pay)) ?>/мес</b></p><?php endif ?>
      </div>
      <div class="kb-row"><a class="kb-btn" href="<?= $e($href) ?>">Записаться на просмотр</a></div>
    </div>
  </article>
  <?php endforeach ?>
</div>
<?php endif ?>
<?php if ($houses): ?>
<h2 class="kb-h2" id="kb-hfh">Проекты домов<i class="kb-pt"></i></h2>
<div class="kb-grid" data-kb-hfavs>
  <?php foreach ($houses as $h): $href = '/doma/' . $h['slug'] . '/'; $price = $warm * (int) $h['n']; ?>
  <article class="kb-card kb-apt" data-kb-hfav="<?= $e($h['slug']) ?>">
    <div class="kb-apt-top">
      <a class="kb-apt-ph" href="<?= $e($href) ?>" tabindex="-1" aria-hidden="true"><img <?= pn_kb_img('houses/' . ($h['ph'][0] ?? '')) ?> alt="" loading="lazy"></a>
      <button class="kb-apt-heart" type="button" <?= $guest ? 'data-kb-unhfav-local' : 'data-kb-unhfav' ?>="<?= $e($h['slug']) ?>" aria-label="Убрать проект из избранного" title="Убрать из избранного"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-heart"/></svg></button>
    </div>
    <div class="kb-apt-b">
      <h2 class="kb-apt-t"><a href="<?= $e($href) ?>"><?= $e($h['line'] . ' ' . $h['n']) ?></a></h2>
      <p class="kb-muted"><?= (int) $h['n'] ?>&nbsp;м² · <?= (int) $h['fl'] ?>&nbsp;<?= pn_ru_plural((int) $h['fl'], 'этаж', 'этажа', 'этажей') ?> · комнаты: <?= $e($h['rooms']) ?></p>
      <p class="kb-apt-ok">Строим своими бригадами</p>
      <?php if ($price > 0): ?><div class="kb-apt-foot">
        <p class="kb-apt-p"><b>от <?= $e(pn_rub($price)) ?></b><span>тёплый контур</span></p>
        <p class="kb-apt-pay"><span>Рассрочка 0 %</span><b>от <?= $e(pn_rub((int) round($price * .7 / 60))) ?>/мес</b></p>
      </div><?php endif ?>
      <div class="kb-row"><a class="kb-btn kb-btn-ghost" href="<?= $e($href) ?>">Смотреть проект</a></div>
    </div>
  </article>
  <?php endforeach ?>
</div>
<?php endif ?>
<?php if ($guest): ?><p class="kb-gfav-in"><a class="kb-btn kb-btn-ghost" href="<?= $login ?>">Войти, чтобы избранное было на всех устройствах</a></p><?php endif ?>
<?php endif ?>
<?php if ($srch === []) echo pn_render('kabinet/_searches', ['searches' => []]); ?>
