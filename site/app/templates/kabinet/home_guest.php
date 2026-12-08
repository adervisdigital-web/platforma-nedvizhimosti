<?php
/** Главная кабинета для гостя (до входа). В приложении — свой экран (kabinet/_discover, .pa-only), в браузере — прежний (.pa-web): подбор квартиры, подборки, направления, вход. Поиск ведёт в каталог с его фильтрами
 *  (t — новостройки/вторичка, r — комнаты, 4 = 4+, pmax — бюджет в млн ₽). @var array $cats; @var int $count; @var array $s */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$kv = fn(int $n) => $n . ' ' . pn_ru_plural($n, 'квартира', 'квартиры', 'квартир');
?>
<?= pn_render('kabinet/_discover', pn_kb_discover_vars() + ['guest' => true]) ?>
<div class="pa-web">
<section class="kb-hello" aria-labelledby="kb-gh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Екатеринбург · новостройки и вторичка ]</p>
  <h1 id="kb-gh" class="kb-h1">Квартиры, за которые мы ручаемся<i class="kb-pt"></i></h1>
  <p class="kb-lead">Проверяем застройщиков и продавцов сами, сделки — через эскроу. Сейчас в продаже <b><?= $e($kv($count)) ?></b>.</p>
</section>

<form class="kb-card kb-gsearch" action="/kvartiry/" method="get" role="search" aria-label="Подбор квартиры" data-kb-gsearch>
  <fieldset class="kb-gf"><legend>Что ищем</legend>
    <div class="kb-gseg">
      <?php foreach (['' => 'Все', 'new' => 'Новостройки', 'sec' => 'Вторичка'] as $v => $l): ?>
      <label><input type="radio" name="t" value="<?= $v ?>"<?= $v === '' ? ' checked' : '' ?>><span><?= $l ?></span></label>
      <?php endforeach ?>
    </div>
  </fieldset>
  <fieldset class="kb-gf"><legend>Комнаты</legend>
    <div class="kb-gseg kb-gseg-r">
      <?php foreach (['' => 'Любые', '0' => 'Студия', '1' => '1', '2' => '2', '3' => '3', '4' => '4+'] as $v => $l): ?>
      <label><input type="radio" name="r" value="<?= $v ?>"<?= $v === '' ? ' checked' : '' ?>><span><?= $l ?></span></label>
      <?php endforeach ?>
    </div>
  </fieldset>
  <label class="kb-field"><span>Бюджет до, млн ₽</span><input name="pmax" inputmode="decimal" autocomplete="off" placeholder="Любой" maxlength="6"></label>
  <button class="kb-btn" type="submit">Показать квартиры</button>
</form>

<?php if ($cats): ?>
<section class="kb-gsec" aria-labelledby="kb-gc">
  <h2 id="kb-gc" class="kb-h2">Подборки</h2>
  <div class="kb-gcats" role="list">
    <?php foreach ($cats as $c): ?>
    <a class="kb-gcat<?= $c['img'] === '' ? ' is-red' : '' ?>" role="listitem" href="<?= $e($c['href']) ?>">
      <?php if ($c['img'] !== ''): ?><img <?= pn_kb_img($c['img'], '200px') ?> alt="" loading="lazy"><?php endif ?>
      <b><?= $e($c['title']) ?></b><small><?= $e($kv($c['n'])) ?></small>
    </a>
    <?php endforeach ?>
  </div>
</section>
<?php endif ?>

<nav class="kb-tiles kb-g3" aria-label="Направления">
  <?php foreach ([['/doma/', 'houses/y195_1', 'Дома', 'рассрочка 0 %'], ['/remont/', 'ba_after', 'Ремонт', 'под ключ'], ['/ipoteka/', 'keys', 'Ипотека', 'подберём банк']] as [$h, $img, $t, $sub]): ?>
  <a class="kb-tile" href="<?= $h ?>"><img <?= pn_kb_img($img, '(min-width: 900px) 25vw, 50vw') ?> alt="" loading="lazy"><b><?= $t ?><i class="kb-pt"></i></b><small><?= $sub ?></small></a>
  <?php endforeach ?>
</nav>

<section class="kb-card kb-dark kb-glogin" aria-labelledby="kb-gl">
  <h2 id="kb-gl"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-door"/></svg>Войдите по номеру телефона</h2>
  <p class="kb-muted">Записи на просмотр, ход сделки, документы и уведомления — в одном месте. Избранное сохранится на всех устройствах.</p>
  <div class="kb-row"><a class="kb-btn" href="/kabinet/vhod/">Войти</a></div>
</section>
</div>
