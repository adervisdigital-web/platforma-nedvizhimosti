<?php
/** Главная кабинета. Со сделкой: тёмный блок сделки + лента событий, табло цифр. Без сделки: плитки «с чего начать».
 *  Дальше — ближайший просмотр, связь с менеджером, приложение. @var array $client, $s, $notes, $stats; @var ?array $next, $deal, $progress */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$name = trim((string) ($client['name'] ?? ''));
$tel = (string) ($s['phone'] ?? '+7 965 500-29-18'); $telHref = (string) ($s['phone_tel'] ?? '+79655002918');
$tg = pn_tg_url($s);
if ($deal) $lead = $e($deal['title']) . ($progress['current'] !== '' ? ': сейчас идёт этап <b>«' . $e($progress['current']) . '»</b>.' : ': все этапы готовы.');
elseif ($next) $lead = $next['state'] === 'confirmed' ? 'Ближайший просмотр — <b>' . $e(pn_kb_date((string) $next['viewing_at'])) . '</b>.' : 'Запись на просмотр получили — менеджер позвонит и подтвердит время.';
else $lead = 'Здесь собираются избранные квартиры, записи на просмотр и ход вашей сделки. С чего начнём?';
$feedNote = fn($n) => ($n['read_at'] === null ? '<i class="kb-dot-i" aria-label="новое"></i>' : '') . ($n['link'] ? '<a href="' . $e($n['link']) . '">' . $e($n['title']) . '</a>' : $e($n['title']));
?>
<section class="kb-hello" aria-labelledby="kb-hh">
  <p class="kb-rub">[ <i class="kb-dot-i"></i> Личный кабинет ]</p>
  <h1 id="kb-hh" class="kb-h1"><?= $name !== '' ? 'Здравствуйте, ' . $e($name) : 'Здравствуйте' ?><i class="kb-pt"></i></h1>
  <p class="kb-lead"><?= $lead ?></p>
</section>

<?php if ($deal): ?>
<div class="kb-hero">
  <?= $dealHtml ?>
  <section class="kb-card kb-hnotes" aria-labelledby="kb-hn">
    <h2 id="kb-hn"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-bell"/></svg>Что нового</h2>
    <?php if ($notes): ?>
    <ul class="kb-feed"><?php foreach ($notes as $n): ?><li><small><?= $e(pn_kb_date(pn_kb_local($n['created_at']))) ?></small><span><?= $feedNote($n) ?></span></li><?php endforeach ?></ul>
    <a class="kb-link" href="/kabinet/uvedomleniya/">Все уведомления</a>
    <?php else: ?><p class="kb-muted">Здесь появятся новые этапы, документы и напоминания о платежах.</p><?php endif ?>
  </section>
</div>
<?php if ($stats): ?>
<div class="kb-stats" style="--kb-n:<?= count($stats) ?>">
  <?php foreach ($stats as [$l, $n, $sub, $red]): ?><div class="kb-card kb-stat<?= $red ? ' is-red' : '' ?>"><p class="kb-stat-l"><?= $e($l) ?></p><p class="kb-stat-n"><?= $e($n) ?></p><p class="kb-stat-s"><?= $e($sub) ?></p></div><?php endforeach ?>
</div>
<?php endif ?>
<?php else: ?>
<nav class="kb-tiles pa-web" aria-label="С чего начать">
  <?php foreach ([['/kvartiry/', 'kv_living3', 'Квартиры', 'проверенные застройщики'], ['/doma/', 'houses/y195_1', 'Дома', 'проекты и рассрочка 0 %'],
      ['/remont/', 'ba_after', 'Ремонт', 'под ключ, замер бесплатно'], ['/ipoteka/', 'keys', 'Ипотека', 'подберём программу']] as [$h, $img, $t, $sub]): ?>
  <a class="kb-tile" href="<?= $h ?>"><img <?= pn_kb_img($img, '(min-width: 900px) 25vw, 50vw') ?> alt="" loading="lazy"><b><?= $t ?><i class="kb-pt"></i></b><small><?= $sub ?></small></a>
  <?php endforeach ?>
</nav>
<?php endif ?>

<?php // витрина каталога (только в приложении): при сделке или записи — после просмотра и менеджера, иначе — сразу
$discover = pn_render('kabinet/_discover', pn_kb_discover_vars() + ['guest' => false]);
$urgent = $deal || !empty($viewingHtml);
if (!$urgent) echo $discover; ?>

<div class="kb-grid">
  <?php if (!empty($viewingHtml)): ?><?= $viewingHtml ?><?php else: ?>
  <section class="kb-card kb-empty" aria-labelledby="kb-hv">
    <h2 id="kb-hv"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-cal"/></svg>Записи на просмотр</h2>
    <p>Пока записей нет. Выберите квартиру и нажмите «Записаться на просмотр» — запись появится здесь.</p>
    <a class="kb-btn kb-btn-ghost" href="/kvartiry/">Выбрать квартиру</a>
  </section>
  <?php endif ?>
  <?php if (!$deal && $notes): ?>
  <section class="kb-card kb-hnotes" aria-labelledby="kb-hn">
    <h2 id="kb-hn"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-bell"/></svg>Последние уведомления</h2>
    <ul class="kb-feed"><?php foreach ($notes as $n): ?><li><small><?= $e(pn_kb_date(pn_kb_local($n['created_at']))) ?></small><span><?= $feedNote($n) ?></span></li><?php endforeach ?></ul>
    <a class="kb-link" href="/kabinet/uvedomleniya/">Все уведомления</a>
  </section>
  <?php endif ?>
  <section class="kb-card kb-dark" aria-labelledby="kb-hc">
    <h2 id="kb-hc"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-phone"/></svg>Ваш менеджер</h2>
    <p class="kb-muted">Ответим на вопросы, подберём время просмотра, выдадим код для входа. Ежедневно 9:00–21:00.</p>
    <p class="kb-mgr-ph"><a href="tel:<?= $e($telHref) ?>"><?= $e($tel) ?></a></p>
    <div class="kb-row">
      <?php $chatN = chat_unread_client((int) $client['id']); ?>
      <a class="kb-btn" href="/kabinet/chat/"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-msg"/></svg>Написать в чат<b class="kb-chat-n" data-kb-chat-n="<?= $chatN ?>"<?= $chatN ? '' : ' hidden' ?>><?= $chatN ?></b></a>
      <a class="kb-btn kb-btn-ghost" href="tel:<?= $e($telHref) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-phone"/></svg>Позвонить</a>
      <?php if ($tg !== ''): ?><a class="kb-btn kb-btn-ghost" href="<?= $e($tg) ?>" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-tg"/></svg>Telegram</a><?php endif ?>
    </div>
  </section>
  <?= pn_render('kabinet/_app', []) ?>
</div>
<?php if ($urgent) echo $discover; ?>
