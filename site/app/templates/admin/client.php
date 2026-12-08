<?php /** Карточка клиента кабинета. Переменные: $c, $leads, $deals, $code (только что выданный код входа или null) */ ?>
<p><a href="/admin/clients">← Все клиенты</a></p>
<div class="cp-panel">
  <h2 class="cp-sec"><?= pn_e(pn_client_phone($c['phone'])) ?><?= $c['name'] ? ' · ' . pn_e($c['name']) : '' ?></h2>
  <p>Telegram: <?= $c['tg_chat_id'] ? 'подключён — коды и уведомления приходят туда' : 'не подключён' ?>.
    Последний вход: <?= $c['last_login_at'] ? pn_e(pn_kb_date(pn_kb_local($c['last_login_at']))) : 'ещё не входил' ?>.
    Согласие на обработку ПДн: <?= $c['consent_at'] ? pn_e(pn_kb_date(pn_kb_local($c['consent_at']))) . ' (версия ' . pn_e($c['consent_ver']) . ')' : 'нет' ?>.</p>
  <?php if ($c['deleted_at'] === null): ?>
  <p><a class="cp-btn" href="/admin/chat/<?= (int) $c['id'] ?>">Чат с клиентом</a> <a class="cp-btn" href="/admin/selections/new?client=<?= (int) $c['id'] ?>">Подборка квартир</a></p>
  <form method="post" class="cp-inline"><?= csrf_field() ?><input type="hidden" name="do" value="code">
    <button class="cp-btn">Выдать код входа</button><span class="cp-hint">Для тех, у кого нет Telegram: код действует 24 часа, продиктуйте его клиенту.</span></form>
  <?php if ($code): ?><p class="cp-flash">Код входа: <b class="cp-code"><?= pn_e($code) ?></b> — для номера <?= pn_e(pn_client_phone($c['phone'])) ?>, действует 24 часа. Больше он не покажется.</p><?php endif; ?>
  <?php else: ?><p class="cp-hint">Аккаунт удалён клиентом.</p><?php endif; ?>
</div>

<div class="cp-panel">
  <h2 class="cp-sec">Сделки</h2>
  <?php if ($deals): ?><ul><?php foreach ($deals as $d): ?>
    <li><a href="/admin/deals/<?= (int) $d['id'] ?>">№<?= (int) $d['id'] ?> · <?= pn_e(PN_DEAL_KINDS[$d['kind']] ?? $d['kind']) ?> · <?= pn_e($d['title']) ?></a> — <?= pn_e(PN_DEAL_STATUS[$d['status']] ?? $d['status']) ?></li>
  <?php endforeach; ?></ul><?php else: ?><p class="cp-hint">Сделок пока нет.</p><?php endif; ?>
  <?php if ($c['deleted_at'] === null): ?>
  <form method="post" action="/admin/deals" class="cp-inline"><?= csrf_field() ?><input type="hidden" name="do" value="create"><input type="hidden" name="client_id" value="<?= (int) $c['id'] ?>">
    <label>Тип<select name="kind"><?php foreach (PN_DEAL_KINDS as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></label>
    <label>Название<input name="title" maxlength="200" placeholder="Например: Ремонт квартиры на Амундсена" required></label>
    <label>Объект на сайте<input name="object_ref" maxlength="200" placeholder="kvartiry/… или doma/… (необязательно)"></label>
    <label>Адрес<input name="address" maxlength="200" placeholder="Необязательно"></label>
    <button class="cp-btn red">Создать сделку</button>
  </form>
  <p class="cp-hint">Этапы подставятся из шаблона типа сделки — их можно поправить на странице сделки.</p>
  <?php endif; ?>
</div>

<div class="cp-panel">
  <h2 class="cp-sec">Заявки и записи</h2>
  <?php if ($leads): ?><ul><?php foreach ($leads as $l): ?>
    <li>№<?= (int) $l['id'] ?> · <?= pn_e(lead_kind_ru($l['kind'])) ?><?= $l['slot'] ? ' · ' . pn_e($l['slot']) : '' ?><?= $l['viewing_at'] ? ' · время: ' . pn_e(pn_kb_date($l['viewing_at'])) : '' ?> — <?= pn_e(['new' => 'новая', 'work' => 'в работе', 'closed' => 'закрыта'][$l['status']] ?? $l['status']) ?></li>
  <?php endforeach; ?></ul><?php else: ?><p class="cp-hint">Заявок с этим номером нет.</p><?php endif; ?>
</div>
