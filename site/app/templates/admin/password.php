<?php /** Пароль и вход: смена своего пароля, код из приложения (app/totp.php). Переменные: $error, $user, $totp (включён), $qr (svg, key, uri — идёт включение) */ ?>
<?php if ($error): ?><p class="cp-err" role="alert"><?= pn_e($error) ?></p><?php endif; ?>
<div class="cp-tot-wrap">
<form method="post" class="cp-form cp-pass" autocomplete="off">
  <h2 class="cp-sec">Пароль</h2>
  <?= csrf_field() ?>
  <input type="text" name="username" value="<?= pn_e($user['login'] ?? '') ?>" autocomplete="username" hidden>
  <label class="cp-f"><span>Текущий пароль</span><input type="password" name="old" autocomplete="current-password" required></label>
  <label class="cp-f"><span>Новый пароль</span><input type="password" name="new" autocomplete="new-password" minlength="10" required>
    <small>Не короче 10 символов и без логина. Удобно: три-четыре слова через дефис, например «окно-берёза-кран-48».</small></label>
  <label class="cp-f"><span>Новый пароль ещё раз</span><input type="password" name="new2" autocomplete="new-password" minlength="10" required></label>
  <button class="cp-btn red" type="submit">Сменить пароль</button>
</form>

<section class="cp-panel cp-tot">
  <h2 class="cp-sec">Код из приложения при входе</h2>
  <?php if ($totp): ?>
    <p><span class="cp-pill on">включён</span></p>
    <p class="cp-hint">После пароля админка спрашивает 6 цифр из приложения на телефоне. Даже если пароль кто-то узнает, без телефона он не войдёт.</p>
    <form method="post" class="cp-tot-f" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="do" value="totp_off">
      <label class="cp-f"><span>Чтобы выключить — код из приложения</span><input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required></label>
      <button class="cp-btn sm ghost">Выключить</button>
    </form>
    <p class="cp-hint">Сменили или потеряли телефон — попросите администратора нажать «Сбросить код» в разделе «Менеджеры».</p>
  <?php elseif ($qr): ?>
    <ol class="cp-tot-steps">
      <li>Установите на телефон приложение для кодов: Яндекс Ключ, Google Authenticator или Microsoft Authenticator.</li>
      <li>В приложении нажмите «+» и отсканируйте QR-код. Не сканируется — выберите «Ввести ключ» и введите ключ ниже.</li>
      <li>Введите 6 цифр, которые показывает приложение.</li>
    </ol>
    <div class="cp-tot-qr"><?= $qr['svg'] ?>
      <div><p class="cp-hint">Ключ для ручного ввода:</p><p class="cp-tot-key"><code><?= pn_e($qr['key']) ?></code></p>
        <p class="cp-hint">На этом телефоне: <a href="<?= pn_e($qr['uri']) ?>">открыть в приложении</a></p></div>
    </div>
    <form method="post" class="cp-tot-f" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="do" value="totp_on">
      <label class="cp-f"><span>Код из приложения</span><input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
      <button class="cp-btn red">Включить</button>
    </form>
    <p class="cp-hint">Ключ — как пароль: не пересылайте его и не делайте снимков экрана. Остальные ваши входы после включения завершатся.</p>
  <?php else: ?>
    <p><span class="cp-pill">выключен</span></p>
    <p class="cp-hint">Второй шаг входа: после пароля — 6 цифр из приложения на телефоне (код меняется каждые 30 секунд). Защищает админку, если пароль подсмотрели или он утёк.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="totp_start"><button class="cp-btn red">Включить</button></form>
  <?php endif; ?>
</section>
</div>
