<?php
// Режим приложения (PWA, Android TWA, iOS): верхняя панель и нижние вкладки, как в нативном приложении.
// Разметка есть на всех страницах (главная, подстраницы, кабинет), видна только при html.pn-app — класс ставит
// assets/js/appmode.js в <head>, если страница открыта в приложении. В витрине (demo) оболочки нет.
// Состав вкладок: до входа — Главная · Каталог · Избранное · Ипотека · Войти; после — Главная · Каталог · Избранное ·
// Сделка (нет сделки — Записи) · Профиль. Спецификация: docs/superpowers/specs/2026-12-02-app-mode-design.md.

const PN_APP_CAT = ['/kvartiry/', '/zhk/', '/doma/', '/zastroyshchiki/'];   // экраны вкладки «Каталог»

function pn_app_tab_key(string $path): string {
    foreach (PN_APP_CAT as $p) if (str_starts_with($path, $p)) return 'cat';
    return match (true) {
        $path === '/kabinet/' => 'home',
        str_starts_with($path, '/kabinet/izbrannoe/') => 'fav',
        str_starts_with($path, '/ipoteka/') => 'ipo',
        str_starts_with($path, '/kabinet/vhod/') => 'in',
        str_starts_with($path, '/kabinet/sdelka/') => 'deal',
        str_starts_with($path, '/kabinet/zapisi/') => 'zap',
        str_starts_with($path, '/kabinet/profil/'), str_starts_with($path, '/kabinet/uvedomleniya/') => 'prof',
        default => '',
    };
}

// Клиент по cookie входа (гость без метки pn_in в базу не ходит); на запрос — один раз (оболочка приложения и меню сайта).
function pn_app_ctx(): array {
    static $memo = [];
    $sid = (string) ($_COOKIE[ClientAuth::COOKIE] ?? '') . '|' . ($_COOKIE[ClientAuth::MARK] ?? '') . '|' . ($GLOBALS['PN_NOW'] ?? '');
    if (isset($memo[$sid])) return $memo[$sid];
    $c = ($_COOKIE[ClientAuth::MARK] ?? '') === '1' ? ClientAuth::current() : null;
    return $memo[$sid] = ['client' => $c, 'deals' => $c ? count(deals_for_client((int) $c['id'])) : 0, 'unread' => $c ? notify_unread((int) $c['id']) : 0,
        'chat' => $c ? chat_unread_client((int) $c['id']) : 0];                    // новые ответы менеджера — число на кнопке «Чат»
}

/** @return list<array{key:string,href:string,label:string,icon:string,on:bool}> ровно 5 вкладок */
function pn_app_tabs(string $path, ?array $client, bool $hasDeal): array {
    $t = [['home', '/kabinet/', 'Главная', 'pa-home'], ['cat', '/kvartiry/', 'Каталог', 'pa-cat'], ['fav', '/kabinet/izbrannoe/', 'Избранное', 'pa-fav']];
    if ($client) array_push($t, $hasDeal ? ['deal', '/kabinet/sdelka/', 'Сделка', 'pa-deal'] : ['zap', '/kabinet/zapisi/', 'Записи', 'pa-zap'], ['prof', '/kabinet/profil/', 'Профиль', 'pa-user']);
    else array_push($t, ['ipo', '/ipoteka/', 'Ипотека', 'pa-pct'], ['in', '/kabinet/vhod/', 'Войти', 'pa-in']);
    $on = pn_app_tab_key($path);
    return array_map(fn($x) => ['key' => $x[0], 'href' => $x[1], 'label' => $x[2], 'icon' => $x[3], 'on' => $x[0] === $on], $t);
}

// Корневой экран вкладки: без «‹», с колокольчиком. /kvartiry/ — корень, /kvartiry/<квартира>/ — вложенный.
function pn_app_is_root(string $path, array $tabs): bool { return in_array($path, array_column($tabs, 'href'), true); }

// Заголовок панели — заголовок экрана приложения (.pa-lt, каталог: «Каталог», «Новостройки») или текст первого <h1> страницы.
function pn_app_title_from(string $html, string $fallback): string {
    if (!preg_match('~<p class="pa-lt[^"]*">(.*?)</p>~s', $html, $m) && !preg_match('~<h1[^>]*>(.*?)</h1>~s', $html, $m)) return $fallback;
    $t = trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    return $t !== '' ? $t : $fallback;
}

// ♡ проекта дома на панели: адрес проекта (pn_hfav, shell.js).
function pn_app_hfav(string $path): ?string {
    return preg_match('~^/doma/([a-z0-9-]{1,60})/$~', $path, $m) ? $m[1] : null;
}
// ♡ на панели — на странице квартиры (номер — тот же, что у карточек каталога и в pn_fav).
function pn_app_fav_id(string $path): ?int {
    if (!preg_match('~^/kvartiry/([a-z0-9-]+)/$~', $path, $m)) return null;
    $id = pn_apt_gid($m[1]);
    return $id > 0 ? $id : null;
}

