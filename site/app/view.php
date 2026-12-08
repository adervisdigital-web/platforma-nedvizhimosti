<?php
// Отрисовка шаблонов app/templates/<name>.php. Переменные шаблону — массивом.
function pn_render(string $tpl, array $vars = []): string {
    $__file = __DIR__ . '/templates/' . $tpl . '.php';
    if (!is_file($__file)) throw new RuntimeException("нет шаблона $tpl");
    extract($vars, EXTR_SKIP);
    ob_start();
    include $__file;
    return ob_get_clean();
}
// Порядок кусков главной страницы — как в прототипе (templates/order.json пишет split_proto.py).
function pn_page_order(): array {
    return json_decode(file_get_contents(__DIR__ . '/templates/order.json'), true, 8, JSON_THROW_ON_ERROR);
}
// Переменные главной страницы: порядок кусков, SEO и встроенные данные (читает assets/js/data.js).
function pn_page_vars(array $extra = [], ?array $src = null): array {
    $cfg = pn_config();
    $src ??= pn_source();
    return $extra + ['base_tag' => $cfg['demo'] ? '<meta name="robots" content="noindex">' : '', 'order' => pn_page_order(), 'demo' => $cfg['demo'],
        'seo_head' => seo_meta(seo_main($src['settings']), $src['settings']), 'jsonld' => seo_jsonld([], $src['settings']),
        'data_json' => pn_data_json(pn_page_data($src, $cfg))];
}

// Настройки сайта для общих кусков (шапка, подвал, чат): один запрос на страницу; без базы — пусто.
// Номер счётчика Яндекс Метрики из настроек (только цифры) или '' — Метрика выключена. Читается заново (не кэш): отметка в админке —
// сразу на страницах и в CSP. Используют head.php (metrika.js) и pn_security_headers (mc.yandex.ru в script-src).
function pn_metrika_id(): string {
    try { $v = (string) (Repo::settingsAll()['metrika_id'] ?? ''); } catch (Throwable $e) { return ''; }
    return preg_match('~^\d{4,12}$~', $v) ? $v : '';
}
// Задать номер счётчика с сервера (php app/cli.php metrika:set <номер>; пусто — выключить), с той же проверкой, что в админке, и записью
// в журнал действий. '' — сохранено, иначе — текст ошибки.
function pn_metrika_set(string $v): string {
    $v = (string) preg_replace('~\s+~u', '', $v);
    if ($v !== '' && !preg_match('~^\d{4,12}$~', $v)) return 'Номер счётчика — только цифры, например 98765432';
    pn_setting_set('metrika_id', $v);
    audit('metrika', 'settings', null, ['metrika_id' => $v]);
    return '';
}
// Метатеги подтверждения сайта для Яндекс Вебмастера и Google Search Console (настройки «Поисковики»). Только безопасные символы кода.
function pn_webmaster_meta(): string {
    try { $s = Repo::settingsAll(); } catch (Throwable $e) { return ''; }
    $out = '';
    foreach (['yandex_verification' => 'yandex-verification', 'google_verification' => 'google-site-verification'] as $k => $name)
        if (preg_match('~^[A-Za-z0-9_-]{6,100}$~', $v = (string) ($s[$k] ?? ''))) $out .= '<meta name="' . $name . '" content="' . $v . '">';
    return $out;
}
// Код подтверждения из того, что вставили: сам код или весь метатег (берём content). null — не похоже на код. Админка и cli webmaster:set.
function pn_verification_norm(string $v): ?string {
    $v = trim($v);
    if (preg_match('~content\s*=\s*["\']([^"\']*)["\']~i', $v, $m)) $v = trim($m[1]);
    return $v === '' || preg_match('~^[A-Za-z0-9_-]{6,100}$~', $v) ? $v : null;
}
const PN_VERIFICATION_BAD = 'Код подтверждения — латиница, цифры, «-» и «_»: скопируйте его из content="…"';
// Задать код с сервера (php app/cli.php webmaster:set yandex|google <код или метатег>), с записью в журнал. '' — сохранено, иначе — ошибка.
function pn_verification_set(string $engine, string $v): string {
    $key = ['yandex' => 'yandex_verification', 'google' => 'google_verification'][$engine] ?? null;
    if ($key === null) return 'Поисковик: yandex или google';
    $code = pn_verification_norm($v);
    if ($code === null) return PN_VERIFICATION_BAD;
    pn_setting_set($key, $code);
    audit('verification', 'settings', null, [$key => $code]);
    return '';
}
function pn_site_settings(): array {
    static $s = null;
    if ($s === null) { try { $s = Repo::settingsAll(); } catch (Throwable $e) { $s = []; } }
    return $s;
}
// Ссылка на Telegram из настройки «telegram»: ник (с @ или без) или полная ссылка.
function pn_tg_url(array $s): string {
    $v = trim((string) ($s['telegram'] ?? ''));
    if ($v === '') return '';
    if (preg_match('~^https?://~i', $v)) return $v;
    return 'https://t.me/' . rawurlencode(ltrim($v, '@'));
}
// Кнопка мессенджера: есть ссылка — открывает его; есть только название (MAX) — подсказка, как найти; нет ничего — чат на сайте.
function pn_msgr_link(string $kind, string $cls = '', ?array $s = null): string {
    $s ??= pn_site_settings(); $c = $cls !== '' ? ' class="' . pn_e($cls) . '"' : '';
    if ($kind === 'tg') {
        $u = pn_tg_url($s);
        return $u !== '' ? '<a' . $c . ' href="' . pn_e($u) . '" target="_blank" rel="noopener">Telegram</a>' : '<a' . $c . ' href="#" data-soon="Telegram">Telegram</a>';
    }
    $v = trim((string) ($s['max'] ?? ''));
    if (preg_match('~^https?://~i', $v)) return '<a' . $c . ' href="' . pn_e($v) . '" target="_blank" rel="noopener">MAX</a>';
    return '<a' . $c . ' href="#" data-soon="MAX"' . ($v !== '' ? ' data-find="' . pn_e($v) . '"' : '') . '>MAX</a>';
}

// Оператор ПДн и реквизиты (подвал, политика). Пусто в настройках — значения, которые дал заказчик.
function pn_operator(array $s): array {
    $v = fn(string $k, string $def) => trim((string) ($s[$k] ?? '')) ?: $def;
    $adr = trim((string) ($s['address'] ?? ''));
    return ['name' => $v('legal_full', 'ИП Сафоев Шерзод Рустамович'), 'inn' => $v('inn', '661709849922'), 'ogrnip' => $v('ogrnip', '326965800115079'),
        'address' => 'г. Екатеринбург' . ($adr !== '' ? ', ' . $adr : ''),
        'phone' => $v('phone', '+7 965 500-29-18'), 'phone_tel' => $v('phone_tel', '+79655002918'), 'domain' => pn_domain_label($s)];   // домен — по-русски (платформа.com), не punycode
}
