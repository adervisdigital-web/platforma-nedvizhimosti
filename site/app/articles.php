<?php
// Статьи для поиска (05.12, «что улучшить на сайте» №4): /stati/ — список, /stati/<slug>/ — статья. Ведутся в админке («Статьи», сущность
// articles в crud.php). Пять черновиков (миграция 024) скрыты, пока заказчик не проверит факты. Нет опубликованных — /stati/ отдаёт 404,
// ссылки «Статьи» в подвале нет. Разметка текста — pn_article_html(): «## » — подзаголовок, «- » / «1. » — списки, **жирный**,
// [текст](/путь/) — своя ссылка (относительная, через <base>), [текст](https://…) — внешняя; остальное экранируется.

function pn_articles(bool $published = true): array {
    try { return pn_db()->query('select * from articles' . ($published ? ' where published = 1' : '') . ' order by sort, id')->fetchAll(); }
    catch (Throwable $e) { return []; }                                         // до миграции 024
}
function pn_articles_published(): int { return count(pn_articles()); }

function pn_article_inline(string $t): string {
    $t = pn_e($t);
    $t = (string) preg_replace('~\*\*(.+?)\*\*~u', '<b>$1</b>', $t);
    return (string) preg_replace_callback('~\[([^\]]+)\]\(([^)\s]+)\)~u', function ($m) {
        $u = html_entity_decode($m[2], ENT_QUOTES);
        // своя — только путь без «:» и «\»: относительная ссылка «javascript:…» или «\\host» стала бы чужим адресом
        if (preg_match('@^/(?!/)[\p{L}\p{N}._~%/?#=&+-]*$@u', $u)) return '<a href="' . pn_e(substr($u, 1)) . '">' . $m[1] . '</a>';
        if (preg_match('~^https://[^\s"<>]+$~u', $u)) return '<a href="' . pn_e($u) . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
        return $m[1];                                                           // javascript:, data: и прочее — просто текст
    }, $t);
}
function pn_article_html(string $body): string {
    $out = '';
    foreach (preg_split('~\R\s*\R~u', trim(str_replace("\r", '', $body))) ?: [] as $block) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
        if (!$lines) continue;
        if (count($lines) === 1 && str_starts_with($lines[0], '## ')) { $out .= '<h2>' . pn_article_inline(substr($lines[0], 3)) . '</h2>'; continue; }
        if (!array_filter($lines, fn($l) => !str_starts_with($l, '- '))) { $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . pn_article_inline(substr($l, 2)) . '</li>', $lines)) . '</ul>'; continue; }
        if (!array_filter($lines, fn($l) => !preg_match('~^\d+\.\s~', $l))) { $out .= '<ol>' . implode('', array_map(fn($l) => '<li>' . pn_article_inline((string) preg_replace('~^\d+\.\s+~', '', $l)) . '</li>', $lines)) . '</ol>'; continue; }
        $out .= '<p>' . implode('<br>', array_map('pn_article_inline', $lines)) . '</p>';
    }
    return $out;
}

function pn_page_articles(): ?string {
    $list = pn_articles();
    if (!$list) return null;
    $s = Repo::settingsAll();
    $crumbs = [['Главная', ''], ['Статьи', 'stati/']];
    $seo = ['title' => 'Статьи о покупке квартиры, ипотеке и ремонте | Платформа недвижимости',
        'description' => 'Как проверить застройщика, оформить семейную ипотеку, выбрать между новостройкой и вторичкой и сделать ремонт — простым языком.', 'path' => 'stati/'];
    return pn_subpage(200, 'stati', ['list' => $list, 'crumbs' => $crumbs], $seo, [seo_breadcrumbs($crumbs, $s)], 1);
}
function pn_page_article(string $slug): ?string {
    $st = pn_db()->prepare('select * from articles where slug = ? and published = 1'); $st->execute([$slug]);
    $a = $st->fetch(); $st->closeCursor();
    if (!$a) return null;
    $s = Repo::settingsAll(); $site = pn_site_url($s);
    $crumbs = [['Главная', ''], ['Статьи', 'stati/'], [$a['title'], "stati/{$a['slug']}/"]];
    $seo = ['title' => $a['title'] . ' | Платформа недвижимости', 'description' => mb_substr(trim((string) $a['lead']), 0, 200), 'path' => "stati/{$a['slug']}/"]
        + ($a['cover'] ? ['image' => 'assets/img/' . $a['cover'] . '.jpg'] : []);
    $graph = [seo_breadcrumbs($crumbs, $s), ['@type' => 'Article', 'headline' => $a['title'], 'description' => (string) $a['lead'], 'mainEntityOfPage' => $site . "stati/{$a['slug']}/",
        'datePublished' => substr((string) $a['created_at'], 0, 10), 'dateModified' => substr((string) $a['updated_at'], 0, 10),
        'author' => ['@type' => 'Organization', 'name' => 'Платформа недвижимости'], 'publisher' => ['@type' => 'Organization', 'name' => 'Платформа недвижимости']]];
    $others = array_values(array_filter(pn_articles(), fn($x) => $x['slug'] !== $a['slug']));
    return pn_subpage(200, 'statya', ['a' => $a, 'html' => pn_article_html((string) $a['body']), 'others' => array_slice($others, 0, 3), 'crumbs' => $crumbs], $seo, $graph, 2);
}
