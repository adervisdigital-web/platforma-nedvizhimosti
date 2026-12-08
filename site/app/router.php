<?php
// Маршруты сайта. Возвращает [код, заголовки, тело]. Пути — от корня сайта.
function pn_html_response(int $code, string $html): array { return [$code, ['Content-Type' => 'text/html; charset=utf-8'], $html]; }

// Подстраница в каркасе page.php. $depth — сколько папок до корня (для <base>).
function pn_subpage(int $code, string $tpl, array $vars, array $seo, array $graph, int $depth, bool $noindex = false): string {
    $s = Repo::settingsAll();
    $cfg = pn_config();
    $base = $depth ? str_repeat('../', $depth) : './';
    $head = seo_meta($seo, $s) . "\n" . '<link rel="stylesheet" href="assets/css/page.css"><link rel="stylesheet" href="assets/css/object.css"><link rel="stylesheet" href="assets/css/catalog.css"><link rel="stylesheet" href="assets/css/services.css">';
    $robots = $cfg['demo'] ? '<meta name="robots" content="noindex">' : ($noindex ? '<meta name="robots" content="noindex, follow">' : '');   // фильтры в адресе — не индексировать
    // раздел для подсветки меню — по первой папке адреса; ЖК и застройщики — это «Квартиры»
    $seg = explode('/', trim((string) ($seo['path'] ?? ''), '/'))[0];
    $cur = ['kvartiry' => 'kvartiry', 'zhk' => 'kvartiry', 'doma' => 'doma', 'remont' => 'remont', 'ipoteka' => 'ipoteka'][$seg] ?? '';
    // данные каркаса: помощник в чате, «перезвоним» (демо или api), телефон — без списков квартир
    $src = pn_source();
    $shell = ['faq' => $src['faq'], 'quick' => $src['quick'], 'settings' => pn_public_settings($s), 'demo' => (bool) $cfg['demo'], 'api' => 'api/',
        'tiles' => $cfg['demo'] ? null : 'tiles/{z}/{x}/{y}.png'];              // плитки карты: рабочий сайт — через наш сервер, витрина — OSM
    return pn_render('page', ['base_tag' => $robots . '<base href="' . $base . '">', 'cur' => $cur, 'shell_json' => pn_data_json($shell),
        'seo_head' => $head, 'jsonld' => seo_jsonld($graph, $s), 'settings' => pn_public_settings($s),
        'content' => pn_render($tpl, $vars + ['settings' => pn_public_settings($s)])]);
}

// Ежемесячный платёж как в калькуляторе прототипа: кредит 80 %, 30 лет.
function pn_annuity(int $price, float $rate): int {
    $L = $price * .8; $m = $rate / 1200;
    if ($m <= 0) return (int) round($L / 360);                                    // без процентов
    return (int) round($L * $m / (1 - pow(1 + $m, -360)));
}

function pn_page_apartment(string $slug): ?string {
    $a = Repo::apartment($slug);
    if (!$a) return null;
    $s = Repo::settingsAll();
    $progs = $s['mortgage_programs'] ?? [];
    $prog = pn_default_prog($a, $s); $rate = pn_prog_terms($prog, $s)['rate'];
    $idx = array_search($a['slug'], array_column(Repo::apartments(), 'slug'), true);
    $title = pn_apt_title($a);
    $where = $a['complex'] ?? $a['address'];
    $seo = ['title' => "$title — купить в Екатеринбурге | Платформа недвижимости",
        'description' => sprintf('%s %s, %s этаж, %s (%s). Цена %s, %s. Проверено Платформой недвижимости, 0 ₽ комиссии.',
            pn_rooms($a['rooms']), pn_area($a['area']), pn_floor_txt($a), $where, $a['district'], pn_rub($a['price']), mb_strtolower($a['house_status'])),
        'path' => "kvartiry/{$a['slug']}/", 'image' => 'assets/img/' . ($a['photos'][0] ?? 'ekb_dusk') . '.jpg', 'type' => 'product'];
    $site = pn_site_url($s);
    $graph = [['@type' => 'Product', 'name' => $title, 'image' => $site . $seo['image'], 'description' => $seo['description'],
        'offers' => ['@type' => 'Offer', 'price' => $a['price'], 'priceCurrency' => 'RUB', 'availability' => 'https://schema.org/InStock', 'url' => $site . $seo['path']]],
        seo_breadcrumbs(array_merge([['Главная', ''], ['Квартиры', 'kvartiry/']],
            $a['complex_slug'] ? [[$where, pn_zhk_path($a['complex_slug'])]] : [], [[$title, $seo['path']]]), $s)];
    return pn_subpage(200, 'apartment', ['a' => $a, 'idx' => $idx === false ? 0 : $idx, 'pay' => pn_mort_pay($a['price'], $prog, $s)['pay'], 'rate' => $rate,
        'mcfg' => pn_mort_cfg($s), 'prog' => $prog, 'rdate' => pn_rates_date_ru($s),
        'progs' => $progs, 'ren' => $s['renovation_prices'] ?? [], 'similar' => pn_similar_apartments($a, 4)],
        $seo, $graph, 2);
}

