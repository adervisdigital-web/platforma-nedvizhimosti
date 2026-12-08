<?php /** Статья (app/articles.php). Переменные: $a, $html (pn_article_html — уже экранировано), $others, $crumbs */ ?>
<nav class="pg-bc" aria-label="Навигация"><a href="./">Главная</a> · <a href="stati/">Статьи</a> · <span><?= pn_e($a['title']) ?></span></nav>
<article class="ar">
  <h1 class="ar-h1"><?= pn_e($a['title']) ?><i class="ct-dot" aria-hidden="true"></i></h1>
  <?php if ($a['lead']): ?><p class="ar-lead"><?= pn_e($a['lead']) ?></p><?php endif; ?>
  <?php if ($a['cover']): ?><img class="ar-cover" <?= pn_img_attrs((string) $a['cover'], '(max-width: 900px) 100vw, 860px') ?> alt=""><?php endif; ?>
  <div class="ar-body"><?= $html ?></div>
  <p class="ar-upd">Обновлено <?= pn_e(pn_kb_date(pn_kb_local((string) $a['updated_at']))) ?>. Условия банков и застройщиков меняются — актуальные уточняйте у менеджера.</p>
  <div class="ar-cta"><a class="pg-btn red" href="kvartiry/">Подобрать квартиру</a><a class="pg-btn" href="./#lead" data-lead="quiz" data-title="Консультация" data-want="Вопрос по статье: <?= pn_e($a['title']) ?>" data-ref="stati/<?= pn_e($a['slug']) ?>/">Задать вопрос менеджеру</a></div>
</article>
<?php if ($others): ?>
<section class="ar-more" aria-labelledby="arMore"><h2 id="arMore">Ещё статьи</h2>
  <div class="ar-grid"><?php foreach ($others as $o): ?><a class="ar-card" href="stati/<?= pn_e($o['slug']) ?>/"><span class="ar-b"><b><?= pn_e($o['title']) ?></b></span></a><?php endforeach; ?></div>
</section>
<?php endif; ?>
