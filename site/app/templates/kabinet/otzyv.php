<?php
/** Отзыв по завершённой сделке (app/reviews.php). @var array $d (deal_get), ?array $review — уже оставленный отзыв */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<section class="kb-hello" aria-labelledby="kb-rh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Отзыв ]</p>
  <h1 id="kb-rh" class="kb-h1">Как всё прошло?<i class="kb-pt"></i></h1>
  <p class="kb-lead"><?= $e($d['title']) ?></p>
</section>
<?php if ($review): ?>
<section class="kb-card kb-rv-ok" role="status"><h2 class="kb-h2">Спасибо за отзыв<i class="kb-pt"></i></h2>
  <p>Оценка: <?= str_repeat('★', (int) $review['rating']) . str_repeat('☆', 5 - (int) $review['rating']) ?>. <?= $review['allow_publish'] ? 'Опубликуем на сайте после проверки.' : 'Отзыв увидят только наши сотрудники.' ?></p>
  <a class="kb-btn" href="/kabinet/sdelka/<?= (int) $d['id'] ?>/">К сделке</a></section>
<?php else: ?>
<form class="kb-card kb-rv" data-kb-review="<?= (int) $d['id'] ?>" novalidate>
  <fieldset class="kb-rv-stars"><legend>Ваша оценка</legend>
    <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" name="rating" id="kb-rt<?= $i ?>" value="<?= $i ?>"<?= $i === 5 ? ' checked' : '' ?>><label for="kb-rt<?= $i ?>" title="<?= $i ?> из 5">★</label><?php endfor ?>
  </fieldset>
  <label class="kb-field"><span>Что понравилось, что улучшить</span><textarea name="text" rows="5" maxlength="1500" required placeholder="Пара предложений о сделке, менеджере, сроках"></textarea></label>
  <label class="kb-field"><span>Как подписать отзыв</span><input name="name" maxlength="60" placeholder="Имя (необязательно)"></label>
  <label class="kb-check"><input type="checkbox" name="publish" checked> <span>Можно опубликовать на сайте (с именем, без телефона)</span></label>
  <p class="kb-err" hidden></p>
  <button class="kb-btn" type="submit">Отправить отзыв</button>
</form>
<?php endif ?>
