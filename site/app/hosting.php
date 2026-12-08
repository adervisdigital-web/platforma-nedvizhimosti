<?php
// Хостинг Reg.ru: проверка сервера (php app/cli.php check:server), ежедневная копия базы (backup:run), бот Telegram (tg:poll; вебхук tg:webhook — где Telegram достаёт до сервера).
// Команды cron отмечают свой запуск (pn_cron_mark) — по отметкам check:server видит, что расписание настроено и работает.
// Команда => [строка расписания для crontab, через сколько секунд без запуска предупреждать].
const PN_CRON = [
    'leads:retry'   => ['*/5 * * * *', 20 * 60],
    'notify:run'    => ['*/5 * * * *', 20 * 60],
    'reminders:run' => ['7 * * * *', 150 * 60],
    'feeds:run'     => ['17 * * * *', 150 * 60],
    'backup:run'    => ['40 3 * * *', 30 * 3600],
    'tg:poll'       => ['* * * * *', 10 * 60],          // сообщения бота: вход в кабинет, группа менеджеров (вебхук на Reg.ru не доходит)
];

function pn_cron_mark(string $cmd, int $now): void { pn_setting_set('cron_last_' . $cmd, $now); }

// Что есть на этом сервере. Сетевые пробы — через pn_http (в тестах подменяется): исходящий HTTPS и сайт по адресу из настройки.
function check_server_env(): array {
    $root = pn_config()['root']; $s = Repo::settingsAll();
    $curl = function_exists('curl_version') ? curl_version() : [];
    $gd = function_exists('gd_info') ? gd_info() : [];
    $w = fn(string $d) => is_dir($d) ? is_writable($d) : is_writable(dirname($d));
    $domain = trim((string) ($s['domain'] ?? ''));                                  // как вписано; сравнение — в ASCII (pn_domain)
    $cron = [];
    foreach (array_keys(PN_CRON) as $cmd) { $v = pn_setting_get('cron_last_' . $cmd); $cron[$cmd] = is_numeric($v) ? (int) $v : null; }
    $hook = null;                                                                  // куда смотрит вебхук бота (getWebhookInfo)
    if (trim((string) ($s['tg_token'] ?? '')) !== '') {
        $j = json_decode((string) (tg_api('getWebhookInfo', [])[1] ?? ''), true);
        if (!empty($j['ok'])) $hook = ['url' => (string) ($j['result']['url'] ?? ''), 'error' => (string) ($j['result']['last_error_message'] ?? '')];
    }
    return [
        'php' => PHP_VERSION,
        'php_bin' => PHP_SAPI === 'cli' ? (string) PHP_BINARY : '',                    // в строки cron — тот же PHP (на Reg.ru «php» в консоли — 8.2)
        'sqlite' => (string) pn_db()->query('select sqlite_version()')->fetchColumn(),
        'sqlite3_ext' => class_exists('SQLite3'),                                     // запасной путь копии базы при SQLite < 3.27
        'ext' => array_combine($e = ['pdo_sqlite', 'openssl', 'curl', 'gd', 'mbstring', 'fileinfo'], array_map('extension_loaded', $e)),
        'webp' => !empty($gd['WebP Support']),
        'http2' => !empty($curl['features']) && defined('CURL_VERSION_HTTP2') && ($curl['features'] & CURL_VERSION_HTTP2),
        'https_out' => pn_http('GET', 'https://api.telegram.org/', [], '')[0] > 0,
        'https_site' => $domain !== '' && pn_http('GET', pn_site_url($s) . 'robots.txt', [], '')[0] === 200,
        'writable' => ['data' => $w("$root/data"), 'uploads' => $w("$root/public/uploads"), 'private' => $w(pn_private_dir())],
        'domain' => $domain,
        'host' => isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : null,   // только когда проверка открыта из браузера
        'tg' => trim((string) ($s['tg_token'] ?? '')) !== '' && !empty($s['tg_chat_id']),
        'tg_bot' => login_bot() !== null,
        'tg_group' => is_array($g = pn_setting_get('tg_seen_group')) ? $g : null,          // группа, куда добавили бота (её chat_id — для заявок)
        'tg_chat' => tg_lead_chat_check(),                                               // чат заявок глазами Telegram (null — не настроено)
        'tg_err' => is_array($e = pn_setting_get('tg_last_error')) ? $e : null,           // последний отказ Telegram при отправке заявки
        'tg_hook' => $hook,
        'vapid' => push_keys() !== [],
        'now' => pn_now(),
        'cron' => $cron,
    ];
}

