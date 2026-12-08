<?php
/** Карточки ленты «Главной» приложения (pn_kb_card): ленты «Выгодные предложения», «Дом уже сдан» и «Вы смотрели» (pn_kb_seen_part). @var array $list */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
foreach ($list as $c): ?>
    <a class="ap-card" href="<?= $e($c['href']) ?>" role="listitem">
      <span class="ap-ph"><img <?= pn_kb_img($c['img'], '250px') ?> alt="" loading="lazy"><?php if ($c['tag'] !== ''): ?><b class="ap-tag<?= $c['red'] ? '' : ' is-dark' ?>"><?= $e($c['tag']) ?></b><?php endif ?></span>
      <b class="ap-pr"><?= $e(pn_rub($c['price'])) ?></b><span class="ap-ln"><?= $e($c['line']) ?></span><span class="ap-wh"><?= $e($c['where']) ?></span>
    </a>
<?php endforeach;
