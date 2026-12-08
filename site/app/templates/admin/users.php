<?php /** Менеджеры. Переменные: $rows, $user */ ?>
<table class="cp-t"><thead><tr><th>Логин</th><th>Роль</th><th>Добавлен</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><b><?= pn_e($r['login']) ?></b></td><td><span class="cp-pill<?= $r['role'] === 'admin' ? ' on' : '' ?>"><?= $r['role'] === 'admin' ? 'администратор' : 'менеджер' ?></span><?php if (!empty($r['totp'])): ?> <span class="cp-pill on" title="Вход: пароль + код из приложения">код из приложения</span><?php endif; ?></td><td><?= pn_e(substr($r['created_at'], 0, 10)) ?></td>
<td class="cp-row-act">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="reset"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="cp-btn sm">Новый пароль</button></form>
  <?php if (!empty($r['totp'])): ?><form method="post" data-confirm="Сбросить код из приложения у <?= pn_e($r['login']) ?>? Вход будет только по паролю, пока код не включат снова."><?= csrf_field() ?><input type="hidden" name="do" value="totp_reset"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="cp-btn sm ghost">Сбросить код</button></form><?php endif; ?>
  <?php if ((int) $r['id'] !== (int) $user['id']): ?><form method="post" data-confirm="Удалить менеджера <?= pn_e($r['login']) ?>?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="cp-btn sm ghost">Удалить</button></form><?php endif; ?>
</td></tr>
<?php endforeach; ?></tbody></table>
<form class="cp-inline cp-panel" method="post"><h2 class="cp-sec">Новый менеджер</h2><?= csrf_field() ?><input type="hidden" name="do" value="add">
  <label>Логин<input name="login" required minlength="3" maxlength="40"></label>
  <label>Роль<select name="role"><option value="manager">менеджер</option><option value="admin">администратор</option></select></label>
  <button class="cp-btn red">Добавить</button>
</form>
<p class="cp-hint">Пароль создаётся автоматически и показывается один раз.</p>