// Пункты проверки: ['name', 'ok', 'level' => error|warn, 'hint' — что сделать (если не ok), 'value' — что нашли].
function check_server(array $env): array {
    $out = [];
    $add = function (string $name, bool $ok, string $hint, string $level = 'error', string $value = '') use (&$out) {
        $out[] = ['name' => $name, 'ok' => $ok, 'level' => $level, 'hint' => $ok ? '' : $hint, 'value' => $value];
    };
    $root = pn_config()['root'];
    $cli = preg_match('~\s~', $root) ? "'$root/app/cli.php'" : "$root/app/cli.php";   // строки для cron — путь с пробелом в кавычках
    $bin = (string) ($env['php_bin'] ?? '') ?: 'php';
    $php = preg_match('~\s~', $bin) ? "'$bin'" : $bin;
    // в cron — без opcache: консольному запуску он не помогает, а на общем хостинге не хватало общей памяти — задача падала
    // («Insufficient shared memory for interned strings buffer», Reg.ru, 06.12)
    $phpc = "$php -d opcache.enable_cli=0";
    $add('PHP 8.2 или новее', version_compare($env['php'], '8.2.0', '>='), "Сейчас PHP {$env['php']}. В панели Reg.ru → «Настройки PHP» выберите 8.2 или новее.", 'error', $env['php']);
    foreach ($env['ext'] as $x => $on) $add("Расширение $x", (bool) $on, "Включите расширение $x в настройках PHP хостинга.");
    $add('GD с WebP', (bool) $env['webp'], 'Без WebP не сохраняются фото из админки и фидов. Нужна сборка GD с поддержкой WebP — спросите поддержку Reg.ru.');
    $vac = version_compare($env['sqlite'], '3.27.0', '>=');                          // VACUUM INTO; старше — штатный backup расширения sqlite3
    $add('Ежедневная копия базы', $vac || !empty($env['sqlite3_ext']),
        "SQLite {$env['sqlite']} и нет расширения sqlite3 — ежедневная копия базы не сделается. Включите расширение sqlite3 в настройках PHP хостинга или копируйте базу средствами панели Reg.ru.",
        'warn', "SQLite {$env['sqlite']}" . ($vac ? '' : ', копия через расширение sqlite3'));
    $add('Запись в site/data', (bool) $env['writable']['data'], "Нет права записи в $root/data — там база. Дайте его веб-серверу и cron: chmod 775.");
    $add('Запись в site/public/uploads', (bool) $env['writable']['uploads'], "Нет права записи в $root/public/uploads — туда сохраняются фото.");
    $add('Запись в папку документов сделок', (bool) $env['writable']['private'], 'Нет права записи в site/data/private — туда сохраняются договоры и акты.');
    $add('Исходящие HTTPS-запросы', (bool) $env['https_out'], 'Сервер не может открыть https://api.telegram.org: нет корневых сертификатов или закрыты исходящие соединения. Без этого не уходят заявки в Telegram, коды входа и push. Напишите в поддержку Reg.ru.');
    $add('curl с HTTP/2', (bool) $env['http2'], 'Без HTTP/2 не работают push в iOS-приложении (APNs) — на iPhone останутся уведомления в Telegram и в кабинете.', 'warn');
    $d = pn_domain(['domain' => $env['domain']]); $h = $env['host'] !== null ? pn_idn_ascii((string) preg_replace(['~:\d+$~', '~^www\.~'], '', $env['host'])) : null;
    $label = pn_idn_unicode($d);                                                     // людям — по-русски
    if ($d === '') $add('Домен в настройках', false, trim($env['domain']) === '' ? 'Админка → Настройки → «Домен»: адрес сайта без https://. От него зависят ссылки в уведомлениях, вебхук Telegram и push.'
        : "«{$env['domain']}» не похоже на домен. Админка → Настройки → «Домен»: например, сайт.рф или site.ru, без https://.", 'warn');
    else $add('Домен в настройках', $h === null || $h === preg_replace('~^www\.~', '', $d),
        "Сайт открыт по адресу {$env['host']}, а в настройках — $label: ссылки в уведомлениях, вебхук и push ведут на $label. Поправьте настройку или откройте сайт по домену.", 'warn', $label . ($label !== $d ? " ($d)" : ''));
    if ($d !== '') $add('HTTPS на домене', (bool) $env['https_site'], "https://$label/ не открывается: привяжите домен к хостингу и выпустите сертификат Let's Encrypt в панели Reg.ru.");
    $g = $env['tg_group'] ?? null; $tc = $env['tg_chat'] ?? null;
    $tgOk = (bool) $env['tg'] && (!$tc || $tc['ok']);
    $add('Telegram: заявки менеджерам', $tgOk, $env['tg'] && $tc && !$tc['ok']
        ? "Telegram не принимает заявки в чат {$tc['chat']}: {$tc['error']}. Проверьте chat_id в Админка → Настройки → «Заявки в Telegram» (у канала и группы он начинается с -100) и права бота."
        : ($g ? pn_tg_seen_hint($g, false)
        : 'Админка → Настройки → Telegram: токен бота и chat_id чата менеджеров. Чтобы узнать chat_id, добавьте бота в группу менеджеров и снова запустите проверку.'),
        $env['tg'] && $tc && !$tc['ok'] ? 'error' : 'warn', $tgOk && $tc ? '«' . $tc['title'] . '»' . ($tc['type'] === 'channel' ? ' (канал)' : '') : '');
    $poll = PN_CRON['tg:poll'][0] . " $phpc $cli tg:poll";
    $add('Telegram: вход в кабинет', (bool) $env['tg_bot'], 'Админка → Настройки → «Вход в личный кабинет»: имя бота (как в @BotFather). Сообщения бота забирает cron: ' . $poll, 'warn');
    // Вебхук не обязателен: без него сообщения забирает tg:poll. Если вебхук включён — он должен работать, иначе опрос его снимет.
    if ($env['tg_bot'] && $d !== '' && !empty($env['tg_hook']['url'])) {
        $want = 'https://' . $d . '/tg/hook/';
        $add('Вебхук Telegram', $env['tg_hook']['url'] === $want && $env['tg_hook']['error'] === '',
            ($env['tg_hook']['url'] === $want ? 'Telegram сообщает об ошибке: ' . $env['tg_hook']['error'] : 'Вебхук смотрит на «' . $env['tg_hook']['url'] . '»')
            . ". Если Telegram не достучался до хостинга — включите опрос: $poll (вебхук снимется сам)", 'warn');
    }
    $add('Ключи push', (bool) $env['vapid'], "Выполните один раз: $php $cli push:keys", 'warn');
    foreach (PN_CRON as $cmd => [$expr, $max]) {
        $last = $env['cron'][$cmd] ?? null;
        $ago = $last === null ? 'ни разу не запускалась' : 'последний запуск ' . max(1, (int) round(($env['now'] - $last) / 3600)) . ' ч назад';
        $add("cron: $cmd", $last !== null && $env['now'] - $last <= $max, "Задача $ago. Строка для cron: $expr $phpc $cli $cmd", 'warn');
    }
    return $out;
}

