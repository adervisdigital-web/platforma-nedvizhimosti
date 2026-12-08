<?php /** Переписка с клиентом и ответ (app/chat.php). Переменные: $c (клиент), $items (сообщения с login ответившего из админки) */ ?>
<p><a href="/admin/chat">← Все сообщения</a> · <a href="/admin/clients/<?= (int) $c['id'] ?>">Карточка клиента</a></p>
<div class="cp-panel cp-chat">
  <h2 class="cp-sec"><?= pn_e($c['name'] ?: 'Клиент') ?> · <?= pn_e(pn_client_phone($c['phone'])) ?></h2>
  <?php if (!$items): ?><p class="cp-hint">Переписки ещё нет — можно написать первым: клиент увидит сообщение в кабинете и получит уведомление.</p><?php endif; ?>
  <ol class="cp-chat-l">
  <?php foreach ($items as $m): $me = $m['author'] === 'manager'; ?>
    <li class="cp-msg<?= $me ? ' cp-msg-me' : '' ?>"><small><?= $me ? pn_e($m['login'] ? $m['login'] . ' (админка)' : (($m['who'] ?: 'Менеджер') . ' (Telegram)')) : 'Клиент' ?> · <?= pn_e(pn_kb_date(pn_kb_local($m['created_at']))) ?></small><p><?= pn_e($m['text']) ?></p></li>
  <?php endforeach; ?>
  </ol>
  <?php if ($c['deleted_at'] === null): ?>
  <form method="post" class="cp-chat-f"><?= csrf_field() ?><input type="hidden" name="do" value="reply">
    <label>Ответ клиенту<textarea name="text" rows="3" maxlength="4000" required placeholder="Клиент увидит ответ в кабинете и получит уведомление"></textarea></label>
    <button class="cp-btn red">Отправить</button>
  </form>
  <?php else: ?><p class="cp-hint">Аккаунт клиента удалён — ответить нельзя.</p><?php endif; ?>
</div>
