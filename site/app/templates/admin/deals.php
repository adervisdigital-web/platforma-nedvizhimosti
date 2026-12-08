<?php /** Сделки. Переменные: $rows (с phone, client_name, progress) */ ?>
<?php if (!$rows): ?>
<div class="cp-panel"><p>Сделок пока нет.</p><p class="cp-hint">Сделка создаётся в карточке клиента: раздел «Клиенты» → клиент → «Создать сделку».</p></div>
<?php else: ?>
<table class="cp-t"><thead><tr><th>Сделка</th><th>Клиент</th><th>Этап</th><th>Статус</th></tr></thead><tbody>
<?php foreach ($rows as $r): $p = $r['progress']; ?>
<tr class="cp-click" data-href="/admin/deals/<?= (int) $r['id'] ?>">
  <td><a href="/admin/deals/<?= (int) $r['id'] ?>"><b>№<?= (int) $r['id'] ?> · <?= pn_e($r['title']) ?></b></a><br><small class="cp-hint"><?= pn_e(PN_DEAL_KINDS[$r['kind']] ?? $r['kind']) ?></small></td>
  <td><?= pn_e(pn_client_phone($r['phone'])) ?><?= $r['client_name'] ? '<br>' . pn_e($r['client_name']) : '' ?></td>
  <td><?= $p['done'] ?> из <?= $p['total'] ?><?= $p['current'] !== '' ? '<br><small class="cp-hint">сейчас: ' . pn_e($p['current']) . '</small>' : '' ?></td>
  <td><span class="cp-pill<?= $r['status'] === 'active' ? ' on' : '' ?>"><?= pn_e(PN_DEAL_STATUS[$r['status']] ?? $r['status']) ?></span></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