// Копия базы на сейчас (VACUUM INTO — целостная копия без остановки сайта); копии старше $keepDays дней удаляются.
function backup_run(string $dir, int $now, int $keepDays = 14): string {
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) throw new RuntimeException("Не удалось создать папку для копий: $dir");
    $file = $dir . '/site-' . date('Ymd-His', $now) . '.sqlite';
    if (!is_file($file)) {
        $ver = (string) ($GLOBALS['PN_SQLITE_VERSION'] ?? pn_db()->query('select sqlite_version()')->fetchColumn());
        if (version_compare($ver, '3.27.0', '>=')) pn_db()->exec('VACUUM INTO ' . pn_db()->quote($file));
        else backup_sqlite3($file);
    }
    foreach (glob($dir . '/site-*.sqlite') ?: [] as $f)
        if ($f !== $file && filemtime($f) < $now - $keepDays * 86400) @unlink($f);
    return $file;
}

// SQLite старше 3.27 (на хостинге Reg.ru — 3.26) не знает VACUUM INTO: копия штатным backup API расширения sqlite3
// (целостная, сайт не останавливается). Копия — без WAL: один самостоятельный файл.
function backup_sqlite3(string $file): void {
    if (!class_exists('SQLite3')) throw new RuntimeException('SQLite старше 3.27 и нет расширения sqlite3: копию базы сделайте средствами панели хостинга');
    $src = '';
    foreach (pn_db()->query('pragma database_list')->fetchAll(PDO::FETCH_ASSOC) as $r) if ($r['name'] === 'main') $src = (string) $r['file'];
    if ($src === '') throw new RuntimeException('База открыта в памяти — копировать нечего');
    $a = new SQLite3($src, SQLITE3_OPEN_READONLY); $b = new SQLite3($file);
    try {
        if (!$a->backup($b)) throw new RuntimeException('Не удалось скопировать базу: ' . $b->lastErrorMsg());
        $b->exec('PRAGMA journal_mode = DELETE');
    } finally { $a->close(); $b->close(); }
}

