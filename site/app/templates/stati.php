<?php /** Статьи — список (app/articles.php). Переменные: $list (опубликованные), $crumbs */ ?>
<nav class="pg-bc" aria-label="Навигация"><a href="./">Главная</a> · <span>Статьи</span></nav>
<div class="ct-head">
  <h1>Статьи<i class="ct-dot" aria-hidden="true"></i></h1>
  <p class="ct-intro">Простым языком о покупке квартиры в Екатеринбурге: проверка застройщика, ипотека, новостройка или вторичка, ремонт.</p>
</div>
<div class="ar-grid">
  <?php foreach ($list as $a): ?>
  <a class="ar-card" href="stati/<?= pn_e($a['slug']) ?>/">
    <?php if ($a['cover']): ?><img <?= pn_img_attrs((string) $a['cover'], '(max-width: 700px) 100vw, 33vw') ?> alt="" loading="lazy"><?php endif; ?>
    <span class="ar-b"><b><?= pn_e($a['title']) ?></b><?php if ($a['lead']): ?><span><?= pn_e($a['lead']) ?></span><?php endif; ?></span>
  </a>
  <?php endforeach; ?>
</div>
