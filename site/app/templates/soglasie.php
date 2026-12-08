<?php
/** Согласие на обработку персональных данных — отдельный документ (152-ФЗ). Пока в настройках не отмечено «проверено юристом»
 *  (privacy_approved — одна отметка на политику и согласие) — пометка «черновик». Текст — consent_text.php. */
$s = Repo::settingsAll();
?>
<nav class="pg-bc" aria-label="Навигация"><a href="./">Главная</a> · <span>Согласие на обработку персональных данных</span></nav>
<article class="pg-doc pv-doc">
  <h1>Согласие на обработку персональных данных</h1>
  <?php if (empty($s['privacy_approved'])): ?><p class="pv-draft" role="note"><b>Черновик.</b> Текст готовится к проверке юристом и может измениться.</p><?php endif ?>
  <?= pn_render('consent_text', ['s' => $s]) ?>
</article>
