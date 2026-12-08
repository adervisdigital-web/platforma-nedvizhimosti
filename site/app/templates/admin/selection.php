<?php /** Подборка: ссылка для клиента и статистика (если уже есть) + форма. Переменные: $sel (или null), $vals, $errors, $items [id => квартира|null] */
$items = $items ?? []; $err = fn($k) => isset($errors[$k]) ? '<span class="cp-err" role="alert">' . pn_e($errors[$k]) . '</span>' : ''; ?>
<p><a href="/admin/selections">← Все подборки</a></p>
<?php if ($sel): $url = sel_url($sel); $liked = sel_ids($sel, 'liked'); ?>
<div class="cp-panel cp-sel">
  <h2 class="cp-sec">Ссылка для клиента</h2>
  <p class="cp-sel-url"><input readonly value="<?= pn_e($url) ?>" aria-label="Ссылка на подборку" id="cpSelUrl"><button type="button" class="cp-btn red" data-copy="#cpSelUrl">Скопировать</button><a class="cp-btn" href="<?= pn_e($url) ?>" target="_blank" rel="noopener">Открыть</a></p>
  <p class="cp-hint">Скопируйте и отправьте клиенту. Открыли и отметили — придёт в рабочий чат Telegram. Ваши собственные просмотры (с входом в админку) не считаются.</p>
  <p><?= $sel['opened_at'] ? 'Клиент открыл: ' . pn_e(pn_kb_date(pn_kb_local($sel['opened_at']))) . ', просмотров — ' . (int) $sel['views'] : 'Клиент ещё не открывал' ?>.</p>
  <?php if ($items): ?><ol class="cp-sel-l"><?php foreach ($items as $id => $a): ?>
    <li><?php if ($a): ?><a href="/kvartiry/<?= pn_e($a['slug']) ?>/" target="_blank" rel="noopener">№<?= (int) $id ?> · <?= pn_e(pn_rooms((int) $a['rooms'])) ?>, <?= pn_e(pn_area($a['area'])) ?><?= $a['complex'] ? ', ' . pn_e($a['complex']) : '' ?> — <?= pn_e(pn_mln((int) $a['price'])) ?></a><?php else: ?>№<?= (int) $id ?> — снята с сайта<?php endif; ?>
      <?php if (in_array((int) $id, $liked, true)): ?> <span class="cp-pill on">нравится</span><?php endif; ?></li>
  <?php endforeach; ?></ol><?php endif; ?>
</div>
<?php endif; ?>
<form method="post" class="cp-panel cp-sel-f"><?= csrf_field() ?><input type="hidden" name="do" value="save">
  <?php if (!empty($vals['lead_id'])): ?><input type="hidden" name="lead_id" value="<?= (int) $vals['lead_id'] ?>"><?php endif; ?>
  <h2 class="cp-sec"><?= $sel ? 'Изменить подборку' : 'Новая подборка' ?></h2>
  <label>Название — его увидит клиент<input name="title" maxlength="120" required value="<?= pn_e((string) ($vals['title'] ?? '')) ?>" placeholder="Например: Для Анны — 2-комн. до 9 млн"><?= $err('title') ?></label>
  <label>Квартиры — по одной на строку: ссылка с сайта или номер<textarea name="items" rows="6" required placeholder="https://платформа.com/kvartiry/12-zhk-…/&#10;№15"><?= pn_e((string) ($vals['items'] ?? '')) ?></textarea><?= $err('items') ?></label>
  <label>Пара слов клиенту (необязательно)<textarea name="note" rows="3" maxlength="1000" placeholder="Анна, добрый день! Подобрал варианты по нашему разговору…"><?= pn_e((string) ($vals['note'] ?? '')) ?></textarea></label>
  <label>Телефон клиента (необязательно)<input name="phone" inputmode="tel" value="<?= pn_e((string) ($vals['phone'] ?? '')) ?>" placeholder="+7 900 123-45-67"><?= $err('phone') ?></label>
  <label class="cp-check"><input type="checkbox" name="notify" value="1"<?= !empty($vals['notify']) ? ' checked' : '' ?>> Если у клиента есть личный кабинет — отправить уведомление со ссылкой</label>
  <p class="cp-sel-go"><button class="cp-btn red"><?= $sel ? 'Сохранить' : 'Создать подборку' ?></button></p>
</form>
<?php if ($sel): ?>
<form method="post" class="cp-inline"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="cp-btn">Удалить подборку</button><span class="cp-hint">Ссылка перестанет открываться.</span></form>
<?php endif; ?>
