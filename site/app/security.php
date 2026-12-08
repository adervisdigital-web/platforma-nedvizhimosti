<?php
// Заголовки безопасности для всех ответов и правила паролей.

// $path — путь запроса; $https — запрос пришёл по HTTPS. Возвращает [заголовок => значение].
// Запрос по HTTPS — напрямую или через прокси хостинга (Reg.ru: снаружи HTTPS, к PHP — с X-Forwarded-Proto).
function pn_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
function pn_security_headers(string $path, bool $https): array {
    $h = [
        'X-Content-Type-Options' => 'nosniff',                                   // браузер не угадывает тип файла (картинка не станет скриптом)
        'Referrer-Policy' => 'strict-origin-when-cross-origin',                   // на чужие сайты уходит только домен, без адреса страницы
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'X-Frame-Options' => 'SAMEORIGIN',                                        // чужой сайт не встроит наш в рамку (кликджекинг)
    ];
    if ($https) $h['Strict-Transport-Security'] = 'max-age=31536000';             // после первого визита — только HTTPS
    $private = $path === '/admin' || str_starts_with($path, '/admin/')                // админка, личный кабинет и его API:
        || $path === '/kabinet' || str_starts_with($path, '/kabinet/') || str_starts_with($path, '/api/me/');   // строгая CSP, без кэша, не индексировать
    if ($private) {
        $h['X-Frame-Options'] = 'DENY';
        $h['Content-Security-Policy'] = "default-src 'self'; script-src 'self' 'inline-speculation-rules' " . pn_csp_hashes(['spec']) . "; style-src 'self' 'unsafe-inline'; "
            . "font-src 'self'; img-src 'self' data: blob:; connect-src 'self'; manifest-src 'self'; worker-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'";
        $h['Cache-Control'] = 'no-store';                                         // страницы с заявками и телефонами не остаются в кэше
        $h['X-Robots-Tag'] = 'noindex, nofollow';
    } else {
        // скрипты — только свои файлы и три известных встроенных (по хешу: заставка, «Нет сети», правила предзагрузки); 'inline-speculation-rules' — предзагрузка экранов в приложении.
        // Внедрённый <script> или onerror= (если XSS всё же найдётся) не выполнится. Метрика/чужие скрипты — добавить сюда их адрес.
        $ym = pn_metrika_id() !== '' ? ' https://mc.yandex.ru' : '';             // Яндекс Метрика — только когда счётчик включён в настройках
        $h['Content-Security-Policy'] = "script-src 'self'$ym 'inline-speculation-rules' " . pn_csp_hashes() . "; frame-ancestors 'self'; base-uri 'self'; object-src 'none'";
    }
    if (str_starts_with($path, '/api/')) $h['Cache-Control'] = 'no-store';
    return $h;
}

// Встроенные скрипты страниц сайта — CSP пропускает их по хешу: заставка главной (templates/splash.php, тот же текст, что
// assets/js/splash.js, без строк-комментариев) и список сохранённых экранов на «Нет сети» (app/pwa/offline.js).
// Переводы строк — только \n: браузер считает хеш уже после замены CRLF → LF (так разбирает HTML), а файлы из Windows — с CRLF.
function pn_inline_js(string $name): string {
    static $c = [];
    return $c[$name] ??= str_replace(["\r\n", "\r"], "\n", match ($name) {
        'splash' => preg_replace('~^\s*//.*\R~m', '', (string) file_get_contents(pn_config()['root'] . '/public/assets/js/splash.js')),
        'offline' => (string) file_get_contents(__DIR__ . '/pwa/offline.js'),
        'spec' => pn_spec_rules(),
    });
}
function pn_csp_hashes(array $names = ['splash', 'offline', 'spec']): string {
    return implode(' ', array_map(fn($n) => "'sha256-" . base64_encode(hash('sha256', pn_inline_js($n), true)) . "'", $names));
}
// Предзагрузка следующего экрана (Chrome, Android): правила браузера — в <head> страницы (head.php, kabinet/layout.php) и по хешу в CSP:
// 'inline-speculation-rules' Chrome не учитывает, если в политике есть хеши. Не трогаем то, что меняет данные при открытии:
// уведомления (открытие = прочитано), выход, файлы, API, вход. Тот же список — у запасного способа для iPhone в appshell.js (SKIP).
const PN_SPEC_SKIP = ['/api/', '/admin', '/kabinet/fajl/', '/kabinet/uvedomleniya/', '/kabinet/vhod/', '/tg/'];
function pn_spec_rules(): string {
    return json_encode(['prefetch' => [['where' => ['and' => [['href_matches' => '/*'], ['not' => ['href_matches' => array_map(fn($p) => $p . '*', PN_SPEC_SKIP)]],
        ['not' => ['selector_matches' => '[data-kb-logout], [download], [target], [data-chat], [data-lead]']]]], 'eagerness' => 'moderate']]], JSON_UNESCAPED_SLASHES);
}
function pn_spec_tag(): string { return '<script type="speculationrules">' . pn_inline_js('spec') . '</script>'; }

// Новый пароль: не короче 10 символов, не совпадает с логином, не из списка самых частых. Пусто — подходит, иначе — что не так.
function pn_password_problem(string $pass, string $login): string {
    if (mb_strlen($pass) < 10) return 'Пароль должен быть не короче 10 символов';
    $p = mb_strtolower($pass);
    if ($p === mb_strtolower($login) || str_contains($p, mb_strtolower($login)) && mb_strlen($login) >= 4) return 'Пароль не должен содержать логин';
    $common = ['1234567890', '0987654321', 'qwertyuiop', 'password12', 'password123', 'admin12345', 'administrator', 'qwerty1234', '1q2w3e4r5t', 'platforma1', 'платформа1'];
    if (in_array($p, $common, true) || preg_match('/^(.)\1+$/u', $pass)) return 'Слишком простой пароль — придумайте другой';
    return '';
}

// Слабый ли текущий пароль (для напоминания в админке): короче 10 символов, равен логину или «admin».
function pn_password_weak(string $pass, string $login): bool {
    return pn_password_problem($pass, $login) !== '' || mb_strtolower($pass) === 'admin';
}
