<?php /** Форма записи. Переменные: $E (fields, one, publish, copy), $ent, $id, $row, $vals, $errors, $secret_set? */
$secret_set = $secret_set ?? [];
$action = $ent === 'settings' ? '/admin/settings' : "/admin/$ent/" . ($id ?: 'new'); ?>
<?php if (!empty($errors['_'])): ?><p class="cp-err" role="alert"><?= pn_e($errors['_']) ?></p><?php endif; ?>
<?php if ($errors): ?><p class="cp-err" role="alert">Проверьте отмеченные поля.</p><?php endif; ?>
<form class="cp-form" method="post" action="<?= $action ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?><input type="hidden" name="do" value="save">
<?php foreach ($E['fields'] as $n => $f):
    $v = $vals[$n] ?? ''; $bad = isset($errors[$n]); $cls = trim((!empty($f['wide']) || in_array($f['type'], ['photos', 'textarea', 'lines', 'paras', 'pairs'], true) ? 'wide ' : '') . ($bad ? 'cp-bad' : '')); ?>
<?php if (!empty($f['sec'])): ?>  <h2 class="cp-sec"><?= pn_e($f['sec']) ?></h2>
<?php endif; ?>
  <div class="<?= $cls ?>">
  <?php if ($f['type'] === 'bool'): ?>
    <label class="cp-check"><input type="checkbox" name="<?= $n ?>" value="1"<?= $v ? ' checked' : '' ?>> <?= pn_e($f['label']) ?></label>
  <?php elseif ($f['type'] === 'select'): ?>
    <label><?= pn_e($f['label']) ?><select name="<?= $n ?>"><option value="">—</option><?php foreach ($f['opts'] as $k => $t): ?>
      <option value="<?= pn_e((string) $k) ?>"<?= (string) $k === (string) $v ? ' selected' : '' ?>><?= pn_e($t) ?></option><?php endforeach; ?></select></label>
  <?php elseif (in_array($f['type'], ['textarea', 'lines', 'paras', 'pairs'], true)): ?>
    <label><?= pn_e($f['label']) ?><textarea name="<?= $n ?>" rows="<?= $f['type'] === 'paras' ? 8 : 5 ?>"><?= pn_e((string) $v) ?></textarea></label>
  <?php elseif ($f['type'] === 'photos'): $up = $n === 'photos' ? 'upload' : $n . '_upload'; ?>
    <span class="lbl"><?= pn_e($f['label']) ?></span>
    <div class="cp-photos<?= $n === 'photos' ? ' cov' : '' ?><?= $n === 'plans' ? ' pl' : '' ?>" data-sortable><?php foreach (array_values((array) $v) as $pi => $ph): ?>
      <figure><img <?= pn_img_attrs(($ent === 'houses' ? 'houses/' : '') . $ph, '140px') ?> alt=""><input type="hidden" name="<?= $n ?>[]" value="<?= pn_e($ph) ?>">
        <figcaption><button type="button" class="cp-ico" data-move="-1" aria-label="Левее" title="Левее">‹</button><button type="button" class="cp-ico" data-move="1" aria-label="Правее" title="Правее">›</button>
        <label class="cp-del" title="Удалить при сохранении"><input type="checkbox" name="<?= $n ?>_del[]" value="<?= pn_e($ph) ?>"> удалить</label></figcaption></figure><?php endforeach; ?></div>
    <label class="cp-drop"><span class="cp-drop-t">Перетащите фото сюда</span><span class="cp-btn sm">Выбрать файлы</span><small>JPG, PNG, WebP до 25 МБ · сожмутся сами</small><input class="cp-vh" type="file" name="<?= $up ?>[]" accept="image/jpeg,image/png,image/webp" multiple></label>
  <?php elseif ($f['type'] === 'file'): $fp = $v !== '' && $v !== null && !empty($f['path']) ? ($f['path'])((string) $v) : null; ?>
    <span class="lbl"><?= pn_e($f['label']) ?></span>
    <?php if ($fp): ?><p class="cp-file">Загружен файл <?= pn_e(strtoupper(pathinfo($fp, PATHINFO_EXTENSION))) ?>, <?= pn_e(pn_file_size((int) filesize($fp))) ?>,
      <?= pn_e(date('d.m.Y H:i', filemtime($fp))) ?> <label class="cp-del"><input type="checkbox" name="<?= $n ?>_del" value="1"> убрать</label></p><?php endif; ?>
    <label class="cp-drop"><span class="cp-drop-t"><?= $fp ? 'Заменить файл' : 'Перетащите файл сюда' ?></span><span class="cp-btn sm">Выбрать файл</span><input class="cp-vh" type="file" name="<?= $n ?>"<?= !empty($f['accept']) ? ' accept="' . pn_e($f['accept']) . '"' : '' ?>></label>
  <?php else: ?>
    <label><?= pn_e($f['label']) ?><input name="<?= $n ?>" value="<?= pn_e((string) $v) ?>"<?= $f['type'] === 'secret' ? ' type="password" autocomplete="new-password" placeholder="' . (isset($secret_set[$n]) ? 'задан — оставьте пустым, чтобы не менять' : 'не задан') . '"' : '' ?><?= in_array($f['type'], ['int', 'number'], true) ? ' inputmode="decimal"' : '' ?>></label>
  <?php endif; ?>
  <?php if (!empty($f['hint'])): ?><small class="cp-hint"><?= pn_e($f['hint']) ?><?php if (!empty($f['link'])): ?> · <a href="<?= pn_e($f['link'][0]) ?>"><?= pn_e($f['link'][1]) ?></a><?php endif; ?></small><?php endif; ?>
  <?php if ($bad): ?><small><?= pn_e($errors[$n]) ?></small><?php endif; ?>
  </div>
<?php endforeach; ?>
  <div class="wide cp-save"><button class="cp-btn red">Сохранить</button><?php if ($ent !== 'settings'): ?><a class="cp-btn ghost" href="/admin/<?= $ent ?>">К списку</a><?php endif; ?></div>
</form>
<?php if ($row): ?>
<div class="cp-row-act cp-after">
  <?php if (!empty($E['publish'])): ?><form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="do" value="<?= $row['published'] ? 'unpublish' : 'publish' ?>"><button class="cp-btn"><?= $row['published'] ? 'Снять с сайта' : 'Опубликовать' ?></button></form><?php endif; ?>
  <?php foreach ($E['actions'] ?? [] as $act => $lab): [$lab, $acls] = is_array($lab) ? $lab : [$lab, 'red']; ?><form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="do" value="<?= pn_e($act) ?>"><button class="cp-btn<?= $acls !== '' ? ' ' . pn_e($acls) : '' ?>"><?= pn_e($lab) ?></button></form><?php endforeach; ?>
  <?php if (!empty($E['copy'])): ?><form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="do" value="copy"><button class="cp-btn">Копировать</button></form><?php endif; ?>
  <?php if ($ent === 'apartments' && $row['published']): ?><a class="cp-btn ghost" href="/kvartiry/<?= pn_e($row['slug']) ?>/" target="_blank">Открыть на сайте</a><?php endif; ?>
  <?php if ($ent === 'houses' && $row['published']): ?><a class="cp-btn ghost" href="/doma/<?= pn_e($row['slug']) ?>/" target="_blank">Открыть на сайте</a><?php endif; ?>
  <form method="post" action="<?= $action ?>" data-confirm="Удалить безвозвратно?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="cp-btn ghost">Удалить</button></form>
</div>
<?php endif; ?>
