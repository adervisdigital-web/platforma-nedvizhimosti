<?php /** Оболочка приложения (app/appshell.php → pn_app_chrome). Видна только при html.pn-app. Своего h1 нет — заголовок страницы остаётся в её h1.
 * @var array $tabs; @var bool $root, $share, $bell, $rel, $guest (гость: «Избранное» — список с телефона, data-pa-local); @var string $home, $title; @var ?int $favId; @var int $unread */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$u = fn(string $h) => $rel ? ltrim($h, '/') : $h; ?>
<svg class="pa-sprite" width="0" height="0" aria-hidden="true" focusable="false">
  <symbol id="pa-home" viewBox="0 0 24 24"><path d="M4.5 21V10a6 6 0 0 1 12 0v11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M8.5 21v-9.5a2 2 0 0 1 4 0V21" fill="none" stroke="currentColor" stroke-width="1.6"/><circle class="td" style="fill:var(--td,currentColor)" cx="20" cy="19" r="2.2"/></symbol>
  <symbol id="pa-cat" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M8.2 13.3V9.6a2.3 2.3 0 0 1 4.6 0v3.7" fill="none" stroke="currentColor" stroke-width="1.6"/><circle class="td" style="fill:var(--td,currentColor)" cx="19" cy="19" r="2.4"/></symbol>
  <symbol id="pa-fav" viewBox="0 0 24 24"><path d="M12 20s-7.5-4.4-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 2-1 3.8-2.4 5.3" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="17.6" cy="18.6" r="2.2"/></symbol>
  <symbol id="pa-pct" viewBox="0 0 24 24"><path d="M18 5L6 19" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle cx="7" cy="7" r="2.6" fill="none" stroke="currentColor" stroke-width="1.6"/><circle class="td" style="fill:var(--td,currentColor)" cx="17" cy="17" r="2.8"/></symbol>
  <symbol id="pa-in" viewBox="0 0 24 24"><path d="M13 4.5h4.5a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H13" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M3.5 12h10M10 8.5l3.5 3.5-3.5 3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="4.5" cy="19" r="2"/></symbol>
  <symbol id="pa-deal" viewBox="0 0 24 24"><path d="M6 3.5h8l4 4V20.5H6z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8.8 13.5l2 2 3.5-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="18" cy="19" r="2.4"/></symbol>
  <symbol id="pa-zap" viewBox="0 0 24 24"><rect x="3.5" y="5.5" width="17" height="15" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3.5 10h17M8 3.5v4M16 3.5v4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="15.5" cy="15.5" r="2"/></symbol>
  <symbol id="pa-user" viewBox="0 0 24 24"><circle cx="11" cy="8" r="3.6" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M4 20.5c.6-3.6 3.4-5.7 7-5.7 1.6 0 3 .4 4.2 1.2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle class="td" style="fill:var(--td,currentColor)" cx="18.6" cy="19" r="2.2"/></symbol>
  <symbol id="pa-bell" viewBox="0 0 24 24"><path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M10 21h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
  <symbol id="pa-msg" viewBox="0 0 24 24"><path d="M4 5.5h16v10.5H10l-4.5 3.5V16H4z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="8.5" cy="10.8" r="1" fill="currentColor"/><circle cx="12" cy="10.8" r="1" fill="currentColor"/><circle cx="15.5" cy="10.8" r="1" fill="currentColor"/></symbol>
  <symbol id="pa-back" viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
  <symbol id="pa-share" viewBox="0 0 24 24"><circle cx="18" cy="5" r="2.5" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="6" cy="12" r="2.5" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="18" cy="19" r="2.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M8.2 10.8l7.6-4.4M8.2 13.2l7.6 4.4" stroke="currentColor" stroke-width="1.6"/></symbol>
  <symbol id="pa-heart" viewBox="0 0 24 24"><path d="M12 20.3s-8-4.7-8-10.6A4.6 4.6 0 0 1 12 6.9a4.6 4.6 0 0 1 8 2.8c0 5.9-8 10.6-8 10.6z" style="fill:var(--pa-hf,none)" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></symbol>
</svg>
<div class="pa" id="pa" data-root="<?= $root ? 1 : 0 ?>" data-home="<?= $e($u($home)) ?>">
<header class="pa-bar">
  <?php if (!empty($logo)): ?>
  <a class="pa-logo" href="<?= $e($u('/kabinet/')) ?>" aria-label="Платформа недвижимости — главная"><svg viewBox="0 0 76 72" aria-hidden="true"><path d="M0 72V24A24 24 0 0 1 48 24V72H33V26A9 9 0 0 0 15 26V72Z" fill="currentColor"/><circle cx="67" cy="63" r="9" fill="#F5553C"/></svg><span><b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small></span></a>
  <?php else: ?>
  <a class="pa-back" href="<?= $e($u($home)) ?>" aria-label="Назад" data-pa-back><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-back"/></svg></a>
  <?php endif ?>
  <p class="pa-title"><?= $e($title) ?></p>
  <div class="pa-act">
    <?php if (!empty($logo) && $guest): ?><a class="pa-in" href="<?= $e($u('/kabinet/vhod/')) ?>" aria-label="Войти по номеру телефона"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-user"/></svg></a><?php endif ?>
    <?php if ($share): ?><button type="button" class="pa-share" data-share aria-label="Поделиться ссылкой"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-share"/></svg></button><?php endif ?>
    <?php if ($favId !== null): ?><button type="button" class="pa-fav" data-fav="<?= (int) $favId ?>" aria-pressed="false" aria-label="В избранное"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-heart"/></svg></button><?php endif ?>
    <?php if (!empty($hfav)): ?><button type="button" class="pa-fav" data-hfav="<?= $e($hfav) ?>" aria-pressed="false" aria-label="Проект — в избранное"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-heart"/></svg></button><?php endif ?>
    <?php if ($bell): $cn = (int) ($chatN ?? 0); ?><a class="pa-bell pa-chat" href="<?= $u('/kabinet/chat/') ?>" aria-label="Чат с менеджером<?= $cn ? ': новых ' . $cn : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-msg"/></svg><?php if ($cn): ?><b><?= $cn > 9 ? '9+' : $cn ?></b><?php endif ?></a><?php endif ?>
    <?php if ($bell): ?><a class="pa-bell" href="<?= $u('/kabinet/uvedomleniya/') ?>" aria-label="Уведомления<?= $unread ? ': новых ' . $unread : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#pa-bell"/></svg><?php if ($unread): ?><b><?= $unread > 9 ? '9+' : $unread ?></b><?php endif ?></a><?php endif ?>
  </div>
</header>
<nav class="pa-tabs" aria-label="Вкладки приложения">
  <?php foreach ($tabs as $t): ?><a class="pa-tab" data-tab="<?= $t['key'] ?>"<?= $guest && $t['key'] === 'fav' ? ' data-pa-local' : '' ?> href="<?= $u($t['href']) ?>"<?= $t['on'] ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#<?= $t['icon'] ?>"/></svg><span><?= $t['label'] ?></span></a><?php endforeach ?>
</nav>
<div class="pa-off" role="status" hidden>Нет сети — показана сохранённая версия</div>
<div class="pa-ptr" aria-hidden="true"><i></i></div>
</div>
