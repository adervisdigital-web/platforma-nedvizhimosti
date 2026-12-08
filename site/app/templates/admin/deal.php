<?php /** Сделка: основное, этапы, документы и акты, платежи. Переменные: $d (deal_get), $client, $progress */
$money = fn($n) => number_format((int) $n, 0, ',', ' ') . ' ₽';
$sum = array_sum(array_column($d['payments'], 'amount')); $paid = array_sum(array_map(fn($p) => $p['status'] === 'paid' ? (int) $p['amount'] : 0, $d['payments'])); ?>
<p><a href="/admin/deals">← Все сделки</a> · Клиент: <a href="/admin/clients/<?= (int) $client['id'] ?>"><?= pn_e(pn_client_phone($client['phone'])) ?><?= $client['name'] ? ' · ' . pn_e($client['name']) : '' ?></a>
  · Этапов готово: <b><?= $progress['done'] ?> из <?= $progress['total'] ?></b></p>

<form method="post" class="cp-panel cp-inline"><h2 class="cp-sec">Основное</h2><?= csrf_field() ?><input type="hidden" name="do" value="main">
  <label>Название<input name="title" value="<?= pn_e($d['title']) ?>" maxlength="200" required></label>
  <label>Объект на сайте<input name="object_ref" value="<?= pn_e($d['object_ref']) ?>" maxlength="200" placeholder="kvartiry/… или doma/…"></label>
  <label>Адрес<input name="address" value="<?= pn_e($d['address']) ?>" maxlength="200"></label>
  <label>Статус<select name="status"><?php foreach (PN_DEAL_STATUS as $k => $t): ?><option value="<?= $k ?>"<?= $d['status'] === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
  <button class="cp-btn">Сохранить</button>
  <p class="cp-hint">Тип: <?= pn_e(PN_DEAL_KINDS[$d['kind']] ?? $d['kind']) ?>. Отменённую сделку клиент не видит.</p>
</form>

<form method="post" class="cp-panel"><h2 class="cp-sec">Этапы</h2><?= csrf_field() ?><input type="hidden" name="do" value="stages">
<table class="cp-t"><thead><tr><th>Этап</th><th>Статус</th><th>План</th><th>Готово</th><th>Убрать</th></tr></thead><tbody>
<?php foreach ($d['stages'] as $i => $s): ?>
<tr><td><input type="hidden" name="st[<?= $i ?>][id]" value="<?= (int) $s['id'] ?>"><input name="st[<?= $i ?>][title]" value="<?= pn_e($s['title']) ?>" maxlength="120" aria-label="Название этапа <?= $i + 1 ?>"></td>
  <td><select name="st[<?= $i ?>][status]" aria-label="Статус этапа <?= $i + 1 ?>"><?php foreach (PN_STAGE_STATUS as $k => $t): ?><option value="<?= $k ?>"<?= $s['status'] === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></td>
  <td><input type="date" name="st[<?= $i ?>][date_plan]" value="<?= pn_e($s['date_plan']) ?>" aria-label="Плановая дата этапа <?= $i + 1 ?>"></td>
  <td><input type="date" name="st[<?= $i ?>][date_done]" value="<?= pn_e($s['date_done']) ?>" aria-label="Дата готовности этапа <?= $i + 1 ?>"></td>
  <td><input type="checkbox" name="st[<?= $i ?>][del]" value="1" aria-label="Убрать этап <?= $i + 1 ?>"></td></tr>
