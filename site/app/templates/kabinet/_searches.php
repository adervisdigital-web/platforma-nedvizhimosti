<?php
/** Поиск с оповещениями (app/searches.php) — блок «Избранного». @var array $searches — search_list(…, true) */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<section class="kb-card kb-srch" aria-labelledby="kb-sh" data-kb-srch-box>
  <h2 id="kb-sh"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-bell"/></svg>Слежу за поиском</h2>
  <?php if ($searches): ?>
  <p class="kb-muted">Сообщим, когда появится новая подходящая квартира или подешевеет найденная.</p>
  <ul class="kb-srch-l">
    <?php foreach ($searches as $x): ?>
    <li data-kb-srch="<?= (int) $x['id'] ?>"><a href="<?= $e($x['url']) ?>"><b><?= $e($x['title']) ?></b><span><?= (int) $x['n'] ?> <?= pn_ru_plural((int) $x['n'], 'квартира', 'квартиры', 'квартир') ?> сейчас</span></a>
      <button type="button" class="kb-srch-x" data-kb-unwatch="<?= (int) $x['id'] ?>" aria-label="Не следить: <?= $e($x['title']) ?>" title="Не следить"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></li>
    <?php endforeach ?>
  </ul>
  <?php else: ?>
  <p class="kb-muted">Выберите условия в каталоге и нажмите «Следить за новыми» — сообщим о новых квартирах и снижении цены.</p>
  <a class="kb-btn kb-btn-ghost" href="/kvartiry/">Открыть каталог</a>
  <?php endif ?>
</section>
