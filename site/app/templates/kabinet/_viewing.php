<?php
/** Карточка «Ближайший просмотр» на главной кабинета: фото объекта, статус, время. @var array $v (pn_kb_viewing_item) */
$e = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES);
$ok = $v['state'] === 'confirmed';
?>
<section class="kb-card kb-next" aria-labelledby="kb-hv">
  <?php if ($v['photo'] !== ''): ?><a class="kb-thumb" href="<?= $e($v['href'] ?: '/kabinet/zapisi/') ?>" tabindex="-1" aria-hidden="true"><img <?= pn_kb_img($v['photo'], '(min-width: 900px) 400px, 100vw') ?> alt="" loading="lazy"></a><?php endif ?>
  <h2 id="kb-hv"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>Ближайший просмотр</h2>
  <p class="kb-zap-h"><span class="kb-badge<?= $ok ? ' is-on' : '' ?>"><?= $ok ? 'Подтверждена' : 'Ждёт подтверждения' ?></span></p>
  <p><b><?= $v['href'] !== '' ? '<a href="' . $e($v['href']) . '">' . $e($v['title']) . '</a>' : $e($v['title']) ?></b></p>
  <?php if ($ok): ?><p class="kb-when">Просмотр: <b><?= $e(pn_kb_date((string) $v['viewing_at'])) ?></b></p>
  <?php else: ?><p class="kb-when kb-muted"><?= $v['slot'] !== '' ? 'Ваше пожелание: ' . $e($v['slot']) . '. ' : '' ?>Менеджер позвонит и подтвердит время.</p><?php endif ?>
  <?php if (($v['addr'] ?? '') !== ''): ?><p class="kb-zaddr"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-pin"/></svg><span><?= $e($v['addr']) ?></span>
    <a href="https://yandex.ru/maps/?text=<?= rawurlencode('Екатеринбург, ' . $v['addr']) ?>" target="_blank" rel="noopener">Как доехать</a></p><?php endif ?>
  <div class="kb-zacts">
    <?php if ($ok): ?><a class="kb-zact" href="/kabinet/zapisi/<?= (int) $v['id'] ?>/ics/" download><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>В календарь</a><?php endif ?>
    <a class="kb-zact" href="/kabinet/zapisi/"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>Перенести или отменить</a>
  </div>
</section>
