<?php
/** Сделка на главной кабинета — тёмный блок, как на сайте: этап, шкала по этапам, «Нужно ваше действие». @var array $d (deal_get), $progress; @var int $more — ещё сделок */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$acts = array_values(array_filter($d['files'], fn($f) => $f['act_state'] === 'pending'));
$href = '/kabinet/sdelka/' . (int) $d['id'] . '/';
$sub = implode(' · ', array_filter([PN_DEAL_KINDS[$d['kind']] ?? '', (string) $d['address']]));
$num = 0; foreach ($d['stages'] as $i => $s) if ($s['status'] === 'work') { $num = $i + 1; break; }
?>
<section class="kb-card kb-dark kb-dhero" aria-labelledby="kb-hd">
  <h2 id="kb-hd"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-act"/></svg>Ваша сделка</h2>
  <p class="kb-dhero-t"><a href="<?= $href ?>"><?= $e($d['title']) ?></a></p>
  <?php if ($sub !== ''): ?><p class="kb-muted"><?= $e($sub) ?></p><?php endif ?>
  <p class="kb-stage"><?php if ($progress['current'] !== ''): ?><span class="kb-muted">Этап <?= $num ?: $progress['done'] + 1 ?> из <?= $progress['total'] ?></span><b><?= $e($progress['current']) ?></b>
    <?php else: ?><span class="kb-muted">Готово этапов: <?= $progress['done'] ?> из <?= $progress['total'] ?></span><?php endif ?></p>
  <ol class="kb-seg" aria-label="Готово этапов: <?= $progress['done'] ?> из <?= $progress['total'] ?>">
    <?php foreach ($d['stages'] as $s): ?><li class="is-<?= $e($s['status']) ?>" title="<?= $e($s['title']) ?>"></li><?php endforeach ?>
  </ol>
  <?php if ($acts): ?>
  <div class="kb-need">
    <p><small>Нужно ваше действие</small><?= count($acts) === 1 ? 'Подтвердить ' . $e(mb_strtolower(mb_substr($acts[0]['title'], 0, 1)) . mb_substr($acts[0]['title'], 1)) : 'Подтвердить акты: ' . count($acts) ?></p>
    <a class="kb-btn" href="<?= $href ?>#kb-dacts">Открыть</a>
  </div>
  <?php endif ?>
  <p class="kb-foot-l"><a class="kb-link" href="<?= $href ?>">Этапы, документы и платежи</a><?php if ($more > 0): ?><a class="kb-link" href="/kabinet/sdelka/">Ещё сделок: <?= $more ?></a><?php endif ?></p>
</section>
