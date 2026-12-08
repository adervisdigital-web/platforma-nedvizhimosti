<?php
/** Сделка клиента: прогресс, акты на подтверждение, этапы, документы, платежи. @var array $d (deal_get), $progress */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$acts = array_values(array_filter($d['files'], fn($f) => $f['act_state'] === 'pending'));
$docs = array_values(array_filter($d['files'], fn($f) => $f['act_state'] !== 'pending'));
$next = pn_kb_next_payment($d);
$sum = array_sum(array_column($d['payments'], 'amount'));
$paid = array_sum(array_map(fn($p) => $p['status'] === 'paid' ? (int) $p['amount'] : 0, $d['payments']));
$pct = $progress['total'] ? (int) round($progress['done'] * 100 / $progress['total']) : 0;
$sub = implode(' · ', array_filter([PN_DEAL_KINDS[$d['kind']] ?? '', $d['address']]));
$href = preg_match('~^(kvartiry|doma)/[a-z0-9-]+/?$~', (string) $d['object_ref']) ? '/' . rtrim((string) $d['object_ref'], '/') . '/' : '';
?>
<section class="kb-hello" aria-labelledby="kb-dh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Сделка<?= $d['status'] === 'done' ? ' · завершена' : '' ?> ]</p>
  <h1 id="kb-dh" class="kb-h1"><?= $e($d['title']) ?><i class="kb-pt"></i></h1>
  <p class="kb-lead"><?= $e($sub) ?><?php if ($href !== ''): ?><?= $sub !== '' ? ' · ' : '' ?><a href="<?= $e($href) ?>">страница объекта</a><?php endif ?></p>
</section>

<?php if ($d['status'] === 'done' && !deal_review_get((int) $d['id'])): ?>
<a class="kb-card kb-rv-ask" href="/kabinet/sdelka/<?= (int) $d['id'] ?>/otzyv/"><b>Сделка завершена — как всё прошло?<i class="kb-pt"></i></b><span>Оцените нашу работу: минута, и отзыв поможет другим.</span></a>
<?php endif ?>
<section class="kb-card kb-dark kb-prog" aria-labelledby="kb-dp">
  <h2 id="kb-dp"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-door"/></svg><?= $d['kind'] === 'kvartira' ? 'Ход сделки' : 'Ход работ' ?></h2>
  <p class="kb-prog-n"><b><?= $progress['done'] ?> из <?= $progress['total'] ?></b><span>этапов готово<?php if ($progress['current'] !== ''): ?> · сейчас: <strong><?= $e($progress['current']) ?></strong><?php endif ?></span></p>
  <ol class="kb-seg" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $progress['total'] ?>" aria-valuenow="<?= $progress['done'] ?>" aria-label="Готово этапов">
    <?php foreach ($d['stages'] as $st): ?><li class="is-<?= $e($st['status']) ?>" title="<?= $e($st['title']) ?>"></li><?php endforeach ?>
  </ol>
</section>
<?php $stats = pn_kb_deal_stats($d); ?>
<div class="kb-stats" style="--kb-n:<?= count($stats) ?>">
  <?php foreach ($stats as [$l, $n, $sb, $red]): ?><div class="kb-card kb-stat<?= $red ? ' is-red' : '' ?>"><p class="kb-stat-l"><?= $e($l) ?></p><p class="kb-stat-n"><?= $e($n) ?></p><p class="kb-stat-s"><?= $e($sb) ?></p></div><?php endforeach ?>
</div>

