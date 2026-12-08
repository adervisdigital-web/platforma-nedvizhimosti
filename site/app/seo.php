<?php
// SEO: мета-теги, Open Graph, JSON-LD, форматирование чисел для заголовков.
function pn_e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// Абсолютный адрес сайта: из конфига или https://<домен из настроек>/ (кириллический домен — в punycode).
function pn_site_url(array $settings = []): string {
    $b = pn_config()['base_url'];
    if ($b) return rtrim($b, '/') . '/';
    return 'https://' . (pn_domain($settings) ?: 'p.forma196.ru') . '/';
}

// Домен из настройки «Домен». Кириллицу (платформа.com, …рф) можно вписать как есть или в punycode, с https:// и слешем.
// Для адресов (ссылки, sitemap, вебхук Telegram, push, почта, сравнение с Host) — ASCII; людям (подвал, политика) — pn_domain_label.
function pn_domain(array $settings): string {
    $d = mb_strtolower(trim((string) ($settings['domain'] ?? '')), 'UTF-8');
    $d = (string) preg_replace(['~^[a-z][a-z0-9+.-]*://~', '~[/?#].*$~s', '~\.$~'], '', $d);
    $a = pn_idn_ascii($d);
    return preg_match('~^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$~', $a) ? $a : '';
}
function pn_domain_label(array $settings): string { return pn_idn_unicode(pn_domain($settings)); }

// IDN без расширения intl (на хостинге его может не быть): метка с не-ASCII символами → «xn--» + punycode (RFC 3492).
function pn_idn_ascii(string $host): string {
    $host = mb_strtolower($host, 'UTF-8');
    if (!preg_match('~[^\x00-\x7f]~', $host)) return $host;
    if (function_exists('idn_to_ascii')) { $a = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46); if (is_string($a) && $a !== '') return $a; }
    return implode('.', array_map(fn($l) => preg_match('~[^\x00-\x7f]~', $l) ? 'xn--' . pn_punycode_encode($l) : $l, explode('.', $host)));
}
function pn_idn_unicode(string $host): string {
    return implode('.', array_map(function ($l) {
        if (!str_starts_with($l, 'xn--')) return $l;
        $u = pn_punycode_decode(substr($l, 4));
        return $u !== null && $u !== '' && pn_idn_ascii($u) === $l ? $u : $l;              // битый punycode — как есть
    }, explode('.', $host)));
}
function pn_puny_adapt(int $delta, int $num, bool $first): int {
    $delta = intdiv($delta, $first ? 700 : 2);
    $delta += intdiv($delta, $num);
    for ($k = 0; $delta > 455; $k += 36) $delta = intdiv($delta, 35);
    return $k + intdiv(36 * $delta, $delta + 38);
}
function pn_punycode_encode(string $s): string {
    $cp = array_map('mb_ord', mb_str_split($s, 1, 'UTF-8'));
    $out = implode('', array_map('chr', array_filter($cp, fn($c) => $c < 128)));
    $b = $h = strlen($out);
    if ($b) $out .= '-';
    $digit = fn(int $d) => chr($d < 26 ? $d + 97 : $d + 22);                         // 0–25 → a–z, 26–35 → 0–9
    for ($n = 128, $delta = 0, $bias = 72; $h < count($cp); $delta++, $n++) {
        $m = min(array_filter($cp, fn($c) => $c >= $n));
        $delta += ($m - $n) * ($h + 1); $n = $m;
        foreach ($cp as $c) {
            if ($c < $n) $delta++;
            if ($c !== $n) continue;
            for ($q = $delta, $k = 36; ; $k += 36) {
                $t = $k <= $bias ? 1 : ($k >= $bias + 26 ? 26 : $k - $bias);
                if ($q < $t) break;
                $out .= $digit($t + ($q - $t) % (36 - $t));
                $q = intdiv($q - $t, 36 - $t);
            }
            $out .= $digit($q);
            $bias = pn_puny_adapt($delta, $h + 1, $h === $b); $delta = 0; $h++;
        }
    }
    return $out;
}
function pn_punycode_decode(string $s): ?string {
    if ($s === '' || strlen($s) > 63 || preg_match('~[^a-z0-9-]~i', $s)) return null;
    $p = strrpos($s, '-');
    $out = $p === false ? [] : array_map('ord', str_split(substr($s, 0, $p)));
    $s = $p === false ? $s : substr($s, $p + 1);
    for ($n = 128, $i = 0, $bias = 72, $pos = 0, $len = strlen($s); $pos < $len; $i++) {
        for ($old = $i, $w = 1, $k = 36; ; $k += 36) {
            if ($pos >= $len) return null;
            $c = ord($s[$pos++]);
            $d = $c <= 57 ? $c - 22 : ($c <= 90 ? $c - 65 : $c - 97);
            if ($d < 0 || $d > 35) return null;
            $i += $d * $w;
            $t = $k <= $bias ? 1 : ($k >= $bias + 26 ? 26 : $k - $bias);
            if ($d < $t) break;
            $w *= 36 - $t;
        }
        $cnt = count($out) + 1;
        $bias = pn_puny_adapt($i - $old, $cnt, $old === 0);
        $n += intdiv($i, $cnt); $i %= $cnt;
        if ($n > 0x10FFFF) return null;
        array_splice($out, $i, 0, [$n]);
    }
    return implode('', array_map(fn($c) => mb_chr($c, 'UTF-8'), $out));
}
// Этаж для показа: «7/12» (или «7 из 12» с $sep = ' из '); этажность дома неизвестна (0, бывает в фидах) — просто «7».
function pn_floor_txt(array $a, string $sep = '/'): string { $n = (int) ($a['floors'] ?? 0); return (int) $a['floor'] . ($n > 0 ? $sep . $n : ''); }
function pn_area(float|int $v): string { return str_replace('.', ',', (string) pn_num($v)) . ' м²'; }
function pn_rub(int $v): string { return number_format($v, 0, ',', ' ') . ' ₽'; }
function pn_rooms(int $r): string { return $r ? "$r-комн. квартира" : 'Студия'; }
function pn_apt_title(array $a): string {
    return pn_rooms($a['rooms']) . ' · ' . pn_area($a['area']) . ' · ' . ($a['complex'] ?? $a['address']);
}

