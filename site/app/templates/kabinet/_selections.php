<?php
/** Подборки от менеджера (app/selections.php) — блок «Избранного». @var array $selections — sel_for_client() */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<section class="kb-card kb-srch" aria-labelledby="kb-pbh">
  <h2 id="kb-pbh"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-fav"/></svg>Подборки от менеджера</h2>
  <ul class="kb-srch-l">
    <?php foreach ($selections as $x): $n = count(sel_ids($x)); $lk = count(sel_ids($x, 'liked')); ?>
    <li><a href="/podborka/<?= $e($x['token']) ?>/"><b><?= $e($x['title']) ?></b><span><?= $n ?> <?= pn_ru_plural($n, 'квартира', 'квартиры', 'квартир') ?><?= $lk ? ' · нравится: ' . $lk : '' ?> · <?= $e(pn_kb_date(pn_kb_local((string) $x['created_at']))) ?></span></a></li>
    <?php endforeach ?>
  </ul>
</section>
