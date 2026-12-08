<?php /** Каталог и подборки. Переменные: $h1, $path, $group, $apts, $st, $crumbs, $intro, $nav, $cx, $s */
$opt = function (array $vals) { $vals = array_values(array_unique(array_filter($vals))); sort($vals); return $vals; };
$dists = $group === 'district' ? [] : $opt(array_column($apts, 'district'));
$zs = $opt(array_column($apts, 'complex'));
$pill = fn(string $p, string $t, int $n) => '<a href="' . pn_e($p) . '"' . ($p === $path ? ' aria-current="page"' : '') . '>' . pn_e($t) . ' <span>' . $n . '</span></a>';
// приложение: заголовок экрана коротко («Каталог», «Новостройки»), поиск по ЖК/району/улице и ряд «Фильтры» + подборки — прилипают под панелью
// (прямые потомки <main>: липкий блок держится только в пределах родителя; appscreens.css)
$appT = $path === 'kvartiry/' ? 'Каталог' : (string) preg_replace('~ (в|на) Екатеринбурге$| Екатеринбурга$~u', '', $h1); ?>
<p class="pa-lt pa-only"><?= pn_e($appT) ?><i aria-hidden="true"></i></p>
<div class="ap-stk pa-only">
    <form class="ap-search" action="<?= pn_e($path) ?>" method="get" role="search" aria-label="Поиск квартир">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
      <input type="search" name="q" value="<?= pn_e($view['q']['q'] ?? '') ?>" placeholder="ЖК, район или улица" autocomplete="off" enterkeyhint="search" aria-label="ЖК, район или улица">
    </form>
    <nav class="ap-chips" aria-label="Подборки">
      <?php if ($apts): ?><button type="button" class="ap-fbtn" data-ct-ftog-x><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9.5M18.5 7H20M4 17h3.5M12.5 17H20"/><circle cx="16" cy="7" r="2.3"/><circle cx="10" cy="17" r="2.3"/></svg>Фильтры<b data-ct-fn-x hidden></b></button><?php endif; ?>
      <?= $pill('kvartiry/', 'Все', $nav['all']) ?>
      <?php foreach ($nav['type'] as $p => [$t, $n]) echo $pill($p, $t, $n); ?>
      <?php foreach ($nav['rooms'] as $p => [$t, $n]) echo $pill($p, $t, $n); ?>
      <?php foreach ($nav['feat'] as $p => [$t, $n]) echo $pill($p, $t, $n); ?>
    </nav>
</div>
<section class="sx-hero pa-web" style="--sxp:50% 55%"><img class="sx-bg" src="assets/img/ekb_aerial-1600.webp" srcset="assets/img/ekb_aerial-960.webp 960w, assets/img/ekb_aerial-1600.webp 1600w, assets/img/ekb_aerial-1920.webp 1920w, assets/img/ekb_aerial.jpg 2880w" sizes="100vw" alt="" fetchpriority="high" decoding="async"><div class="sx-in">
<nav class="pg-bc" aria-label="Навигация"><?php foreach ($crumbs as $k => [$t, $u]): ?><?= $k ? ' · ' : '' ?><?= $k === count($crumbs) - 1 ? '<span>' . pn_e($t) . '</span>' : '<a href="' . ($u === '' ? './' : pn_e($u)) . '">' . pn_e($t) . '</a>' ?><?php endforeach; ?></nav>
<div class="ct-head">
  <h1><?= pn_e($h1) ?><i class="ct-dot" aria-hidden="true"></i></h1>
  <p class="ct-intro"><?= pn_e($intro) ?></p>
</div>
  <ul class="sx-chips"><li><b><?= count($apts) ?></b> <?= pn_ru_plural(count($apts), "квартира", "квартиры", "квартир") ?></li><?php if ($apts): ?><li>от <b><?= pn_mln((int) min(array_column($apts, "price"))) ?></b></li><?php endif; ?><li><b>0 ₽</b> комиссии</li><li>Только проверенные застройщики</li></ul>
</div></section>

<nav class="ct-pills pa-web" aria-label="Подборки">
  <?= $pill('kvartiry/', 'Все', $nav['all']) ?>
  <?php foreach ($nav['type'] as $p => [$t, $n]) echo $pill($p, $t, $n); ?>
  <span class="ct-sep" aria-hidden="true"></span>
  <?php foreach ($nav['rooms'] as $p => [$t, $n]) echo $pill($p, $t, $n); ?>
  <?php if ($nav['feat']): ?><span class="ct-sep" aria-hidden="true"></span><?php foreach ($nav['feat'] as $p => [$t, $n]) echo $pill($p, $t, $n); ?><?php endif; ?>
</nav>
<?php if ($path === 'kvartiry/semeynaya-ipoteka/'):
    $fam = array_values(array_filter($s['mortgage_programs'] ?? [], fn($p) => mb_stripos((string) ($p['name'] ?? ''), 'семейн') !== false))[0] ?? null; ?>
