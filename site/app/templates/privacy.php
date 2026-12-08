<?php
/** Политика обработки персональных данных. Пока в настройках не отмечено «проверено юристом» (privacy_approved) — пометка «черновик».
 *  Настройки читаются заново (не кэш страницы): отметка в админке видна сразу. Текст — privacy_text.php. */
$s = Repo::settingsAll();
?>
<nav class="pg-bc" aria-label="Навигация"><a href="./">Главная</a> · <span>Политика обработки персональных данных</span></nav>
<article class="pg-doc pv-doc">
  <h1>Политика обработки персональных данных</h1>
  <?php if (empty($s['privacy_approved'])): ?><p class="pv-draft" role="note"><b>Черновик.</b> Текст готовится к проверке юристом и может измениться.</p><?php endif ?>
  <?= pn_render('privacy_text', ['s' => $s]) ?>
</article>
