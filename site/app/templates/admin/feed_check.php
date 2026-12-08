<?php /** «Проверить без загрузки»: что сайт поймёт из выгрузки. Переменные: $R (pn_feed_check), $id */
$m = $R['meta']; $f = $R['feed'];
$fmt = PN_FEED_FORMAT_NAMES[$R['format'] ?? ''] ?? null;
$colNames = ['ext' => 'ID', 'flatnum' => 'номер квартиры', 'complex' => 'ЖК', 'house' => 'дом/корпус', 'section' => 'секция', 'rooms' => 'комнаты', 'area' => 'площадь',
    'kitchen' => 'кухня', 'living' => 'жилая', 'floor' => 'этаж', 'floors' => 'этажность', 'price' => 'цена', 'price_sale' => 'цена со скидкой', 'price_m2' => 'цена за м²',
    'finish' => 'отделка', 'due' => 'срок сдачи', 'address' => 'адрес', 'city' => 'город', 'district' => 'район', 'developer' => 'застройщик', 'status' => 'статус',
    'plan' => 'планировка', 'photos' => 'фото', 'description' => 'описание', 'lat' => 'широта', 'lng' => 'долгота', 'ceiling' => 'потолки', 'market' => 'рынок',
    'bathroom' => 'санузел', 'balcony' => 'балкон', 'avito_dev' => 'ID новостройки Авито'];
$devState = ['verified' => ['on', 'проверен'], 'known' => ['', 'не проверен'], 'new' => ['demo', 'новый — добавится непроверенным'], 'none' => ['', '—']];
$mb = fn(int $b) => pn_file_size($b); ?>
<p class="cp-hint cp-intro">Выгрузка прочитана целиком, но в базу ничего не записано. Источник: <?= trim((string) $f['url']) !== '' ? 'ссылка ' . pn_e(mb_strimwidth((string) $f['url'], 0, 90, '…')) : 'загруженный файл' ?>.</p>
<?php if ($R['error'] !== null): ?>
<p class="cp-flash cp-warn" role="alert">Не получилось: <?= pn_e($R['error']) ?></p>
<?php endif; ?>
<div class="cp-kpi">
  <div class="cp-stat"><b><?= $fmt ? pn_e($fmt) : '—' ?></b><span>Формат<?= $R['bytes'] ? ' · ' . $mb($R['bytes']) : '' ?></span></div>
  <div class="cp-stat"><b><?= $R['total'] ?></b><span>Квартир прочитано<?= $R['new'] && $R['new'] < $R['total'] ? ' · новых ' . $R['new'] : '' ?></span></div>
  <div class="cp-stat"><b><?= $R['visible'] ?></b><span>Будут на сайте<?= (int) $f['only_verified'] ? ' (проверенные застройщики)' : '' ?></span></div>
  <div class="cp-stat"><b><?= $m->skipped ?></b><span>Пропущено</span></div>
  <div class="cp-stat"><b><?= $m->other_city ?></b><span><?= (int) ($f['only_ekb'] ?? 1) ? 'Не Екатеринбург — не загружаем' : 'Фильтр по городу выключен' ?></span></div>
</div>
<div class="cp-ov">
<?php if ($m->reasons): arsort($m->reasons); ?>
  <section class="cp-box"><h2 class="cp-sec">Почему пропущены</h2>
    <table class="cp-t"><tbody><?php foreach ($m->reasons as $why => $n): ?><tr><td><?= pn_e($why) ?></td><td class="cp-nw"><b><?= $n ?></b></td></tr><?php endforeach; ?></tbody></table>
  </section>
<?php endif; ?>
<?php if ($m->cities): arsort($m->cities); ?>
  <section class="cp-box"><h2 class="cp-sec">Не Екатеринбург</h2>
    <table class="cp-t"><tbody><?php foreach (array_slice($m->cities, 0, 15, true) as $c => $n): ?><tr><td><?= pn_e($c) ?></td><td class="cp-nw"><b><?= $n ?></b></td></tr><?php endforeach; ?></tbody></table>
    <p class="cp-hint">Город — из выгрузки, а если его нет — по адресу и координатам (дальше 30 км от центра — не Екатеринбург).</p>
  </section>