// Вебхук бота: Telegram шлёт сообщения на <домен из настройки>/tg/hook/ с секретом в заголовке. После смены домена — выполнить снова.
function tg_webhook_set(): array {
    $s = Repo::settingsAll();
    if (trim((string) ($s['tg_token'] ?? '')) === '') return ['ok' => false, 'url' => '', 'error' => 'Нет токена бота: админка → Настройки → Telegram'];
    $url = pn_site_url($s) . 'tg/hook/';                                               // кириллический домен — уже в punycode
    [$code, $body] = tg_api('setWebhook', ['url' => $url, 'secret_token' => tg_webhook_secret(), 'allowed_updates' => PN_TG_UPDATES, 'drop_pending_updates' => true]);
    $j = json_decode((string) $body, true) ?: [];
    if ($code === 200 && !empty($j['ok'])) return ['ok' => true, 'url' => $url, 'error' => ''];
    return ['ok' => false, 'url' => $url, 'error' => (string) ($j['description'] ?? ($code ? "Telegram ответил $code" : 'Telegram недоступен'))];
}

// Для «Обзора» админки — без сетевых запросов (страница должна открываться быстро): домен совпадает с адресом,
// по которому открыта админка, и cron запускает все задачи. Строки — [название, ok, что сделать, ссылка или ''].
function pn_admin_server_check(array $set, ?string $host, int $now): array {
    $rows = [];
    $d = (string) preg_replace('~^www\.~', '', pn_domain($set));
    if ($host !== null && $d !== '') {
        $h = pn_idn_ascii((string) preg_replace(['~:\d+$~', '~^www\.~'], '', $host));
        $rows[] = ['Домен в настройках — адрес сайта', $h === $d || in_array($h, ['localhost', '127.0.0.1'], true),
            "Админка открыта по адресу $host, а в настройках домен " . pn_idn_unicode($d) . ': ссылки в уведомлениях, вебхук и push ведут туда', '/admin/settings'];
    }
    $stale = [];
    foreach (PN_CRON as $cmd => [, $max]) { $v = $set['cron_last_' . $cmd] ?? null; if (!is_numeric($v) || $now - (int) $v > $max) $stale[] = $cmd; }
    $rows[] = ['Расписание задач (cron) работает', !$stale, 'Не запускаются: ' . implode(', ', $stale) . '. Строки для cron — в инструкции по хостингу, их же показывает php app/cli.php check:server', ''];
    return $rows;
}
