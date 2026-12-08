<?php /** «Подборки» (app/selections.php): свежие сверху — кому, сколько квартир, открыл ли клиент, что понравилось. Переменные: $rows */ ?>
<p><a class="cp-btn red" href="/admin/selections/new">Новая подборка</a></p>
<?php if (!$rows): ?>
<div class="cp-panel"><p>Подборок пока нет.</p>
<p class="cp-hint">После разговора с клиентом соберите 3–7 подходящих квартир: вставьте ссылки с сайта или номера квартир, напишите пару слов — и отправьте клиенту ссылку в Telegram, WhatsApp или СМС. Клиент откроет без входа, отметит, что нравится, и запишется на просмотр. Когда откроет и что отметит — придёт в рабочий чат Telegram. Подборку для заявки удобно начинать со ссылки «Подборка» в «Заявках».</p></div>
<?php else: ?>
<table class="cp-t"><thead><tr><th>Подборка</th><th>Квартир</th><th>Клиент открыл</th><th>Нравится</th><th>Собрал</th></tr></thead><tbody>
<?php foreach ($rows as $r): $n = count(sel_ids($r)); $lk = count(sel_ids($r, 'liked')); ?>
<tr class="cp-click" data-href="/admin/selections/<?= (int) $r['id'] ?>">
  <td><a href="/admin/selections/<?= (int) $r['id'] ?>"><b><?= pn_e($r['title']) ?></b></a><?= $r['phone'] ? '<br><small class="cp-hint">' . pn_e(phone_pretty((string) $r['phone'])) . '</small>' : '' ?></td>
  <td><?= $n ?></td>
  <td><?= $r['opened_at'] ? '<span class="cp-pill on">открыл</span> <small class="cp-hint">' . pn_e(pn_kb_date(pn_kb_local($r['opened_at']))) . ' · просмотров: ' . (int) $r['views'] . '</small>' : '<span class="cp-pill">ещё нет</span>' ?></td>
  <td><?= $lk ?: '—' ?></td>
  <td><?= pn_e((string) ($r['login'] ?? '')) ?><br><small class="cp-hint"><?= pn_e(pn_kb_date(pn_kb_local($r['created_at']))) ?></small></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
