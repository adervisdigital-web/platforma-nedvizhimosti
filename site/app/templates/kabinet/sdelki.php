<?php
/** Список сделок клиента (если их несколько) или подсказка, что раздел появится после договора. @var array $items */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<section class="kb-hello" aria-labelledby="kb-sh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Сделки ]</p>
  <h1 id="kb-sh" class="kb-h1">Сделки<i class="kb-pt"></i></h1>
</section>
<?php if (!$items): ?>
<section class="kb-card kb-empty">
  <h2><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-act"/></svg>Сделки пока нет</h2>
  <p>Раздел появится после договора: этапы, акты, документы и график платежей.</p>
</section>
<?php else: ?>
<div class="kb-grid">
  <?php foreach ($items as $d): ?>
  <a class="kb-card kb-dlink" href="/kabinet/sdelka/<?= (int) $d['id'] ?>/">
    <p class="kb-zap-h"><span class="kb-badge"><?= $e(PN_DEAL_KINDS[$d['kind']] ?? '') ?></span><?= $d['status'] === 'done' ? '<span class="kb-muted">завершена</span>' : '' ?></p>
    <h2><?= $e($d['title']) ?></h2>
  </a>
  <?php endforeach ?>
</div>
<?php endif ?>