<?php if ($acts): ?>
<section class="kb-sec" aria-labelledby="kb-dacts">
  <h2 id="kb-dacts" class="kb-h2">Нужно ваше подтверждение<i class="kb-pt"></i></h2>
  <ul class="kb-list">
    <?php foreach ($acts as $f): ?>
    <li class="kb-card kb-act">
      <p class="kb-zap-h"><span class="kb-badge">Акт</span><span class="kb-muted">загружен <?= $e(pn_kb_date(pn_kb_local($f['created_at']))) ?></span></p>
      <h3><?= $e($f['title']) ?></h3>
      <div class="kb-row">
        <a class="kb-btn kb-btn-ghost" href="/kabinet/fajl/<?= (int) $f['id'] ?>/" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-doc"/></svg>Открыть акт</a>
        <button class="kb-btn" type="button" data-kb-act="<?= (int) $f['id'] ?>">Подтверждаю</button>
      </div>
      <p class="kb-muted kb-small">Подтверждение записывается с датой и временем. Подпись на бумаге — по договору.</p>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<section class="kb-sec" aria-labelledby="kb-dst">
  <h2 id="kb-dst" class="kb-h2">Этапы<i class="kb-pt"></i></h2>
  <ol class="kb-card kb-tl">
    <?php foreach ($d['stages'] as $s): ?>
    <li class="kb-tl-<?= $e($s['status']) ?>">
      <span class="kb-tl-dot" aria-hidden="true"></span>
      <span class="kb-tl-t"><?= $e($s['title']) ?></span>
      <span class="kb-tl-d"><?= $s['status'] === 'done' ? 'готово' . ($s['date_done'] ? ' ' . $e(pn_kb_day($s['date_done'])) : '') : ($s['status'] === 'work' ? 'идёт сейчас' : ($s['date_plan'] ? 'план: ' . $e(pn_kb_day($s['date_plan'])) : 'впереди')) ?></span>
    </li>
    <?php endforeach ?>
  </ol>
</section>

<div class="kb-cols">
<section class="kb-sec" aria-labelledby="kb-ddoc">
  <h2 id="kb-ddoc" class="kb-h2">Документы<i class="kb-pt"></i></h2>
  <?php if ($docs): ?>
  <ul class="kb-card kb-docs">
    <?php foreach ($docs as $f): ?>
    <li><a href="/kabinet/fajl/<?= (int) $f['id'] ?>/" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-doc"/></svg><span><?= $e($f['title']) ?></span></a>
      <small class="kb-muted"><?= $e(PN_FILE_KINDS[$f['kind']] ?? '') ?><?= $f['act_state'] === 'confirmed' ? ' · подтверждён ' . $e(pn_kb_date(pn_kb_local((string) $f['confirmed_at']))) : '' ?></small></li>
    <?php endforeach ?>
  </ul>
  <?php else: ?><p class="kb-card kb-muted">Документы появятся здесь, когда менеджер их загрузит.</p><?php endif ?>
</section>

<?php if ($d['payments']): ?>
<section class="kb-sec" aria-labelledby="kb-dpay">
  <h2 id="kb-dpay" class="kb-h2">График платежей<i class="kb-pt"></i></h2>
  <div class="kb-card">
    <p class="kb-pay-sum">Всего <b><?= $e(pn_kb_money($sum)) ?></b> · оплачено <b><?= $e(pn_kb_money($paid)) ?></b> · осталось <b><?= $e(pn_kb_money($sum - $paid)) ?></b></p>
    <?php $ni = 0; foreach ($d['payments'] as $i => $p) if ($next && (int) $p['id'] === (int) $next['id']) $ni = $i;
      $cut = count($d['payments']) > 8 ? $ni + 4 : PHP_INT_MAX;                   // длинный график: ближайшие на виду, остальное — по кнопке ?>
    <ul class="kb-pays">
      <?php foreach ($d['payments'] as $i => $p): $isNext = $next && (int) $p['id'] === (int) $next['id']; ?>
      <?php if ($i === $cut): ?></ul><details class="kb-more"><summary>Весь график — ещё <?= count($d['payments']) - $cut ?> <?= pn_plural(count($d['payments']) - $cut, 'платёж', 'платежа', 'платежей') ?></summary><ul class="kb-pays"><?php endif ?>
      <li class="<?= $p['status'] === 'paid' ? 'is-paid' : ($isNext ? 'is-next' : '') ?>">
        <span><?= $e(pn_kb_day($p['due_date'])) ?><?= $p['note'] ? '<small class="kb-muted"> · ' . $e($p['note']) . '</small>' : '' ?></span>
        <b><?= $e(pn_kb_money((int) $p['amount'])) ?></b>
        <em><?= $p['status'] === 'paid' ? 'оплачен' : ($isNext ? 'ближайший' : 'ожидается') ?></em>
      </li>
      <?php endforeach ?>
    </ul><?php if ($cut < count($d['payments'])): ?></details><?php endif ?>
  </div>
</section>
</div>
<?php endif ?>