<section class="ct-fam" aria-label="Семейная ипотека">
  <?php $tiers = $s['family_tiers'] ?? []; $rr = array_column($tiers, 'rate'); $ll = array_column($tiers, 'limit'); ?>
  <div><span>Ставка</span><b><?= $rr ? str_replace('.', ',', (string) min($rr)) . '–' . str_replace('.', ',', (string) max($rr)) . ' %' : ($fam ? str_replace('.', ',', (string) $fam['rate']) . ' %' : 'льготная') ?></b></div>
  <div><span>Лимит</span><b><?= $ll ? str_replace('.', ',', (string) (min($ll) / 1e6)) . '–' . str_replace('.', ',', (string) (max($ll) / 1e6)) . ' млн' : 'по банку' ?></b></div>
  <div><span>Взнос</span><b>от 20 %</b></div>
  <div class="ct-fam-t"><p><?= pn_e(pn_family_note()) ?> Менеджер проверит, подходите ли вы, и подаст заявку сразу в несколько банков.</p><a href="ipoteka/">Все программы и калькулятор →</a></div>
</section>
<?php endif; ?>

<?php if ($apts): ?>
<button type="button" class="ct-ftog pa-web" data-ct-ftog aria-expanded="false" aria-controls="ctFilters"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 5h14M6 10h8M8.5 15h3"/></svg>Фильтры<span class="ct-fn" data-ct-fn hidden></span></button>
<form class="ct-filters" id="ctFilters" data-ct-form aria-label="Фильтры">
  <div class="ct-sh-h pa-only" data-pa-grip><i aria-hidden="true"></i><b>Фильтры</b><button type="button" class="ct-sh-reset" data-ct-reset>Сбросить</button></div>
  <?php $rooms = pn_ct_rooms_ui($group, $apts);   // комнаты из ссылки — в поле выбора комнат, не отдельным скрытым полем
  foreach (['r', 't', 'q'] as $hk) if (($view['q'][$hk] ?? '') !== '' && !($hk === 'r' && $rooms)): ?><input type="hidden" name="<?= $hk ?>" value="<?= pn_e($view['q'][$hk]) ?>" data-ct-extra><?php endif; ?>
  <?php if ($rooms): // несколько вариантов комнат: значение «1,2» — в скрытом поле r (catalog.js); видно в шторке приложения ?>
  <div class="ct-f ct-rmf pa-only"><span id="ctRoomsL">Комнаты</span><input type="hidden" name="r" value="<?= pn_e($view['q']['r'] ?? '') ?>" data-ct-rooms>
    <div class="ct-rch" role="group" aria-labelledby="ctRoomsL"><?php foreach ($rooms as $k): ?><button type="button" aria-pressed="false" data-ct-room="<?= $k ?>"><?= [0 => 'Студия', 4 => '4+'][$k] ?? $k ?></button><?php endforeach; ?></div></div>
  <?php endif; ?>
  <label class="ct-f"><span>Цена, ₽</span><span class="ct-2"><input name="pmin" inputmode="numeric" placeholder="от <?= pn_e(pn_mln($st['pmin'])) ?>" aria-label="Цена от"><input name="pmax" inputmode="numeric" placeholder="до <?= pn_e(pn_mln($st['pmax'])) ?>" aria-label="Цена до"></span></label>
  <label class="ct-f"><span>Площадь от, м²</span><input name="amin" inputmode="decimal" placeholder="<?= pn_e(str_replace('.', ',', (string) pn_num($st['amin']))) ?>"></label>
  <?php if (count($dists) > 1): ?><label class="ct-f"><span>Район</span><select name="d"><option value="">Любой</option><?php foreach ($dists as $d): ?><option value="<?= pn_e(pn_slug($d)) ?>"><?= pn_e($d) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <?php if (count($zs) > 1): ?><label class="ct-f"><span>ЖК</span><select name="z"><option value="">Любой</option><?php foreach ($zs as $z): ?><option value="<?= pn_e($cx[$z]['slug'] ?? pn_slug($z)) ?>"><?= pn_e($z) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label class="ct-f"><span>Этаж</span><select name="fl"><option value="">Любой</option><option value="nf">Не первый</option><option value="nl">Не последний</option><option value="nfnl">Не первый и не последний</option></select></label>
  <?php $years = array_values(array_unique(array_filter(array_map(fn($a) => $a['market'] === 'new' && (int) $a['due'] ? intdiv((int) $a['due'], 100) : 0, $apts)))); sort($years);
  if ($years): ?><label class="ct-f"><span>Срок сдачи</span><select name="due"><option value="">Любой</option><?php foreach ($years as $y): ?><option value="<?= $y ?>">Сдан или до конца <?= $y ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <div class="ct-checks">
    <label class="ct-chk"><input type="checkbox" name="fin" value="1"> С отделкой</label>
    <label class="ct-chk"><input type="checkbox" name="ready" value="1"> Дом сдан</label>
    <?php $hasNear = (bool) array_filter($apts, fn($a) => pn_apt_near($a, $cx)['metro'] !== null || pn_apt_near($a, $cx)['school'] !== null);   // «Что рядом» собрано хоть у одного ЖК
    if ($hasNear): ?><label class="ct-chk"><input type="checkbox" name="metro" value="1"> Метро до 1 км</label>
    <label class="ct-chk"><input type="checkbox" name="school" value="1"> Школа до 500 м</label><?php endif; ?>
  </div>
  <div class="ct-sh-f pa-only"><button type="button" class="ct-sh-go" data-ct-fdone data-ct-cnt-x>Показать</button></div>