/**
 * HTML оболочки. $ctx: ['client' => ?array, 'deals' => int, 'unread' => int]; null — по cookie входа
 * (гость без метки pn_in в базу не ходит).
 */
function pn_app_chrome(string $path, string $title, ?int $favId = null, ?array $ctx = null): string {
    if (pn_config()['demo']) return '';
    $ctx ??= pn_app_ctx();
    $client = $ctx['client'] ?? null; $deals = (int) ($ctx['deals'] ?? 0);
    $tabs = pn_app_tabs($path, $client, $deals > 0);
    $root = pn_app_is_root($path, $tabs) || ($deals === 1 && preg_match('~^/kabinet/sdelka/\d+/$~', $path));   // одна сделка — вкладка открывает её сразу
    $home = '/kabinet/';
    foreach ($tabs as $t) if ($t['on']) $home = $t['href'];
    $share = !$root && ($favId !== null || preg_match('~^/(doma|zhk)/[a-z0-9-]+/$~', $path));   // «Поделиться» — на квартире, доме, ЖК (обработчик [data-share] в page.js)
    return pn_render('appbar', ['tabs' => $tabs, 'root' => $root, 'home' => $home, 'title' => $title, 'favId' => $root ? null : $favId,
        'hfav' => $root ? null : pn_app_hfav($path),
        'share' => $share, 'bell' => $root && $client, 'unread' => (int) ($ctx['unread'] ?? 0),
        'chatN' => $client ? (int) ($ctx['chat'] ?? chat_unread_client((int) $client['id'])) : 0,   // «Чат» рядом с колокольчиком (план улучшений, 05.12)
        'rel' => !str_starts_with($path, '/kabinet/'), 'guest' => !$client,   // на сайте ссылки относительные (от <base>, как весь сайт), в кабинете — от корня
        'logo' => $path === '/kabinet/']);                                    // «Главная» приложения: логотип вместо «‹» (и «Войти» у гостя)
}

// ---- Меню сайта на телефоне в браузере: те же вкладки и вид, что в приложении; одно на главной, страницах сайта и в кабинете.
// Отличия от приложения: «Главная» — главная сайта, у клиента пятая вкладка «Кабинет» (главная кабинета; профиль — оттуда).
// «Дома», «Ремонт» — в меню-гамбургере, чат — круглой кнопкой над меню. В приложении меню скрыто (там вкладки #pa).
function pn_web_tab_key(string $path, bool $client): string {
    if ($path === '/') return 'home';
    $k = pn_app_tab_key($path);
    if ($k === 'home') return $client ? 'cab' : 'in';                   // /kabinet/: гостю — вход и поиск, клиенту — его кабинет
    if ($k === 'prof') return 'cab';
    return $k;
}
/** @return list<array{key:string,href:string,label:string,icon:string,on:bool}> ровно 5 вкладок */
function pn_web_tabs(string $path, ?array $client, bool $hasDeal): array {
    $t = [['home', '/', 'Главная', 'pa-home'], ['cat', '/kvartiry/', 'Каталог', 'pa-cat'], ['fav', '/kabinet/izbrannoe/', 'Избранное', 'pa-fav']];
    if ($client) array_push($t, $hasDeal ? ['deal', '/kabinet/sdelka/', 'Сделка', 'pa-deal'] : ['zap', '/kabinet/zapisi/', 'Записи', 'pa-zap'], ['cab', '/kabinet/', 'Кабинет', 'pa-user']);
    else array_push($t, ['ipo', '/ipoteka/', 'Ипотека', 'pa-pct'], ['in', '/kabinet/vhod/', 'Войти', 'pa-in']);
    $on = pn_web_tab_key($path, (bool) $client);
    if ($client && $on === 'zap' && $hasDeal) $on = 'cab';                // записи при сделке — внутри кабинета
    return array_map(fn($x) => ['key' => $x[0], 'href' => $x[1], 'label' => $x[2], 'icon' => $x[3], 'on' => $x[0] === $on], $t);
}
// HTML меню. Витрина (demo) — прежнее меню сайта (там нет кабинета и оболочки с иконками).
function pn_web_tabbar(string $path, ?array $ctx = null): string {
    if (pn_config()['demo']) return '';
    $ctx ??= pn_app_ctx();
    return pn_render('webtabs', ['tabs' => pn_web_tabs($path, $ctx['client'] ?? null, (int) ($ctx['deals'] ?? 0) > 0), 'rel' => !str_starts_with($path, '/kabinet/')]);
}

