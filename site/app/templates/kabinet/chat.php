<?php
/** Чат с менеджером (app/chat.php): переписка и форма. Новые сообщения kabinet.js подтягивает раз в 8 с. @var array $items — chat_item() */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$last = $items ? (int) end($items)['id'] : 0;
?>
<section class="kb-hello" aria-labelledby="kb-ch">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Чат ]</p>
  <h1 id="kb-ch" class="kb-h1">Чат с менеджером<i class="kb-pt"></i></h1>
  <p class="kb-lead">Спросите о квартире, ипотеке или сделке. Отвечаем ежедневно 9:00–21:00 — ответ появится здесь и придёт уведомлением.</p>
</section>
<section class="kb-card kb-chat" data-kb-chat data-last="<?= $last ?>" aria-label="Переписка с менеджером">
  <p class="kb-muted kb-chat-empty" data-kb-chat-empty<?= $items ? ' hidden' : '' ?>>Сообщений пока нет. Напишите, какую квартиру ищете или когда удобно посмотреть, — менеджер ответит здесь.</p>
  <ol class="kb-chat-l" data-kb-chat-l aria-live="polite">
    <?php foreach ($items as $m): $me = $m['author'] === 'client'; ?>
    <li class="kb-msg<?= $me ? ' kb-msg-me' : '' ?>" data-id="<?= (int) $m['id'] ?>"><?php if (!$me): ?><b><?= $e($m['who']) ?></b><?php endif ?><p><?= $e($m['text']) ?></p><small><?= $e($m['time']) ?></small></li>
    <?php endforeach ?>
  </ol>
  <form class="kb-chat-f" data-kb-chat-f novalidate>
    <label class="kb-chat-lbl" for="kb-ct">Сообщение менеджеру</label>
    <textarea id="kb-ct" name="text" rows="2" maxlength="2000" required placeholder="Ваш вопрос"></textarea>
    <button class="kb-btn kb-chat-go" type="submit" aria-label="Отправить"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-send"/></svg><span>Отправить</span></button>
    <p class="kb-err" hidden role="alert"></p>
  </form>
</section>
