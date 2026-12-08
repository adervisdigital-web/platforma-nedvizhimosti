<?php
/** Лента уведомлений (новые — с меткой; при открытии отмечаются прочитанными). @var array $items */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<section class="kb-hello" aria-labelledby="kb-nh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Уведомления ]</p>
  <h1 id="kb-nh" class="kb-h1">Уведомления<i class="kb-pt"></i></h1>
  <p class="kb-lead">Записи на просмотр, документы, акты и платежи. Те же сообщения приходят в Telegram — если он подключён.</p>
</section>
<?php if (!$items): ?>
<section class="kb-card kb-empty">
  <h2><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-bell"/></svg>Пока тихо</h2>
  <p>Здесь появятся подтверждения записей, новые документы и напоминания о платежах.</p>
</section>
<?php else: ?>
<ul class="kb-list kb-notes">
  <?php foreach ($items as $n): ?>
  <li class="kb-card<?= $n['read_at'] === null ? ' is-new' : '' ?>">
    <p class="kb-zap-h"><?php if ($n['read_at'] === null): ?><span class="kb-badge">Новое</span><?php endif ?><span class="kb-muted"><?= $e(pn_kb_date(pn_kb_local($n['created_at']))) ?></span></p>
    <h2><?= $n['link'] ? '<a href="' . $e($n['link']) . '">' . $e($n['title']) . '</a>' : $e($n['title']) ?></h2>
    <?php if ($n['body']): ?><p><?= $e($n['body']) ?></p><?php endif ?>
  </li>
  <?php endforeach ?>
</ul>
<?php endif ?>