<?php endif; ?>
<?php if ($m->sheets): ?>
  <section class="cp-box"><h2 class="cp-sec">Колонки таблицы</h2>
    <p class="cp-hint">Листы: <?= pn_e(implode(', ', array_map(fn($s) => $s === '' ? 'CSV' : '«' . $s . '»', $m->sheets))) ?></p>
    <table class="cp-t"><tbody><?php foreach ($m->cols as $k => $h): ?><tr><td><?= pn_e($h) ?></td><td>→ <?= pn_e($colNames[$k] ?? $k) ?></td></tr><?php endforeach; ?></tbody></table>
    <?php $unk = array_values(array_unique($m->unknown)); if ($unk): ?><p class="cp-hint">Не узнаны (не загружаются): <?= pn_e(implode(', ', array_slice($unk, 0, 20))) ?><?= count($unk) > 20 ? '…' : '' ?>. Назовите колонку как в <a href="/admin/feeds/shablon">шаблоне</a>, если она нужна.</p><?php endif; ?>
  </section>
<?php endif; ?>
<?php if ($R['devs']): ?>
  <section class="cp-box"><h2 class="cp-sec">Застройщики</h2>
    <table class="cp-t"><tbody><?php foreach (array_slice($R['devs'], 0, 20, true) as $d => $x): [$cls, $lab] = $devState[$x['state']]; ?>
      <tr><td><?= pn_e($d) ?></td><td class="cp-nw"><?= $x['n'] ?> кв.</td><td><span class="cp-pill<?= $cls ? ' ' . $cls : '' ?>"><?= pn_e($lab) ?></span></td></tr><?php endforeach; ?></tbody></table>
    <?php if ((int) $f['only_verified']): ?><p class="cp-hint">На сайте — только квартиры проверенных застройщиков. Отметка «Проверен» — в разделе <a href="/admin/developers">«Застройщики»</a> (новые появятся там после загрузки).</p><?php endif; ?>
  </section>
<?php endif; ?>
<?php if ($R['total']): ?>
  <section class="cp-box"><h2 class="cp-sec">Что внутри</h2>
    <table class="cp-t"><tbody>
      <tr><td>Новостройки / вторичка</td><td><b><?= $R['market']['new'] ?? 0 ?></b> / <b><?= $R['market']['secondary'] ?? 0 ?></b></td></tr>
      <tr><td>По комнатам</td><td><?= pn_e(implode(' · ', array_map(fn($k, $n) => ($k === 'студии' ? 'студии' : $k . '-комн.') . ' ' . $n, array_keys($R['rooms']), $R['rooms']))) ?></td></tr>
      <tr><td>ЖК</td><td><?= count($R['complexes']) ?><?= $R['no_complex'] ? ' · без ЖК: ' . $R['no_complex'] : '' ?></td></tr>
      <tr><td>С фото / с планировкой</td><td><?= $R['photos'] ?> / <?= $R['plans'] ?></td></tr>
    </tbody></table>
    <?php if ($R['format'] === 'avito' && $R['no_complex']): ?><p class="cp-hint">У новостроек Авито ЖК и застройщик берутся из справочника Авито по NewDevelopmentId; без него квартира загрузится без ЖК.</p><?php endif; ?>
  </section>
<?php endif; ?>
</div>
<?php if ($R['sample']): ?>
<h2 class="cp-sec">Первые квартиры</h2>
<table class="cp-t cp-fc"><thead><tr><th>ID</th><th>ЖК / адрес</th><th>Квартира</th><th>Этаж</th><th>Цена</th><th>Отделка</th><th>Сдача</th></tr></thead><tbody>
<?php foreach ($R['sample'] as $o): ?>
<tr><td data-l="ID"><?= pn_e($o['ext']) ?></td>
  <td data-l="ЖК" class="c-complex"><b><?= pn_e($o['complex'] ?? '') ?></b><?= $o['address'] ? '<br><small class="cp-hint">' . pn_e($o['address']) . '</small>' : '' ?></td>
  <td data-l="Квартира"><?= $o['rooms'] === 0 ? 'студия' : (int) $o['rooms'] . '-комн.' ?>, <?= pn_e(str_replace('.', ',', (string) $o['area'])) ?> м²</td>
  <td data-l="Этаж"><?= (int) $o['floor'] ?><?= $o['floors'] ? ' из ' . (int) $o['floors'] : '' ?></td>
  <td data-l="Цена" class="cp-nw"><b><?= pn_rub((int) $o['price']) ?></b></td>
  <td data-l="Отделка"><?= pn_e($o['finish_label'] ?? ($o['finish'] === 'with' ? 'с отделкой' : 'без отделки')) ?></td>
  <td data-l="Сдача"><?= pn_e($o['house_status']) ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
<div class="cp-row-act cp-after">
  <?php if ($R['total']): ?><form method="post" action="/admin/feeds/<?= (int) $id ?>"><?= csrf_field() ?><input type="hidden" name="do" value="run"><button class="cp-btn red">Загрузить сейчас</button></form><?php endif; ?>
  <a class="cp-btn ghost" href="/admin/feeds/<?= (int) $id ?>">К выгрузке</a>
</div>
