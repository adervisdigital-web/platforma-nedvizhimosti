<?php /** Страница ЖК. Переменные: $z (pn_complexes_full), $apts, $st, $crumbs, $others [путь => [имя, кол-во]], $cx, $s, $settings */
$photos = array_map(fn($ph, $k) => [pn_img_attrs($ph, '(max-width: 1000px) 100vw, 62vw'), $z['name'] . ($k ? ', фото ' . ($k + 1) : '')],
    $z['photos'] ?: [$apts[0]['photos'][0] ?? 'zhk'], array_keys($z['photos'] ?: [0]));
$tel = $settings['phone_tel'] ?? '';
$rooms = array_count_values(array_map(fn($a) => $a['rooms'] >= 4 ? 4 : $a['rooms'], $apts)); ksort($rooms);
$statuses = array_values(array_unique(array_map(fn($a) => explode(' · ', (string) $a['house_status'])[0], $apts))); ?>
<nav class="pg-bc" aria-label="Навигация"><a href="./">Главная</a> · <a href="kvartiry/">Квартиры</a> · <span><?= pn_e($z['name']) ?></span></nav>
<div class="ob">
  <div class="ob-main">
    <?= pn_render('obj_gallery', ['photos' => $photos, 'plans' => []]) ?>

    <section class="ob-facts" aria-label="Коротко о ЖК">
      <div><span>Квартир в продаже</span><b><?= $st['n'] ?></b></div>
      <div><span>Цены</span><b>от <?= pn_e(pn_mln($st['pmin'])) ?></b></div>
      <div><span>Площади</span><b><?= str_replace('.', ',', (string) pn_num($st['amin'])) ?>–<?= str_replace('.', ',', (string) pn_num($st['amax'])) ?> м²</b></div>
      <div><span>Дом</span><b><?= pn_e(implode(', ', $statuses)) ?></b></div>
    </section>

    <?php if ($z['description']): ?>
    <section class="ob-sec" id="about" data-pa-row="doc"><h2 data-sum="<?= pn_e(trim((string) (preg_split('~(?<=[.!?])\s+~u', trim((string) $z['description']))[0] ?? ''))) ?>">О комплексе</h2>
      <div class="ob-txt"><?php foreach (preg_split('~\R{2,}~', trim($z['description'])) as $p): ?><p><?= nl2br(pn_e($p)) ?></p><?php endforeach; ?></div>
    </section>
    <?php endif; ?>

    <?php if ($z['checks']): ?>
    <section class="ob-sec" id="checks" data-pa-row="shield"><h2 data-sum="<?= pn_e(implode(', ', array_slice($z['checks'], 0, 3))) ?>">Что мы проверили</h2>
      <ul class="ob-checks"><?php foreach ($z['checks'] as $c): ?><li><i aria-hidden="true"></i><?= pn_e($c) ?></li><?php endforeach; ?></ul>
      <p class="ob-note">Проверяем застройщика и документы до того, как показать квартиры на сайте.</p>
    </section>
    <?php endif; ?>

    <?php $prog = pn_progress_for((int) $z['id']);   // ход строительства (app/progress.php): новые сверху, фото — на весь экран (page.js)
    if ($prog): ?>
    <section class="ob-sec ob-prog" id="progress" data-pa-row="build"><h2 data-sum="<?= pn_e($prog[0]['label'] . ' · ' . count($prog) . ' ' . pn_ru_plural(count($prog), 'отчёт', 'отчёта', 'отчётов')) ?>">Ход строительства</h2>
      <?php foreach ($prog as $k => $r): ?>
      <article class="ob-prog-r" data-prog>
        <h3><?= pn_e($r['label']) ?></h3>
        <?php if ($r['note'] !== ''): ?><p><?= nl2br(pn_e($r['note'])) ?></p><?php endif; ?>
        <?php if ($r['photos']): ?><div class="ob-prog-ph"><?php foreach ($r['photos'] as $i => $ph): ?><button type="button" aria-label="Фото <?= $i + 1 ?> из <?= count($r['photos']) ?>, <?= pn_e($r['label']) ?>"><img data-prog-img <?= pn_img_attrs($ph, '(max-width: 700px) 70vw, 280px') ?> alt="<?= pn_e($z['name'] . ', ' . $r['label']) ?>" loading="lazy"></button><?php endforeach; ?></div><?php endif; ?>
      </article>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php $nbv = pn_nearby_view($z['nearby'] ?? null);   // «что рядом» по OpenStreetMap (app/nearby.php)
    if ($nbv): ?>
    <section class="ob-sec ob-nb" id="nearby" data-pa-row="pin"><h2 data-sum="<?= pn_e(pn_nearby_line($z['nearby'])) ?>">Что рядом</h2>
      <ul class="ob-nb-l">
        <?php foreach ($nbv as $k => $v): ?>
        <li><b><?= pn_e($v['label']) ?></b><span><?= $v['n'] ?> в радиусе <?= pn_e(pn_nearby_dist($v['r'])) ?></span>
          <small><?= pn_e($v['near']) ?><?= $v['name'] !== '' ? ($k === 'metro' ? ' «' . pn_e($v['name']) . '»' : ' — ' . pn_e($v['name'])) : '' ?>, <?= pn_e($v['dist']) ?></small></li>
        <?php endforeach; ?>
      </ul>
      <p class="ob-note">Расстояния — по прямой. Данные: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">участники OpenStreetMap</a>, обновляются раз в месяц.</p>
    </section>
    <?php endif; ?>

    <section class="ob-sec" id="flats"><h2>Квартиры в продаже</h2>
      <div class="ct-bar ct-bar-z">
        <p class="ct-count">Найдено: <b data-ct-count><?= $view['total'] ?></b></p>
        <?= pn_render('ct_watch', []) ?>
        <div class="ct-bar-r"><label class="ct-sort"><span class="ct-vh">Сортировка</span><select name="sort" data-ct-sort>
          <option value="">По умолчанию</option><option value="p">Сначала дешевле</option><option value="-p">Сначала дороже</option><option value="ppm">Дешевле за м²</option><option value="-a">Больше площадь</option><option value="new">Сначала новые</option></select></label></div>
      </div>
      <?php $zq = $view['q'] ?? []; $zlab = [];   // фильтр из ссылки (?r=2, ?t=new, ?q=…): виден, сбрасывается, catalog.js держит его в адресе и запросах
      if (($zq['r'] ?? '') !== '') $zlab[] = implode(', ', array_map(fn($r) => $r === '0' ? 'студии' : ($r === '4' ? '4+ комн.' : $r . '-комн.'), array_filter(explode(',', $zq['r']), 'ctype_digit')));
      if (($zq['t'] ?? '') !== '') $zlab[] = $zq['t'] === 'sec' ? 'вторичка' : 'новостройки';
      if (($zq['q'] ?? '') !== '') $zlab[] = '«' . $zq['q'] . '»';
      if ($zlab): ?>
      <form class="ct-zf" data-ct-form><?php foreach (['r', 't', 'q'] as $hk) if (($zq[$hk] ?? '') !== ''): ?><input type="hidden" name="<?= $hk ?>" value="<?= pn_e($zq[$hk]) ?>" data-ct-extra><?php endif; ?>
        <p>Показаны: <b><?= pn_e(implode(' · ', array_filter($zlab))) ?></b></p><button type="button" class="ct-reset" data-ct-reset>Показать все</button></form>
      <?php endif; ?>
      <div class="ct-grid ct-grid-z" data-ct-list<?= $view['server'] ? ' data-ct-server="1" data-ct-total="' . $view['total'] . '" data-ct-step="' . PN_CT_PAGE . '"' : '' ?>><?php foreach ($view['cards'] as $i => $a) echo pn_render('ct_card', ['a' => $a, 'i' => $i, 'cx' => $cx, 's' => $s]); ?></div>
      <div class="ct-more" data-ct-more-wrap hidden><button type="button" class="pg-btn" data-ct-more>Показать ещё</button></div>
    </section>

    <?php if ($z['lat'] && $z['lng']): ?>
    <section class="ob-sec" id="map" data-pa-row="pin"><h2 data-sum="<?= pn_e($z['address'] ?: $z['district']) ?>">На карте</h2>
      <div class="ob-map" data-map data-lat="<?= $z['lat'] ?>" data-lng="<?= $z['lng'] ?>" data-title="<?= pn_e($z['name']) ?>" role="img" aria-label="Карта: <?= pn_e($z['name']) ?>"></div>
      <?php if ($z['address']): ?><p class="ob-note"><?= pn_e($z['address']) ?></p><?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside class="ob-side">
    <div class="ob-card">
      <p class="pg-tag">Жилой комплекс · <?= pn_e($z['district']) ?></p>
      <h1><?= pn_e($z['name']) ?></h1>
      <p class="pg-where"><?= pn_e($z['address'] ?: $z['district']) ?><?= $z['developer'] ? ' · застройщик ' . pn_e($z['developer']) : '' ?></p>
      <p class="pg-price">от <?= pn_rub($st['pmin']) ?></p>
      <p class="pg-sub"><?= $st['n'] ?> <?= pn_ru_plural($st['n'], 'квартира', 'квартиры', 'квартир') ?> в продаже</p>
      <div class="ct-rooms"><?php foreach ($rooms as $r => $n): ?><span><?= $r === 0 ? 'Студии' : ($r === 4 ? '4+ комн.' : "$r-комн.") ?> <b><?= $n ?></b></span><?php endforeach; ?></div>
      <div class="ob-ok"><i aria-hidden="true"></i><span><b>Застройщик проверен Платформой</b><br>0 ₽ комиссии для покупателя</span></div>
      <div class="pg-act">
        <a class="pg-btn red" href="#flats">Смотреть квартиры</a>
        <a class="pg-btn" href="tel:<?= pn_e($tel) ?>">Позвонить</a>
        <button type="button" class="pg-btn ghost" data-share aria-label="Поделиться ссылкой"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="M8.2 10.8l7.6-4.4M8.2 13.2l7.6 4.4"/></svg>Поделиться</button>
      </div>
      <p class="ob-mgr">На связи <?= pn_e($settings['hours_from'] ?? '9:00') ?>–<?= pn_e($settings['hours_to'] ?? '21:00') ?> · <a href="tel:<?= pn_e($tel) ?>"><?= pn_e($settings['phone'] ?? '') ?></a></p>
    </div>
  </aside>
</div>

<?php if ($others): ?>
<section class="ct-links"><div><h2>Другие жилые комплексы</h2><nav class="ct-linkl"><?php foreach ($others as $p => [$t, $n]): ?><a href="<?= pn_e($p) ?>"><?= pn_e($t) ?> <span><?= $n ?></span></a><?php endforeach; ?></nav></div>
  <div><h2>Каталог</h2><nav class="ct-linkl"><a href="kvartiry/">Все квартиры</a><a href="kvartiry/novostroyki/">Новостройки</a><a href="kvartiry/rayon/<?= pn_e(pn_slug($z['district'])) ?>/">Квартиры в районе <?= pn_e($z['district']) ?></a></nav></div></section>
<?php endif; ?>
<div class="ob-bar"><div><b>от <?= pn_rub($st['pmin']) ?></b><span><?= $st['n'] ?> <?= pn_ru_plural($st['n'], 'квартира', 'квартиры', 'квартир') ?></span></div><a class="pg-btn red" href="#flats">Квартиры</a></div>
<script src="assets/js/page.js" defer></script>
<script src="assets/js/catalog.js" defer></script>