// Заголовок для поиска: Яндекс и Google показывают ~60–70 символов — длинный заголовок сокращает бренд в конце до «| Платформа».
function seo_title(string $t): string {
    $tail = ' | Платформа недвижимости';
    return mb_strlen($t) > 70 && str_ends_with($t, $tail) ? mb_substr($t, 0, -mb_strlen($tail)) . ' | Платформа' : $t;
}

// $p: title, description, path (от корня, без /), image (путь от корня), type
function seo_meta(array $p, array $settings): string {
    $site = pn_site_url($settings);
    $url = $site . ($p['path'] ?? '');
    $img = isset($p['image']) ? $site . $p['image'] : $site . 'assets/img/ekb_dusk.jpg';
    $p['title'] = seo_title((string) $p['title']);
    return '<title>' . pn_e($p['title']) . "</title>\n"
        . '<meta name="description" content="' . pn_e($p['description']) . "\">\n"
        . '<meta name="theme-color" content="#F4F2EE">' . "\n"
        . '<link rel="canonical" href="' . pn_e($url) . "\">\n"
        . '<meta property="og:type" content="' . pn_e($p['type'] ?? 'website') . '"><meta property="og:title" content="' . pn_e($p['title']) . "\">\n"
        . '<meta property="og:description" content="' . pn_e($p['description']) . '"><meta property="og:url" content="' . pn_e($url) . '"><meta property="og:image" content="' . pn_e($img) . '">'
        . "\n" . '<meta property="og:site_name" content="Платформа недвижимости"><meta property="og:locale" content="ru_RU"><meta name="twitter:card" content="summary_large_image">';
}

function seo_org(array $settings): array {
    $o = ['@type' => 'RealEstateAgent', 'name' => 'Платформа недвижимости', 'telephone' => $settings['phone'] ?? '', 'areaServed' => 'Екатеринбург',
        'url' => pn_site_url($settings)];
    $adr = trim((string) ($settings['address'] ?? ''));
    if ($adr !== '') $o['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $adr, 'addressLocality' => 'Екатеринбург', 'addressCountry' => 'RU'];
    $tg = pn_tg_url($settings); $max = trim((string) ($settings['max'] ?? ''));
    $same = array_values(array_filter([$tg, preg_match('~^https?://~i', $max) ? $max : '']));
    if ($same) $o['sameAs'] = $same;
    return $o;
}
// $graph: список объектов schema.org (без @context). Организация добавляется всегда.
function seo_jsonld(array $graph, array $settings): string {
    $data = ['@context' => 'https://schema.org', '@graph' => array_merge([seo_org($settings)], $graph)];
    return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
}
function seo_breadcrumbs(array $items, array $settings): array {
    $site = pn_site_url($settings);
    return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn($k, $it) => ['@type' => 'ListItem', 'position' => $k + 1, 'name' => $it[0],
        'item' => $site . $it[1]], array_keys($items), $items)];
}
function seo_main(array $settings): array {
    return ['title' => 'Платформа недвижимости — квартиры, дома и ремонт в Екатеринбурге',
        'description' => 'Квартиры от проверенных застройщиков Екатеринбурга без комиссии, свой ремонт с бесплатным замером и каменные дома в рассрочку до 5 лет.',
        'path' => '', 'type' => 'website', 'image' => 'assets/img/og-main.jpg'];
}
