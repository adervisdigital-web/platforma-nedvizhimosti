<?php /** «Сообщения»: переписки клиентов кабинета с менеджерами (app/chat.php), свежие сверху. Переменные: $rows */ ?>
<?php if (!$rows): ?>
<div class="cp-panel"><p>Сообщений пока нет.</p>
<p class="cp-hint">Клиенты пишут из личного кабинета и приложения: «Главная → Ваш менеджер → Написать в чат». Сообщение приходит сюда и в рабочий чат Telegram — там можно ответить прямо на него («Ответить»).</p></div>
<?php else: ?>
<table class="cp-t cp-chat-t"><thead><tr><th>Клиент</th><th>Последнее сообщение</th><th>Когда</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr class="cp-click<?= $r['unread'] ? ' cp-chat-new' : '' ?>" data-href="/admin/chat/<?= (int) $r['id'] ?>">
  <td><a href="/admin/chat/<?= (int) $r['id'] ?>"><b><?= pn_e($r['name'] ?: pn_client_phone($r['phone'])) ?></b></a><?= $r['name'] ? '<br>' . pn_e(pn_client_phone($r['phone'])) : '' ?></td>
  <td><?= $r['author'] === 'manager' ? '<span class="cp-hint">Вы: </span>' : '' ?><?= pn_e(mb_strimwidth((string) $r['text'], 0, 120, '…')) ?><?php if ($r['unread']): ?> <span class="cp-pill on" title="Непрочитанных">новых: <?= (int) $r['unread'] ?></span><?php endif; ?></td>
  <td><?= pn_e(pn_kb_date(pn_kb_local($r['created_at']))) ?></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
