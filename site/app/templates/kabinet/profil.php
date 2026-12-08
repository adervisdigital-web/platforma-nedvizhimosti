<?php
/** Профиль: имя, каналы уведомлений, приложение, выход, удаление аккаунта. @var array $client, $s; @var bool $tgBot — бот для входа настроен */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$tgOn = !empty($client['tg_chat_id']);
?>
<section class="kb-hello" aria-labelledby="kb-pfh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Профиль ]</p>
  <h1 id="kb-pfh" class="kb-h1">Профиль<i class="kb-pt"></i></h1>
</section>
<div class="kb-grid kb-prof">
  <section class="kb-card" aria-labelledby="kb-pfd">
    <h2 id="kb-pfd"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-user"/></svg>Данные</h2>
    <form class="kb-form" data-kb-profile novalidate>
      <label class="kb-field"><span>Как к вам обращаться</span>
        <input name="name" maxlength="80" autocomplete="given-name" placeholder="Имя" value="<?= $e($client['name'] ?? '') ?>"></label>
      <p class="kb-muted">Телефон: <b class="kb-nw"><?= $e(pn_kb_phone_mask($client['phone'])) ?></b>. Сменить номер поможет менеджер.</p>
      <div class="kb-row kb-row-tight"><button class="kb-btn" type="submit">Сохранить</button><span class="kb-small kb-muted" data-kb-saved role="status"></span></div>
    </form>
  </section>
  <section class="kb-card" aria-labelledby="kb-pfn">
    <h2 id="kb-pfn"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-bell"/></svg>Уведомления</h2>
    <p class="kb-muted">В кабинете они есть всегда. Куда ещё присылать:</p>
    <div class="kb-sws">
      <?php if ($tgOn): ?>
      <label class="kb-sw"><span><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-tg"/></svg>Telegram</span><input type="checkbox" role="switch" data-kb-pref="notify_tg"<?= (int) $client['notify_tg'] ? ' checked' : '' ?>></label>
      <?php elseif ($tgBot): ?>
      <div class="kb-sw"><span><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-tg"/></svg>Telegram не подключён</span><button class="kb-link" type="button" data-kb-tgconnect>Подключить</button></div>
      <?php endif ?>
      <label class="kb-sw"><span><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-app"/></svg>На телефон (push)</span><input type="checkbox" role="switch" data-kb-pref="notify_push"<?= (int) $client['notify_push'] ? ' checked' : '' ?>></label>
    </div>
    <p class="kb-small kb-muted" data-kb-pref-msg role="status">Push приходят на устройства, где нажато «Включить уведомления».</p>
    <h3 class="kb-h3">Что присылать</h3>
    <p class="kb-small kb-muted">Выключенное останется в ленте кабинета, но в Telegram и на телефон не придёт. О просмотрах, сделке и платежах сообщаем всегда.</p>
    <div class="kb-sws">
      <?php $off = pn_notify_off($client['notify_off'] ?? null); foreach (PN_NOTIFY_TOPICS as $k => [$label]): ?>
      <label class="kb-sw"><span><?= htmlspecialchars($label, ENT_QUOTES) ?></span><input type="checkbox" role="switch" data-kb-pref="topic_<?= $k ?>"<?= in_array($k, $off, true) ? '' : ' checked' ?>></label>
      <?php endforeach ?>
    </div>
  </section>
  <?= pn_render('kabinet/_app', []) ?>
  <section class="kb-card" aria-labelledby="kb-pfo">
    <h2 id="kb-pfo"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-door"/></svg>Вход и выход</h2>
    <label class="kb-sw" data-kb-faceid-row hidden><span><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-user"/></svg>Вход по Face ID</span><input type="checkbox" role="switch" data-kb-faceid></label>
    <p class="kb-muted">«На всех устройствах» — если входили с чужого телефона или потеряли свой.</p>
    <div class="kb-row"><button class="kb-btn kb-btn-ghost" type="button" data-kb-logout>Выйти</button><button class="kb-btn kb-btn-ghost" type="button" data-kb-logout="all">Выйти на всех устройствах</button></div>
  </section>
  <section class="kb-card" aria-labelledby="kb-pfx" data-kb-delbox>
    <h2 id="kb-pfx"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-doc"/></svg>Удаление аккаунта</h2>
    <p class="kb-muted">Удалим избранное, уведомления и подписки, обезличим номер и имя. Заявки и документы по договорам компания хранит по закону.</p>
    <div class="kb-row" data-kb-del-step="1"><button class="kb-btn kb-btn-ghost kb-btn-warn" type="button" data-kb-del>Удалить аккаунт</button></div>
    <div data-kb-del-step="2" hidden>
      <p class="kb-alert"><b>Удалить аккаунт?</b> Это нельзя отменить. Войти снова можно по тому же номеру — кабинет начнётся с чистого листа.</p>
      <div class="kb-row"><button class="kb-btn" type="button" data-kb-del-yes>Да, удалить</button><button class="kb-btn kb-btn-ghost" type="button" data-kb-del-no>Отмена</button></div>
    </div>
    <p class="kb-alert" data-kb-del-msg role="status" hidden></p>
  </section>
</div>
<p class="kb-small kb-muted kb-legal"><a href="/privacy/">Политика обработки персональных данных</a></p>
