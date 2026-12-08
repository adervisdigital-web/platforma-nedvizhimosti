<?php /** Подборка от менеджера для клиента (app/selections.php): карточки каталога + «Нравится» и запись на просмотр под каждой.
 *  @var array $sel, $items (Repo::apartments), $liked (id), $cx, $s; int $gone — сколько квартир подборки уже сняты с сайта */
$tel = (string) ($s['phone'] ?? ''); $telHref = (string) ($s['phone_tel'] ?? ''); ?>
<section class="pb-hd" aria-labelledby="pbH">
  <p class="pb-rub">[ <i aria-hidden="true"></i> Подборка от менеджера ]</p>
  <h1 id="pbH" class="pb-h1"><?= pn_e($sel['title']) ?><i class="pb-pt" aria-hidden="true"></i></h1>
  <?php if (trim((string) $sel['note']) !== ''): ?><div class="pb-note"><?= nl2br(pn_e((string) $sel['note'])) ?></div><?php endif; ?>
  <p class="pb-how">Отметьте, что нравится, — менеджер увидит и подберёт похожие. Понравилась квартира — запишитесь на просмотр прямо здесь.</p>
</section>

<?php if ($items): ?>
<div class="pb-grid">
  <?php foreach ($items as $k => $a): $on = in_array((int) $a['id'], $liked, true);
    $what = pn_rooms((int) $a['rooms']) . ', ' . pn_area($a['area']) . ($a['complex'] ? ', ' . $a['complex'] : ''); ?>
  <div class="pb-it">
    <?= pn_render('ct_card', ['a' => $a, 'i' => $k, 'cx' => $cx, 's' => $s]) ?>
    <div class="pb-acts">
      <button type="button" class="pb-like" data-sel-like="<?= (int) $a['id'] ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7.5-4.4-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 5.6-7.5 10-7.5 10z"/></svg><span><?= $on ? 'Нравится' : 'Нравится?' ?></span></button>
      <a class="pb-view" href="kvartiry/<?= pn_e($a['slug']) ?>/" data-lead="viewing" data-title="Запись на просмотр"
        data-want="<?= pn_e('Просмотр из подборки «' . $sel['title'] . '»: ' . $what) ?>" data-ref="kvartiry/<?= pn_e($a['slug']) ?>/">Записаться на просмотр</a>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($gone): ?><p class="pb-gone"><?= $items ? 'Ещё ' . $gone . ' ' . pn_ru_plural($gone, 'квартиры', 'квартир', 'квартир') . ' из подборки' : 'Квартир из этой подборки' ?> уже нет в продаже — менеджер подберёт похожие.</p><?php endif; ?>

<section class="pb-mgr" aria-label="Связь с менеджером">
  <p><b>Есть вопросы по подборке?</b> Позвоните или напишите — ответим ежедневно 9:00–21:00.</p>
  <?php if ($tel !== ''): ?><a class="pg-btn" href="tel:<?= pn_e($telHref) ?>"><?= pn_e($tel) ?></a><?php endif; ?>
</section>
<script src="assets/js/podborka.js" defer></script>
