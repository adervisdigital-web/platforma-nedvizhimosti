<?php /** Клиенты кабинета. Переменные: $rows, $q, $issued (только что выданный код по номеру или ошибка) */ ?>
<form class="cp-inline cp-panel" method="post" action="/admin/clients"><?= csrf_field() ?><input type="hidden" name="do" value="code">
  <label>Код входа по номеру<input name="phone" inputmode="tel" autocomplete="off" placeholder="+7 900 123-45-67" required></label>
  <button class="cp-btn">Выдать код входа</button>
  <span class="cp-hint">Для тех, у кого нет Telegram: код действует 24 часа. Если клиента ещё нет, карточка создастся.</span>
</form>
<?php if (!empty($issued['code'])): ?><p class="cp-flash">Код входа: <b class="cp-code"><?= pn_e($issued['code']) ?></b> — для номера <?= pn_e(phone_pretty($issued['phone'])) ?>, действует 24 часа. Больше он не покажется. <a href="/admin/clients/<?= (int) $issued['id'] ?>">Карточка клиента</a></p>
<?php elseif (!empty($issued['error'])): ?><p class="cp-err" role="alert"><?= pn_e($issued['error']) ?></p><?php endif; ?>
<form class="cp-inline cp-panel" method="get" action="/admin/clients" role="search">
  <label>Поиск<input name="q" value="<?= pn_e($q) ?>" placeholder="Телефон или имя" inputmode="search"></label>
  <button class="cp-btn">Найти</button><?php if ($q !== ''): ?> <a class="cp-btn" href="/admin/clients">Сбросить</a><?php endif; ?>
</form>
<?php if (!$rows): ?>
<div class="cp-panel"><p><?= $q !== '' ? 'Никого не нашли.' : 'Клиентов пока нет.' ?></p>
<p class="cp-hint">Клиент появляется, когда входит в личный кабинет по номеру телефона. Тому, у кого нет Telegram, выдайте код входа по номеру — формой выше.</p></div>
<?php else: ?>
<table class="cp-t"><thead><tr><th>Клиент</th><th>Telegram</th><th>Последний вход</th><th>Сделки</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr class="cp-click" data-href="/admin/clients/<?= (int) $r['id'] ?>">
  <td><a href="/admin/clients/<?= (int) $r['id'] ?>"><b><?= pn_e(pn_client_phone($r['phone'])) ?></b></a><?= $r['name'] ? '<br>' . pn_e($r['name']) : '' ?></td>
  <td><?= $r['tg_chat_id'] ? '<span class="cp-pill on">подключён</span>' : '<span class="cp-pill">нет</span>' ?></td>
  <td><?= $r['last_login_at'] ? pn_e(pn_kb_date(pn_kb_local($r['last_login_at']))) : '—' ?></td>
  <td><?= (int) $r['deals_n'] ?: '—' ?></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php $base = '/admin/clients'; if (isset($pg)) include __DIR__ . '/_pager.php'; ?>
<?php endif; ?>