// Похожие: ближе по комнатам, тот же район, ближе по цене. До трёх штук.
function pn_similar_apartments(array $a, int $n = 3): array {
    $all = array_filter(Repo::apartments(), fn($x) => $x['slug'] !== $a['slug']);
    usort($all, fn($x, $y) => pn_similar_score($a, $x) <=> pn_similar_score($a, $y));
    return array_slice(array_values($all), 0, $n);
}
function pn_similar_score(array $a, array $x): float {
    return abs($a['rooms'] - $x['rooms']) * 2 + ($a['district'] === $x['district'] ? 0 : 1) + abs($a['price'] - $x['price']) / max(1, $a['price']) * 3;
}
function pn_page_house(string $slug): ?string {
    $h = Repo::house($slug);
    if (!$h) return null;
    $s = Repo::settingsAll();
    $name = $h['line'] . ' ' . $h['n'];
    $seo = ['title' => "Проект дома «{$name}» — {$h['n']} м², строительство в рассрочку | Платформа недвижимости",
        'description' => "Каменный дом «{$name}»: {$h['n']} м², {$h['fl']} эт., {$h['rooms']}. {$h['motto']}. Свои бригады, рассрочка 0 % до 5 лет, гарантия 5 лет.",
        'path' => "doma/{$h['slug']}/", 'image' => 'assets/img/houses/' . ($h['ph'][0] ?? '') . '.jpg', 'type' => 'product'];
    $graph = [['@type' => 'Product', 'name' => "Проект дома «{$name}»", 'image' => pn_site_url($s) . $seo['image'], 'description' => $seo['description']],
        seo_breadcrumbs([['Главная', ''], ['Дома', '#houses'], [$name, $seo['path']]], $s)];
    $others = array_values(array_filter(Repo::houses(), fn($x) => $x['slug'] !== $h['slug']));
    return pn_subpage(200, 'house', ['h' => $h, 'others' => $others], $seo, $graph, 2);
}

function pn_sitemap(): string {
    $s = Repo::settingsAll(); $site = pn_site_url($s);
    $urls = [$site];
    foreach (Repo::apartments() as $a) $urls[] = $site . "kvartiry/{$a['slug']}/";
    foreach (Repo::houses() as $h) $urls[] = $site . "doma/{$h['slug']}/";
    foreach (pn_catalog_paths() as $p) $urls[] = $site . $p;
    if ($arts = pn_articles()) { $urls[] = $site . 'stati/'; foreach ($arts as $a) $urls[] = $site . "stati/{$a['slug']}/"; }   // только опубликованные
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
        . implode('', array_map(fn($u) => '<url><loc>' . pn_e($u) . '</loc></url>', $urls)) . "</urlset>\n";
}