</form>
<div class="ct-shade pa-only" data-ct-shade hidden></div>

<div class="ct-bar">
  <p class="ct-count" aria-live="polite">Найдено: <b data-ct-count><?= $view['total'] ?></b></p>
  <?= pn_render('ct_watch', []) ?>
  <button type="button" class="ct-reset" data-ct-reset hidden>Сбросить фильтры</button>
  <div class="ct-bar-r">
    <label class="ct-sort"><span class="ct-vh">Сортировка</span><select name="sort" data-ct-sort>
      <option value="">По умолчанию</option><option value="p">Сначала дешевле</option><option value="-p">Сначала дороже</option><option value="ppm">Дешевле за м²</option><option value="-a">Больше площадь</option><option value="new">Сначала новые</option></select></label>
    <div class="ct-view" role="group" aria-label="Вид"><button type="button" data-view="list" aria-pressed="true">Список</button><button type="button" data-view="map" aria-pressed="false">На карте</button></div>
  </div>
</div>

<div class="ct-grid" data-ct-list<?= $view['server'] ? ' data-ct-server="1" data-ct-total="' . $view['total'] . '" data-ct-step="' . PN_CT_PAGE . '"' : '' ?>>
  <?php foreach ($view['cards'] as $i => $a) echo pn_render('ct_card', ['a' => $a, 'i' => $i, 'cx' => $cx, 's' => $s]); ?>
</div>
<div class="ct-map" data-ct-map hidden role="region" aria-label="Квартиры на карте"></div>
<div class="ct-empty" data-ct-empty hidden><p>По этим условиям ничего не нашлось.</p><button type="button" class="pg-btn" data-ct-reset>Сбросить фильтры</button></div>
<div class="ct-more" data-ct-more-wrap hidden><button type="button" class="pg-btn" data-ct-more>Показать ещё</button></div>
<?php endif; ?>

<?php if (!empty($about)): ?>
<section class="ct-about" aria-labelledby="ctAbout"><h2 id="ctAbout">О районе <?= pn_e($short ?? str_replace('Квартиры в районе ', '', $h1)) ?></h2><div class="ct-about-t"><?= $about ?></div></section>
<?php endif; ?>

<section class="ct-cta">
  <div><h2>Не нашли подходящую?</h2><p>Расскажите, что ищете — подберём из проверенных предложений, в том числе тех, что ещё не на сайте.</p></div>
  <a class="pg-btn red" href="./#lead" data-lead="quiz" data-title="Подберём квартиру" data-want="Подбор квартиры: <?= pn_e($h1) ?>" data-ref="<?= pn_e($path) ?>" data-filters>Подобрать квартиру</a>
</section>

<section class="ct-links pa-web">
  <?php if ($nav['district']): ?><div><h2>Квартиры по районам</h2><nav class="ct-linkl"><?php foreach ($nav['district'] as $p => [$t, $n]): ?><a href="<?= pn_e($p) ?>"<?= $p === $path ? ' aria-current="page"' : '' ?>><?= pn_e($t) ?> <span><?= $n ?></span></a><?php endforeach; ?></nav></div><?php endif; ?>
  <?php if ($nav['dev']): ?><div><h2>Застройщики</h2><nav class="ct-linkl"><?php foreach ($nav['dev'] as $p => [$t, $n]): ?><a href="<?= pn_e($p) ?>"<?= $p === $path ? ' aria-current="page"' : '' ?>><?= pn_e($t) ?> <span><?= $n ?></span></a><?php endforeach; ?></nav></div><?php endif; ?>
  <?php if ($nav['zhk']): ?><div><h2>Жилые комплексы</h2><nav class="ct-linkl"><?php foreach ($nav['zhk'] as $p => [$t, $n]): ?><a href="<?= pn_e($p) ?>"><?= pn_e($t) ?> <span><?= $n ?></span></a><?php endforeach; ?></nav></div><?php endif; ?>
</section>
<script src="assets/js/catalog.js" defer></script>
