<?php /** «+ В подборку» со страницы квартиры: выбрать подборку или начать новую. Переменные: $a (квартира), $rows (последние подборки) */ ?>
<p><a href="/kvartiry/<?= pn_e($a['slug']) ?>/">← К квартире</a></p>
<div class="cp-panel cp-sel">
  <h2 class="cp-sec">Квартира №<?= (int) $a['id'] ?> · <?= pn_e(pn_rooms((int) $a['rooms'])) ?>, <?= pn_e(pn_area($a['area'])) ?> — <?= pn_e(pn_mln((int) $a['price'])) ?></h2>
  <p><a class="cp-btn red" href="/admin/selections/new?items=<?= rawurlencode('№' . (int) $a['id']) ?>">Новая подборка с этой квартирой</a></p>
  <?php if ($rows): ?>
  <form method="post" class="cp-sel-f"><?= csrf_field() ?><input type="hidden" name="apt" value="<?= (int) $a['id'] ?>">
    <label>Или добавить в подборку<select name="sel" required>
      <?php foreach ($rows as $r): ?><option value="<?= (int) $r['id'] ?>"><?= pn_e($r['title']) ?> · <?= count(sel_ids($r)) ?> кв.<?= $r['phone'] ? ' · ' . pn_e(phone_pretty((string) $r['phone'])) : '' ?></option><?php endforeach; ?>
    </select></label>
    <p class="cp-sel-go"><button class="cp-btn">Добавить</button></p>
  </form>
  <?php endif; ?>
</div>