<?php endforeach; $n = count($d['stages']); ?>
<tr><td><input name="st[<?= $n ?>][title]" maxlength="120" placeholder="Новый этап" aria-label="Новый этап"></td>
  <td><select name="st[<?= $n ?>][status]" aria-label="Статус нового этапа"><?php foreach (PN_STAGE_STATUS as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></td>
  <td><input type="date" name="st[<?= $n ?>][date_plan]" aria-label="Плановая дата нового этапа"></td><td></td><td></td></tr>
</tbody></table>
<button class="cp-btn red">Сохранить этапы</button> <span class="cp-hint">Когда этап отмечен «готово», клиент получит уведомление.</span>
</form>

<div class="cp-panel"><h2 class="cp-sec">Документы и акты</h2>
<?php if ($d['files']): ?><table class="cp-t"><thead><tr><th>Документ</th><th>Тип</th><th>Акт</th><th></th></tr></thead><tbody>
<?php foreach ($d['files'] as $f): ?>
<tr><td><a href="/admin/deals/<?= (int) $d['id'] ?>/file/<?= (int) $f['id'] ?>" target="_blank"><?= pn_e($f['title']) ?></a><br><small class="cp-hint"><?= $f['size'] >= 1048576 ? round($f['size'] / 1048576, 1) . ' МБ' : max(1, (int) round($f['size'] / 1024)) . ' КБ' ?> · <?= pn_e(pn_kb_date(pn_kb_local($f['created_at']))) ?></small></td>
  <td><?= pn_e(PN_FILE_KINDS[$f['kind']] ?? $f['kind']) ?></td>
  <td><?= $f['act_state'] === 'confirmed' ? '<span class="cp-pill on">подтверждён ' . pn_e(pn_kb_date(pn_kb_local($f['confirmed_at']))) . '</span>' : ($f['act_state'] === 'pending' ? '<span class="cp-pill">ждёт клиента</span>' : '—') ?></td>
  <td><form method="post" data-confirm="Удалить документ «<?= pn_e($f['title']) ?>»?"><?= csrf_field() ?><input type="hidden" name="do" value="file_delete"><input type="hidden" name="file_id" value="<?= (int) $f['id'] ?>"><button class="cp-btn sm">Удалить</button></form></td></tr>
<?php endforeach; ?></tbody></table><?php else: ?><p class="cp-hint">Документов пока нет.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="cp-inline"><?= csrf_field() ?><input type="hidden" name="do" value="upload">
  <label>Файл (PDF, JPG, PNG до 20 МБ)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required></label>
  <label>Название<input name="title" maxlength="160" placeholder="Например: Акт по черновым работам"></label>
  <label>Тип<select name="kind"><?php foreach (PN_FILE_KINDS as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></label>
  <label>Этап<select name="stage_id"><option value="">—</option><?php foreach ($d['stages'] as $s): ?><option value="<?= (int) $s['id'] ?>"><?= pn_e($s['title']) ?></option><?php endforeach; ?></select></label>
  <label class="cp-check"><input type="checkbox" name="is_act" value="1"> Акт — клиент подтверждает в кабинете</label>
  <button class="cp-btn red">Загрузить</button>
</form></div>

<div class="cp-panel"><h2 class="cp-sec">Платежи</h2>
<?php if ($d['payments']): ?><p>Всего: <b><?= $money($sum) ?></b> · оплачено: <b><?= $money($paid) ?></b> · осталось: <b><?= $money($sum - $paid) ?></b></p>
<table class="cp-t"><thead><tr><th>Дата</th><th>Сумма</th><th>Статус</th><th></th></tr></thead><tbody>
<?php foreach ($d['payments'] as $p): ?>
<tr><td><?= pn_e(date('d.m.Y', strtotime($p['due_date']))) ?><?= $p['note'] ? '<br><small class="cp-hint">' . pn_e($p['note']) . '</small>' : '' ?></td><td><?= $money($p['amount']) ?></td>
  <td><?= $p['status'] === 'paid' ? '<span class="cp-pill on">оплачен ' . pn_e(date('d.m', strtotime((string) $p['paid_at']))) . '</span>' : '<span class="cp-pill">ожидается</span>' ?></td>
  <td class="cp-row-act"><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="pay"><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="paid" value="<?= $p['status'] === 'paid' ? '' : '1' ?>"><button class="cp-btn sm"><?= $p['status'] === 'paid' ? 'Снять отметку' : 'Оплачен' ?></button></form>
  <?php if ($p['status'] !== 'paid'): ?><form method="post" data-confirm="Удалить платёж?"><?= csrf_field() ?><input type="hidden" name="do" value="payment_delete"><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>"><button class="cp-btn sm">Удалить</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table><?php else: ?><p class="cp-hint">Графика пока нет.</p><?php endif; ?>
<form method="post" class="cp-inline"><?= csrf_field() ?><input type="hidden" name="do" value="split"><h3 class="cp-sec">Равными платежами</h3>
  <label>Сумма, ₽<input name="total" inputmode="numeric" required placeholder="1 000 000"></label>
  <label>Первый платёж<input type="date" name="first" required></label>
  <label>Сколько платежей<input type="number" name="count" min="1" max="120" value="12" required></label>
  <label>Шаг, мес.<input type="number" name="step" min="1" max="12" value="1"></label>
  <button class="cp-btn">Составить график</button><span class="cp-hint">Заменяет неоплаченные платежи. Последний платёж забирает остаток.</span>
</form>
<form method="post" class="cp-inline"><?= csrf_field() ?><input type="hidden" name="do" value="payment_add"><h3 class="cp-sec">Отдельный платёж</h3>
  <label>Дата<input type="date" name="due" required></label><label>Сумма, ₽<input name="amount" inputmode="numeric" required></label>
  <label>Комментарий<input name="note" maxlength="200" placeholder="Например: первый взнос 30 %"></label><button class="cp-btn">Добавить</button>
</form></div>
