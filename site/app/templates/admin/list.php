<?php /** Список записей раздела. Переменные: $E, $ent, $rows, $q, $pg — страницы (pn_admin_pager) */
$fmt = function (string $col, array $r) use ($ent) {
    $v = $r[$col] ?? '';
    if ($col === 'photo') {
        $ph = json_decode((string) ($r['photos'] ?? '[]'), true)[0] ?? null;
        return $ph ? '<img class="cp-thumb" ' . pn_img_attrs(($ent === 'houses' ? 'houses/' : '') . $ph, '96px') . ' alt="" loading="lazy">' : '<span class="cp-thumb"></span>';
    }
    if ($col === 'complex') return '<b>' . pn_e($r['complex'] ?? $r['address'] ?? '') . '</b>' . (!empty($r['district']) ? '<br><small class="cp-hint">' . pn_e($r['district']) . '</small>' : '');
    if ($col === 'name' || $col === 'line') return '<b>' . pn_e((string) $v) . '</b>';
    if ($col === 'rooms' && $ent === 'apartments') return (int) $v === 0 ? 'студия' : (int) $v . '-комн.';
    if ($col === 'price') return '<b class="cp-nw">' . pn_rub((int) $v) . '</b>';
    if ($col === 'area') return pn_e(str_replace('.', ',', (string) pn_num($v))) . ($v !== '' && $v !== null ? ' м²' : '');
    if ($col === 'published') return $v ? '<span class="cp-pill on">на сайте</span>' : '<span class="cp-pill">скрыт</span>';
    if ($col === 'verified') return $v ? '<span class="cp-pill on">проверен</span>' : '<span class="cp-pill">нет</span>';
    if ($col === 'format') return $v ? pn_e(PN_FEED_FORMAT_NAMES[$v] ?? $v) : (!empty($r['file']) && empty($r['url']) ? '<span class="cp-hint">файл</span>' : '<span class="cp-hint">—</span>');
    if ($col === 'is_demo') return $v ? '<span class="cp-pill demo">демо</span>' : '';
    if ($col === 'last_status') return $v === null || $v === '' ? '<span class="cp-hint">ещё не загружалась</span>' : (!empty($r['stale_at']) ? '<span class="cp-pill">квартиры сняты</span> ' : '') . (str_starts_with((string) $v, 'Ошибка') ? '<span class="cp-pill">ошибка</span> ' : '') . pn_e(mb_strimwidth((string) $v, 0, 140, '…')) . (!empty($r['last_run_at']) ? '<br><small class="cp-hint">' . pn_e(date('d.m.Y H:i', strtotime($r['last_run_at'] . ' UTC'))) . '</small>' : '');
    if ($col === 'site' && $v) return '<a href="' . pn_e(preg_match('~^https?://~', $v) ? $v : 'https://' . $v) . '" target="_blank" rel="noopener">' . pn_e($v) . '</a>';
    return (string) $v === '' ? '<span class="cp-hint">—</span>' : pn_e((string) $v);
}; ?>
<?php if (!empty($E['intro'])): ?><p class="cp-hint cp-intro"><?= pn_e($E['intro']) ?><?php if (!empty($E['intro_link'])): ?> <a href="<?= pn_e($E['intro_link'][0]) ?>"><?= pn_e($E['intro_link'][1]) ?></a><?php endif; ?></p><?php endif; ?>
<form class="cp-bar" method="get">
  <label class="cp-search"><span class="cp-vh">Поиск</span><input name="q" value="<?= pn_e($q) ?>" placeholder="Поиск: название, адрес, район" type="search"></label>
  <button class="cp-btn">Найти</button><?php if ($q !== ''): ?><a class="cp-btn ghost" href="/admin/<?= $ent ?>">Сбросить</a><?php endif; ?>
  <span class="cp-bar-sp"></span>
  <a class="cp-btn red" href="/admin/<?= $ent ?>/new">+ Добавить</a>
</form>
<?php if (!$rows): ?><div class="cp-empty"><p><?= $q !== '' ? 'Ничего не найдено.' : 'Здесь пока пусто.' ?></p><a class="cp-btn red" href="/admin/<?= $ent ?>/new">+ Добавить</a></div><?php else: ?>
<p class="cp-hint cp-count">Всего: <?= (int) ($pg['total'] ?? count($rows)) ?></p>
<table class="cp-t cp-list"><thead><tr><?php foreach ($E['cols'] as $c => $t): ?><th class="c-<?= $c ?>"><?= pn_e($t) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $href = "/admin/$ent/" . (int) $r['id']; ?>
<tr data-href="<?= $href ?>"><?php foreach ($E['cols'] as $c => $t): ?><td class="c-<?= $c ?>"<?= $t !== '' ? ' data-l="' . pn_e($t) . '"' : '' ?>><?= $fmt($c, $r) ?></td><?php endforeach; ?>
<td class="c-go"><a class="cp-btn sm" href="<?= $href ?>">Открыть</a></td></tr>
<?php endforeach; ?></tbody></table>
<?php $base = "/admin/$ent"; if (isset($pg)) include __DIR__ . '/_pager.php'; ?>
<?php endif; ?>
