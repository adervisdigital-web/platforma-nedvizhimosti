<?php /** Заявки. Переменные: $rows, $stf, $q (поиск), $pg (страницы), $qs (параметры для форм), $undel, $counts, $deliv ['tg' => bool, 'mail' => bool], $tgerr — последний отказ Telegram или null */
$ru = ['new' => 'новая', 'work' => 'в работе', 'closed' => 'закрыта'];
$tabs = ['new' => 'Новые', 'work' => 'В работе', 'closed' => 'Закрыты'];
$undel = $undel ?? count(array_filter($rows, 'lead_undelivered')); $q = $q ?? ''; $qs = $qs ?? ($stf ? '?st=' . $stf : '');
$tz = new DateTimeZone(date_default_timezone_get()); $today = (new DateTime('now', $tz))->format('Y-m-d'); ?>
<div class="cp-stats">
  <a class="cp-stat<?= $stf === '' ? ' cur' : '' ?>" href="/admin/leads"><b><?= array_sum($counts) ?></b><span>Все заявки</span></a>
  <?php foreach ($tabs as $k => $t): ?><a class="cp-stat st-<?= $k ?><?= $stf === $k ? ' cur' : '' ?>" href="/admin/leads?st=<?= $k ?>"><b><?= (int) ($counts[$k] ?? 0) ?></b><span><?= $t ?></span></a><?php endforeach; ?>
  <a class="cp-stat<?= !empty($mine) ? ' cur' : '' ?>" href="/admin/leads?mine=1"><b><?= (int) ($myN ?? 0) ?></b><span>Мои в работе</span></a>
  <a class="cp-stat cp-csv" href="/admin/leads/csv"><b>CSV</b><span>Скачать для Excel</span></a>
</div>
<?php if (array_sum($counts)): ?><form class="cp-bar" method="get" action="/admin/leads" role="search"><?php if ($stf): ?><input type="hidden" name="st" value="<?= pn_e($stf) ?>"><?php endif; ?><?php if (!empty($mine)): ?><input type="hidden" name="mine" value="1"><?php endif; ?>
  <label class="cp-search"><span class="cp-vh">Поиск по заявкам</span><input name="q" value="<?= pn_e($q) ?>" placeholder="Поиск: телефон, имя, заметка" type="search"></label>
  <button class="cp-btn">Найти</button><?php if ($q !== ''): ?><a class="cp-btn ghost" href="/admin/leads<?= $stf ? '?st=' . $stf : (!empty($mine) ? '?mine=1' : '') ?>">Сбросить</a><?php endif; ?>
</form><?php endif; ?>
<?php if ($undel): ?><form method="post" class="cp-flash cp-warn"><?= csrf_field() ?><input type="hidden" name="do" value="retry"><span>Не доставлено в Telegram или на почту: <b><?= $undel ?></b>. Проверьте настройки доставки.<?php if (!empty($tgerr['desc'])): ?> Telegram ответил: <?= pn_e($tgerr['desc']) ?>.<?php endif ?></span> <button class="cp-btn sm">Отправить ещё раз</button></form><?php endif; ?>
<?php if (!$rows && $q !== ''): ?><div class="cp-empty"><p>Ничего не найдено.</p><a class="cp-btn" href="/admin/leads">Все заявки</a></div>
<?php elseif (!$rows && ($stf || !empty($mine))): ?><div class="cp-empty"><p><?= $stf ? 'В этом статусе заявок нет.' : 'Заявок, где вы ответственный, нет.' ?></p><a class="cp-btn" href="/admin/leads">Все заявки</a></div>
<?php elseif (!$rows): ?><div class="cp-empty cp-onb">
  <div class="cp-onb-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/></svg></div>
  <h2>Заявок пока нет</h2>
  <p>Как только клиент оставит телефон на сайте, заявка появится здесь, а менеджер получит уведомление.</p>
  <ol class="cp-steps">
    <li><b>Клиент</b> оставляет телефон: подбор, «перезвоните», запись на просмотр</li>
    <li><b>Заявка</b> сохраняется здесь — даже если Telegram и почта недоступны</li>
    <li><b>Менеджер</b> получает уведомление и отмечает статус: в работе, закрыта</li>
  </ol>
  <div class="cp-deliv">
    <span class="cp-pill<?= $deliv['tg'] ? ' on' : '' ?>">Telegram <?= $deliv['tg'] ? 'подключён' : 'не подключён' ?></span>
    <span class="cp-pill<?= $deliv['mail'] ? ' on' : '' ?>">Почта <?= $deliv['mail'] ? 'подключена' : 'не подключена' ?></span>
    <?php if (!$deliv['tg'] || !$deliv['mail']): ?><a class="cp-btn red sm" href="/admin/settings">Подключить уведомления</a><?php endif; ?>
    <a class="cp-btn sm" href="/" target="_blank">Открыть сайт ↗</a>
  </div>
