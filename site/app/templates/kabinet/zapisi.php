<?php
/** Записи на просмотр и заявки клиента: фото объекта, статус, шкала «Заявка → Подтверждена → Просмотр». @var array $items (pn_kb_viewing_item) */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$lab = ['requested' => 'Ждёт подтверждения', 'confirmed' => 'Подтверждена', 'done' => 'Завершена', 'canceled' => 'Отменена'];
$labLead = ['new' => 'Новая', 'work' => 'В работе', 'closed' => 'Закрыта'];
$flow = ['requested' => 1, 'confirmed' => 2, 'done' => 3];                    // сколько шагов пройдено (текущий — следующий)
$telHref = (string) ($s['phone_tel'] ?? '+79655002918');
?>
<section class="kb-hello" aria-labelledby="kb-zh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Записи ]</p>
  <h1 id="kb-zh" class="kb-h1">Записи и заявки<i class="kb-pt"></i></h1>
  <p class="kb-lead">Точное время просмотра подтверждает менеджер — статус обновится здесь, а накануне придёт напоминание.</p>
</section>
<?php if (!$items): ?>
<section class="kb-card kb-empty">
  <h2><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>Записей пока нет</h2>
  <p>Выберите квартиру и нажмите «Записаться на просмотр».</p>
  <a class="kb-btn kb-btn-ghost" href="/kvartiry/">Выбрать квартиру</a>
</section>
<?php else: ?>
<ul class="kb-list">
  <?php foreach ($items as $v): $isV = $v['kind'] === 'viewing';
    $badge = $isV ? $lab[$v['state']] : ($labLead[$v['status']] ?? $v['status']);
    $ph = $v['photo'] ?? ''; $step = $isV ? ($flow[$v['state']] ?? 0) : 0; ?>
  <li class="kb-card kb-zap kb-st-<?= $isV ? $e($v['state']) : 'lead' ?><?= $ph !== '' ? ' has-ph' : '' ?>" data-kb-zap="<?= (int) $v['id'] ?>">
    <?php if ($ph !== ''): ?><a class="kb-thumb" href="<?= $e($v['href'] ?: '#') ?>" tabindex="-1" aria-hidden="true"><img <?= pn_kb_img($ph, '(min-width: 700px) 220px, 100vw') ?> alt="" loading="lazy"></a><?php endif ?>
    <div>
      <p class="kb-zap-h"><span class="kb-badge"><?= $e($badge) ?></span><span class="kb-muted"><?= $isV ? 'Запись' : 'Заявка' ?> №<?= (int) $v['id'] ?> от <?= $e(pn_kb_date(pn_kb_local($v['created_at']))) ?></span></p>
      <h2><?= $v['href'] !== '' ? '<a href="' . $e($v['href']) . '">' . $e($v['title']) . '</a>' : $e($v['title']) ?></h2>
      <?php if ($isV && $v['state'] === 'confirmed'): ?><p class="kb-when">Просмотр: <b><?= $e(pn_kb_date($v['viewing_at'])) ?></b></p>
      <?php elseif ($isV && $v['state'] === 'requested'): ?><p class="kb-when kb-muted"><?= $v['slot'] !== '' ? 'Ваше пожелание: ' . $e($v['slot']) . '. ' : '' ?>Менеджер позвонит и подтвердит время.</p><?php endif ?>
      <?php if ($step): ?>
      <ol class="kb-flow" aria-label="Статус записи">
        <?php foreach (['Заявка', 'Подтверждена', 'Просмотр'] as $i => $t): ?><li class="<?= $i < $step ? 'is-done' : ($i === $step ? 'is-cur' : '') ?>"><?= $t ?></li><?php endforeach ?>
      </ol>
      <?php endif ?>
      <?php if ($v['addr'] !== '' && $v['can_cancel']): ?>
      <p class="kb-zaddr"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-pin"/></svg><span><?= $e($v['addr']) ?></span>
        <a href="https://yandex.ru/maps/?text=<?= rawurlencode('Екатеринбург, ' . $v['addr']) ?>" target="_blank" rel="noopener">Как доехать</a></p>
      <?php endif ?>
      <?php if ($v['can_cancel']): ?>
      <div class="kb-zacts">
        <?php if ($v['state'] === 'confirmed'): ?><a class="kb-zact" href="/kabinet/zapisi/<?= (int) $v['id'] ?>/ics/" download><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>В календарь</a><?php endif ?>
        <button class="kb-zact" type="button" data-kb-move="<?= (int) $v['id'] ?>" aria-expanded="false" aria-controls="kb-mv<?= (int) $v['id'] ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>Перенести</button>
        <a class="kb-zact" href="tel:<?= $e($telHref) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-phone"/></svg>Позвонить</a>
      </div>
      <form class="kb-move" id="kb-mv<?= (int) $v['id'] ?>" data-kb-move-f="<?= (int) $v['id'] ?>" hidden novalidate>
        <p class="kb-move-t">Когда удобнее? Менеджер позвонит и подтвердит новое время.</p>
        <div class="kb-chips" role="radiogroup" aria-label="День"><?php foreach (['Сегодня', 'Завтра', 'В выходные', 'Другой день'] as $t): ?><button type="button" role="radio" aria-checked="false" data-day><?= $t ?></button><?php endforeach ?></div>
        <input type="date" class="kb-move-date" aria-label="Дата просмотра" hidden>
        <div class="kb-chips" role="radiogroup" aria-label="Время суток"><?php foreach (['Утро', 'День', 'Вечер'] as $t): ?><button type="button" role="radio" aria-checked="false" data-part><?= $t ?></button><?php endforeach ?></div>
        <div class="kb-row"><button class="kb-btn" type="submit">Попросить перенести</button><button class="kb-link" type="button" data-kb-move-x>Не переносить</button></div>
        <p class="kb-err" hidden role="alert"></p>
      </form>
      <button class="kb-link" type="button" data-kb-cancel="<?= (int) $v['id'] ?>">Отменить запись</button>
      <?php endif ?>
    </div>
  </li>
  <?php endforeach ?>
</ul>
<?php endif ?>
