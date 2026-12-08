<?php
// php site/app/cli.php <команда>. Команды — в USAGE ниже; расписание cron — PN_CRON в hosting.php и docs/ПЕРЕЕЗД_REG_RU.md.
require __DIR__ . '/bootstrap.php';
const USAGE = "команды:\n"
    . "  migrate | seed | seed:details | bundle | user:add <логин> <admin|manager> | user:totp-off <логин> | legal:docs | metrika:set <номер счётчика> | webmaster:set <yandex|google> <код>\n"
    . "  launch:check — что не готово к запуску | launch:go [--yes] — запуск: демо сняты, сайт открыт поисковикам\n"
    . "  check:server — проверка хостинга | tg:poll — сообщения бота (cron, каждую минуту) | tg:webhook — вебхук бота (если Telegram достаёт до сервера) | push:keys [--new] — ключи Web Push\n"
    . "  cron: leads:retry | notify:run | reminders:run | feeds:run [--force] | backup:run\n";
$cmd = $argv[1] ?? '';
$db = fn() => pn_db();
switch ($cmd) {
    case 'migrate':
        echo 'применено миграций: ', pn_migrate($db()), "\n";
        break;
    case 'seed':
        pn_migrate($db());
        if ((int) $db()->query('select count(*) from apartments')->fetchColumn() > 0) exit("в базе уже есть квартиры — seed не нужен\n");
        pn_seed_db($db());
        echo "стартовые данные загружены\n";
        break;
    case 'seed:details':
        pn_migrate($db());
        echo 'дополнено квартир: ', pn_seed_details($db(), true), "\n";
        echo 'дополнено ЖК: ', pn_seed_complex_details($db()), "\n";
        break;
    case 'user:totp-off':                                                       // потерян телефон с кодом входа (app/totp.php)
        $login = (string) ($argv[2] ?? '');
        echo pn_user_totp_off($login) ? "Код из приложения у $login выключен: вход по паролю\n" : "Нет пользователя $login\n";
        break;
    case 'user:add':
        [$login, $role] = [$argv[2] ?? '', $argv[3] ?? 'manager'];
        if ($login === '' || !in_array($role, ['admin', 'manager'], true)) exit("использование: user:add <логин> <admin|manager>\n");
        $pass = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'kx'), '=');
        $db()->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute([$login, password_hash($pass, PASSWORD_DEFAULT), $role]);
        echo "пользователь $login ($role), пароль: $pass — передайте лично и смените после входа\n";
        break;
    case 'bundle':
        echo 'собран ', pn_write_bundle(), "\n";
        break;
    case 'launch:check':                                // к запуску: что ещё не готово (app/launch.php), ничего не меняет
        pn_migrate($db());
        foreach (pn_launch_status() as $it) echo $it['ok'] ? '  ✓ ' : '  ✗ ', $it['name'], $it['ok'] ? '' : ' — ' . $it['todo'], "\n";
        break;
    case 'launch:go':                                   // запуск: без --yes — план; с --yes — демо сняты, сайт открыт поисковикам
        pn_migrate($db());
        $r = pn_launch_go(in_array('--yes', $argv, true));
        foreach ($r['steps'] as $st) echo '  • ', $st, "\n";
        if ($r['error'] !== '') { echo 'Не запущено: ', $r['error'], "\n"; exit(1); }
        echo $r['done'] ? 'Запущено: ' . $r['url'] . "\n" : "Это план. Запуск: launch:go --yes\n";
        break;
    case 'metrika:set':                                 // номер счётчика Яндекс Метрики (как в админке → Настройки → «Аналитика»); без номера — выключить
        pn_migrate($db());
        $err = pn_metrika_set((string) ($argv[2] ?? ''));
        if ($err !== '') { echo $err, "\n"; exit(1); }
        echo pn_metrika_id() !== '' ? 'Метрика включена: счётчик ' . pn_metrika_id() . "\n" : "Метрика выключена\n";
        break;
    case 'webmaster:set':                               // код подтверждения Яндекс Вебмастера / Google Search Console (как в админке → «Поисковики»)
        pn_migrate($db());
        $err = pn_verification_set((string) ($argv[2] ?? ''), (string) ($argv[3] ?? ''));
        if ($err !== '') { echo $err, "\n"; exit(1); }
        echo 'Код подтверждения сохранён: ', $argv[2], "\n";
        break;
    case 'nearby:update':                               // «что рядом» у всех ЖК с квартирами на сайте (OpenStreetMap), без предела времени; --force — и свежие тоже
        pn_migrate($db());
        echo 'обновлено ЖК: ', nearby_run(time(), 5000, in_array('--force', $argv, true), 0), "\n";
        break;
    case 'legal:docs':                                  // черновики политики и согласия для юриста — из шаблонов сайта (app/legal.php)
        foreach (pn_legal_docs(Repo::settingsAll()) as $name => $md) { file_put_contents(dirname(pn_config()['root']) . '/docs/' . $name, $md); echo "docs/$name\n"; }
        break;
    case 'check:server':                                // проверка хостинга: PHP, расширения, права, HTTPS, Telegram, push, cron
        pn_migrate($db());
        $err = 0; $warn = 0;
        foreach (check_server(check_server_env()) as $c) {
            if ($c['ok']) { echo '  ✓ ', $c['name'], $c['value'] !== '' ? ' — ' . $c['value'] : '', "\n"; continue; }
            $c['level'] === 'error' ? $err++ : $warn++;
            echo $c['level'] === 'error' ? '  ✗ ' : '  ! ', $c['name'], "\n      ", $c['hint'], "\n";
        }
        echo "\nошибок: $err, предупреждений: $warn\n";
        exit($err ? 1 : 0);
    case 'tg:webhook':                                  // вебхук бота на <домен>/tg/hook/ — после настройки бота и после смены домена
        pn_migrate($db());
        $r = tg_webhook_set();
        echo $r['ok'] ? "вебхук включён: {$r['url']}\n" : "не получилось: {$r['error']}\n";
        exit($r['ok'] ? 0 : 1);
    case 'tg:poll':                                     // каждую минуту: сообщения бота (getUpdates) ~55 с; вебхук, если был, снимается
        $lock = fopen(pn_config()['root'] . '/data/tg_poll.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(0);   // прошлый запуск ещё слушает — не мешаем
        pn_cron_mark($cmd, time());
        $r = tg_poll(time() + 55);
        if ($r['error'] !== '' && $r['error'] !== 'нет токена бота') { fwrite(STDERR, "tg:poll: {$r['error']}\n"); exit(1); }
        break;
    case 'push:keys':                                   // ключи VAPID для Web Push (один раз); --new — новая пара после смены домена, подписки удаляются
        pn_migrate($db());
        $k = push_keys_create(in_array('--new', $argv, true));
        echo "ключи VAPID в настройках (vapid_public, vapid_private)\nпубличный: {$k['public']}\n";
        break;
    // ---- cron (каждая команда отмечает запуск — check:server видит, что расписание работает) ----
    case 'leads:retry':                                 // 5 мин: повтор недоставленных заявок
        echo 'доставлено повторно: ', function_exists('deliver_pending') ? deliver_pending() : 0, "\n";
        pn_migrate($db());
        echo 'напомнили о необработанных заявках: ', lead_sla_run(time()), "\n";   // 15 минут без ответа — в канал менеджеров
        try { echo 'сообщений о сбоях: ', pn_alerts_run(time()), "\n"; } catch (Throwable $e) { fwrite(STDERR, 'сбои: ' . $e->getMessage() . "\n"); }   // app/alerts.php (и в notify:run)
        pn_cron_mark($cmd, time());
        break;
    case 'notify:run':                                  // 5 мин: повтор недоставленных уведомлений кабинета
        pn_migrate($db());
        echo 'уведомлений обработано: ', notify_pending(), "\n";
        try { echo 'сообщений о сбоях: ', pn_alerts_run(time()), "\n"; } catch (Throwable $e) { fwrite(STDERR, 'сбои: ' . $e->getMessage() . "\n"); }   // app/alerts.php
        pn_cron_mark($cmd, time());
        break;
    case 'reminders:run':                               // 1 ч: напоминания о просмотрах и платежах, новое по сохранённым поискам
        pn_migrate($db());
        echo 'напоминаний создано: ', reminders_run(pn_now()), "\n";
        echo 'оповещений по поискам: ', searches_run(pn_now()), "\n";   // поиск с оповещениями (app/searches.php)
        echo 'о фото стройки: ', progress_notify_run(pn_now()), "\n";     // ход строительства ЖК (app/progress.php)
        echo 'по избранному (цена, снята): ', favs_run(pn_now()), "\n";   // app/pricewatch.php
        echo 'сводка недели: ', weekly_digest_run(pn_now()), "\n";          // понедельник 9–10 по Екатеринбургу (app/funnel.php)
        pn_cron_mark($cmd, time());
        break;
    case 'feeds:run':                                   // 1 ч: фиды — раз в сутки, картинки — докачиваются
        pn_migrate($db());
        $lock = fopen(pn_config()['root'] . '/data/feeds.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { echo "прошлая загрузка ещё идёт — пропускаем\n"; exit(0); }   // большой фид и докачка картинок дольше часа — не качать одно и то же дважды
        $r = pn_feeds_run(in_array('--force', $argv, true));
        try { echo '«что рядом» обновлено у ЖК: ', nearby_run(time()), "\n"; } catch (Throwable $e) { fwrite(STDERR, 'рядом: ' . $e->getMessage() . "\n"); }   // app/nearby.php
        foreach ($r['feeds'] as $id => $s) echo "выгрузка $id: ", $s['error'] ? 'ошибка — ' . $s['error'] : "в фиде {$s['total']}, добавлено {$s['added']}, обновлено {$s['updated']}, снято {$s['gone']}", "\n";
        echo "картинки: скачано {$r['images']['ok']}, ошибок {$r['images']['err']}, осталось {$r['images']['left']}, отложено (сервер не отвечает) {$r['images']['skipped']}\n";
        pn_cron_mark($cmd, time());
        break;
    case 'backup:run':                                  // раз в сутки: копия базы в site/data/backups, хранится 14 дней
        pn_migrate($db());
        echo 'копия базы: ', backup_run(pn_config()['root'] . '/data/backups', time()), "\n";
        echo 'удалено старых плиток карты: ', pn_tiles_prune(60), "\n";           // app/tiles.php: обновятся при показе, место не растёт
        pn_cron_mark($cmd, time());
        break;
    default:
        exit(USAGE);
}