</div><?php else: ?>
<table class="cp-t cp-leads"><thead><tr><th>Заявка</th><th>Клиент</th><th>Что ищет</th><th>Статус и заметка</th></tr></thead><tbody>
<?php foreach ($rows as $l): $ts = (new DateTime($l['created_at'], new DateTimeZone('UTC')))->setTimezone($tz);
    $when = $ts->format('Y-m-d') === $today ? 'сегодня, ' . $ts->format('H:i') : $ts->format('d.m, H:i'); ?>
<tr class="ld-<?= $l['status'] ?>">
  <td><b class="cp-nw">№<?= $l['id'] ?></b><?php if (!empty($l['dup_of'])): ?> <span class="cp-dup" title="Этот номер уже оставлял заявку за последние 24 часа">повтор №<?= (int) $l['dup_of'] ?></span><?php endif; ?><br><small class="cp-hint"><?= $when ?></small><?php if (lead_undelivered($l)): ?><br><span class="cp-undel">не доставлена</span><?php endif; ?></td>
  <td><a class="cp-phone" href="tel:<?= pn_e($l['phone']) ?>"><?= pn_e(phone_pretty($l['phone'])) ?></a><?php if ($l['name']): ?><br><?= pn_e($l['name']) ?><?php endif; ?><br><a class="cp-mini" href="/admin/selections/new?lead=<?= (int) $l['id'] ?>">Подборка</a></td>
  <td><span class="cp-kind k-<?= pn_e($l['kind']) ?>"><?= pn_e(lead_kind_ru($l['kind'])) ?></span><?= $l['want'] && $l['want'] !== lead_kind_ru($l['kind']) ? ' <b>' . pn_e($l['want']) . '</b>' : '' ?>
    <?php $det = implode(' · ', array_filter([$l['budget'], $l['area'], $l['slot']])); if ($det): ?><br><small class="cp-hint"><?= pn_e($det) ?></small><?php endif; ?>
    <?php if (!empty($l['source'])): ?><br><small class="cp-hint"><?= pn_e($l['source']) ?></small><?php endif; ?>
    <?php if ($l['object_ref']): ?><br><small><?= preg_match('~^(kvartiry|doma)/~', $l['object_ref']) ? '<a href="/' . pn_e(rtrim($l['object_ref'], '/')) . '/" target="_blank">' . pn_e($l['object_ref']) . ' ↗</a>' : pn_e($l['object_ref']) ?></small><?php endif; ?></td>
  <td><form method="post" action="/admin/leads/<?= $l['id'] ?><?= pn_e($qs) ?>" class="cp-lf"><?= csrf_field() ?><input type="hidden" name="do" value="status">
    <select name="status" class="cp-st st-<?= $l['status'] ?>" aria-label="Статус заявки №<?= $l['id'] ?>"><?php foreach ($ru as $k => $t): ?><option value="<?= $k ?>"<?= $l['status'] === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
    <select name="assigned_to" class="cp-asg" aria-label="Ответственный за заявку №<?= $l['id'] ?>"><option value="">— ответственный</option><?php foreach ($users ?? [] as $us): ?><option value="<?= (int) $us['id'] ?>"<?= (int) $l['assigned_to'] === (int) $us['id'] ? ' selected' : '' ?>><?= pn_e($us['login']) ?></option><?php endforeach; ?><?php if ($l['assigned_to']): ?><option value="0">снять ответственного</option><?php endif; ?></select>
    <input name="note" value="<?= pn_e($l['note']) ?>" placeholder="Заметка: о чём договорились" aria-label="Заметка к заявке №<?= $l['id'] ?>"><button class="cp-btn sm">Сохранить</button></form>
    <?php if (!$l['assigned_to'] && !empty($l['assigned_name'])): ?><small class="cp-hint">Взял: <?= pn_e($l['assigned_name']) ?> (Telegram)</small><?php endif; ?>
    <?php if ($l['kind'] === 'viewing'): ?><?php if (!empty($l['canceled_at'])): ?><small class="cp-hint">Клиент отменил запись в кабинете</small><?php else: ?>
    <form method="post" action="/admin/leads/<?= $l['id'] ?><?= pn_e($qs) ?>" class="cp-lf cp-vw"><?= csrf_field() ?><input type="hidden" name="do" value="viewing">
    <input type="datetime-local" name="viewing_at" value="<?= $l['viewing_at'] ? pn_e(str_replace(' ', 'T', $l['viewing_at'])) : '' ?>" required aria-label="Время просмотра по заявке №<?= $l['id'] ?>"><button class="cp-btn sm"><?= $l['viewing_at'] ? 'Изменить время' : 'Подтвердить время' ?></button></form><?php endif; ?><?php endif; ?></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php $base = '/admin/leads'; if (isset($pg)) include __DIR__ . '/_pager.php'; ?>
<?php endif; ?>
