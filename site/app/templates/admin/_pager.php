<?php /** Страницы длинного списка. Переменные: $pg из pn_admin_pager(), $base — адрес раздела (/admin/leads) */
if (($pg['pages'] ?? 1) > 1): $to = fn(int $p) => $base . ($pg['href'])($p); ?>
<nav class="cp-pager" aria-label="Страницы списка">
  <?php if ($pg['page'] > 1): ?><a class="cp-btn sm" href="<?= pn_e($to($pg['page'] - 1)) ?>" rel="prev">‹ Назад</a><?php endif; ?>
  <span>Страница <?= (int) $pg['page'] ?> из <?= (int) $pg['pages'] ?></span>
  <?php if ($pg['page'] < $pg['pages']): ?><a class="cp-btn sm" href="<?= pn_e($to($pg['page'] + 1)) ?>" rel="next">Вперёд ›</a><?php endif; ?>
</nav>
<?php endif; ?>
