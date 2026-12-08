<?php
/** Вход: телефон → Telegram-бот подтверждает номер; код из Telegram или от менеджера. @var string $next; @var array $s */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$tel = (string) ($s['phone'] ?? '+7 965 500-29-18'); $telHref = (string) ($s['phone_tel'] ?? '+79655002918');
?>
<div class="kb-lwrap">
<section class="kb-login" aria-labelledby="kb-lh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Личный кабинет ]</p>
  <h1 id="kb-lh" class="kb-h1">Вход по номеру телефона<i class="kb-pt"></i></h1>
  <p class="kb-lead">Избранное, записи на просмотр и ход сделки — в одном месте. Номер подтверждаем в Telegram: без SMS и паролей.</p>
  <?php if (!empty($deleted)): ?><p class="kb-alert" role="status">Аккаунт удалён. Захотите вернуться — войдите по номеру телефона: кабинет начнётся с чистого листа.</p><?php endif ?>

  <form class="kb-card kb-form" data-kb-login data-next="<?= $e($next) ?>" novalidate>
    <label class="kb-field"><span>Телефон</span>
      <input name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="+7 (900) 000-00-00" maxlength="20" required>
    </label>
    <label class="kb-check"><input type="checkbox" name="consent" value="1">
      <span>Даю <a href="/soglasie/" target="_blank">согласие на обработку персональных данных</a> и принимаю <a href="/privacy/" target="_blank">политику</a></span>
    </label>
    <button class="kb-btn" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-tg"/></svg>Получить код в Telegram</button>
    <p class="kb-err" role="alert" hidden></p>
    <button class="kb-link" type="button" data-kb-havecode>У меня есть код от менеджера</button>
  </form>

  <div class="kb-card kb-wait" data-kb-wait hidden>
    <ol class="kb-steps">
      <li>Откройте Telegram кнопкой ниже.</li>
      <li>Нажмите в боте «Поделиться номером».</li>
      <li><?= login_tg_quick() ? 'Вернитесь сюда — вход выполнится сам.' : 'Вернитесь сюда и введите код, который пришлёт бот.' ?></li>
    </ol>
    <a class="kb-btn" data-kb-tglink href="#" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-tg"/></svg>Открыть Telegram</a>
    <p class="kb-status" data-kb-status aria-live="polite"><i class="kb-spin" aria-hidden="true"></i>Ждём подтверждения…</p>
    <button class="kb-link" type="button" data-kb-restart>Изменить номер</button>
  </div>

  <form class="kb-card kb-form kb-code" data-kb-code hidden novalidate>
    <p class="kb-muted" data-kb-codehint>Введите код из Telegram или код, который продиктует менеджер.</p>
    <label class="kb-field"><span>Код из 6 цифр</span>
      <input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000">
    </label>
    <button class="kb-btn" type="submit">Войти</button>
    <button class="kb-link" type="button" data-kb-sendcode hidden>Прислать код в Telegram</button>
    <p class="kb-err" role="alert" hidden></p>
  </form>

  <p class="kb-help" data-kb-help hidden>Нет Telegram или он не открывается? Позвоните менеджеру: <a href="tel:<?= $e($telHref) ?>"><?= $e($tel) ?></a> — он продиктует код для входа.</p>
</section>
<figure class="kb-lvis" aria-label="Что внутри кабинета">
  <img <?= pn_kb_img('ekb_dusk', '(min-width: 900px) 50vw, 100vw') ?> alt="" loading="lazy">
  <figcaption>
    <p class="kb-rub">[ <i class="kb-dot-i"></i> Что внутри ]</p>
    <ul>
      <li><span><b>Избранное</b>на телефоне и компьютере — один список</span></li>
      <li><span><b>Записи на просмотр</b>время подтверждает менеджер, напомним накануне</span></li>
      <li><span><b>Ход сделки</b>этапы, акты на подтверждение, документы</span></li>
      <li><span><b>Платежи</b>график и напоминания за 3 дня</span></li>
      <li><span><b>Уведомления</b>в Telegram и на телефон</span></li>
    </ul>
  </figcaption>
</figure>
</div>