function pn_route(string $method, string $path, array $post = [], array $files = []): array {
    try { $r = pn_route_inner($method, $path, $post, $files); }
    catch (PnHttp $e) {
        if ($e->status >= 300 && $e->status < 400) return [$e->status, $e->headers, ''];
        return [$e->status, ['Content-Type' => 'text/plain; charset=utf-8'], $e->getMessage()];
    }
    if (str_starts_with((string) ($r[1]['Content-Type'] ?? ''), 'text/html') && is_string($r[2])) $r[2] = pn_html_versions($r[2]);   // ?v= у стилей и скриптов
    if (pn_site_noindex()) $r[1]['X-Robots-Tag'] = 'noindex, nofollow';            // до запуска — ни одна страница не в поиске
    return $r;
}
// Галочка «Скрыть сайт от поисковиков (до запуска)»: демо-данные на настоящем домене не попадают в Яндекс и Google.
function pn_site_noindex(): bool {
    try { return !empty(Repo::settingsAll()['site_noindex']); } catch (Throwable $e) { return false; }
}
function pn_route_inner(string $method, string $path, array $post, array $files): array {
    $query = (string) (parse_url($path, PHP_URL_QUERY) ?? '');
    $path = '/' . ltrim(rawurldecode(parse_url($path, PHP_URL_PATH) ?: '/'), '/');
    $GLOBALS['PN_PATH'] = $path;                                         // оболочке приложения (appshell.php) — какая вкладка активна
    if ($path === '/admin' || str_starts_with($path, '/admin/')) return pn_admin_route($method, $path, $post, $files);
    if ($path === '/kabinet') return [301, ['Location' => '/kabinet/'], ''];
    if (str_starts_with($path, '/kabinet/')) return pn_cabinet_route($method, $path, $query, $post);   // личный кабинет
    if (str_starts_with($path, '/api/me/')) {
        $GLOBALS['PN_QUERY'] = $query;
        [$code, $body] = pn_api_me(substr($path, 8), $method, $post, isset($_SERVER['HTTP_X_CSRF']) ? (string) $_SERVER['HTTP_X_CSRF'] : null);
        return [$code, ['Content-Type' => 'application/json; charset=utf-8'], $body];
    }
    if ($path === '/.well-known/assetlinks.json') {                    // привязка домена к Android-приложению (TWA); нет настроек — 404
        $j = pn_assetlinks(Repo::settingsAll());
        return $j === null ? [404, ['Content-Type' => 'text/plain; charset=utf-8'], 'Not found'] : [200, ['Content-Type' => 'application/json', 'Cache-Control' => 'max-age=3600'], $j];
    }
    if ($path === '/sw.js')                                               // сервис-воркер PWA: версия кэша — хеш файлов оболочки
        return [200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-cache'], pn_sw_js()];
    if (preg_match('~^/tiles/(\d{1,2})/(\d{1,7})/(\d{1,7})\.png$~', $path, $m))   // плитки карты через наш сервер (app/tiles.php, 152-ФЗ)
        return pn_tile_route((int) $m[1], (int) $m[2], (int) $m[3]);
    if ($path === '/offline.html')                                        // экран «Нет сети» (его кэширует сервис-воркер)
        return [200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-cache', 'X-Robots-Tag' => 'noindex'], pn_offline_html()];
    $demo = pn_config()['demo'];
    if ($path === '/' || $path === '/index.html') return pn_html_response(200, pn_render('layout', pn_page_vars()));
    if ($path === '/robots.txt') {
        $body = $demo || pn_site_noindex() ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nDisallow: /admin/\nDisallow: /api/\nSitemap: " . pn_site_url(Repo::settingsAll()) . "sitemap.xml\n";
        return [200, ['Content-Type' => 'text/plain; charset=utf-8'], $body];
    }
    if ($path === '/sitemap.xml' && !$demo) return [200, ['Content-Type' => 'application/xml; charset=utf-8'], pn_sitemap()];
    if ($path === '/tg/hook/' && $method === 'POST') {                  // вебхук Telegram-бота: вход в кабинет
        [$code, $body] = tg_webhook($post, (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''), pn_now());
        return [$code, ['Content-Type' => 'application/json; charset=utf-8'], $body];
    }
    if (preg_match('~^/podborka/([A-Za-z0-9_-]{16,40})/$~', $path, $m)) return pn_selection_page($m[1]);   // подборка от менеджера (app/selections.php)
    if ($method === 'POST' && preg_match('~^/api/podborka/([A-Za-z0-9_-]{16,40})/like$~', $path, $m)) return pn_selection_like($m[1], $post);
    if (str_starts_with($path, '/api/')) {
        $GLOBALS['PN_QUERY'] = $query;
        [$code, $body] = pn_api(substr($path, 5), $method, $post);
        return [$code, ['Content-Type' => 'application/json; charset=utf-8'], $body];
    }
    if (preg_match('~^/(kvartiry|doma|zhk|zastroyshchiki)(/rayon)?/([a-z0-9-]+)$~', $path) || in_array($path, ['/kvartiry', '/doma', '/remont', '/ipoteka', '/rieltoram', '/zastroyshchikam'], true)) return [301, ['Location' => "$path/"], ''];
    if ($path === '/stati') return [301, ['Location' => '/stati/'], ''];
    if ($path === '/stati/' && ($h = pn_page_articles()) !== null) return pn_html_response(200, $h);   // статьи (app/articles.php)
    if (preg_match('~^/stati/([a-z0-9-]+)/$~', $path, $m) && ($h = pn_page_article($m[1])) !== null) return pn_html_response(200, $h);
    if ($path === '/doma/') return pn_html_response(200, pn_page_houses());
    if ($path === '/remont/') return pn_html_response(200, pn_page_remont());
    if ($path === '/ipoteka/') return pn_html_response(200, pn_page_ipoteka());
    if ($path === '/rieltoram/') return pn_html_response(200, pn_page_realtors());
    if ($path === '/zastroyshchikam/') return pn_html_response(200, pn_page_developers_b2b());
    if (preg_match('~(?:^|&)part=(?:cards|map)(?:&|$)~', $query) && preg_match('~^/((?:kvartiry/(?:rayon/[a-z0-9-]+/|[a-z0-9-]+/)?|zastroyshchiki/[a-z0-9-]+/|zhk/[a-z0-9-]+/))$~', $path, $m)
        && ($r = pn_catalog_part($m[1], $query)) !== null) return $r;
    if (preg_match('~^/(kvartiry/(?:rayon/[a-z0-9-]+/|[a-z0-9-]+/)?|zastroyshchiki/[a-z0-9-]+/)$~', $path, $m) && ($h = pn_page_catalog($m[1], $query)) !== null) return pn_html_response(200, $h);
    if (preg_match('~^/zhk/([a-z0-9-]+)/$~', $path, $m) && ($h = pn_page_zhk($m[1], $query)) !== null) return pn_html_response(200, $h);
    if (preg_match('~^/kvartiry/([a-z0-9-]+)/$~', $path, $m) && ($h = pn_page_apartment($m[1])) !== null) return pn_html_response(200, $h);
    if (preg_match('~^/doma/([a-z0-9-]+)/$~', $path, $m) && ($h = pn_page_house($m[1])) !== null) return pn_html_response(200, $h);
    if ($path === '/soglasie/' || $path === '/soglasie')                     // согласие на обработку ПДн — отдельный документ (152-ФЗ)
        return pn_html_response(200, pn_subpage(200, 'soglasie', [], ['title' => 'Согласие на обработку персональных данных | Платформа недвижимости',
            'description' => 'Согласие на обработку персональных данных «Платформы недвижимости».', 'path' => 'soglasie/'], [], 1));
    if ($path === '/privacy/' || $path === '/privacy')
        return pn_html_response(200, pn_subpage(200, 'privacy', [], ['title' => 'Политика обработки персональных данных | Платформа недвижимости',
            'description' => 'Политика обработки персональных данных «Платформы недвижимости».', 'path' => 'privacy/'], [], 1));
    $depth = max(0, substr_count(trim($path, '/'), '/') + (str_ends_with($path, '/') ? 1 : 0));
    return pn_html_response(404, pn_subpage(404, '404', [], ['title' => 'Страница не найдена | Платформа недвижимости', 'description' => 'Такой страницы нет.',
        'path' => ''], [], $depth));
}
