<?php
// Сообщения о сбоях сайта в технический чат Telegram (04.12, «что улучшить» №12, вторая часть). Чат — настройка tg_alert_chat (личный чат
// с ботом или служебная группа, не канал заявок); номер чата бот присылает в ответ на /chatid. Пусто — ничего не шлём.
// pn_alerts_run() — из leads:retry и notify:run (раз в 5 минут; оба — чтобы остановка одной задачи была видна по другой, повторный запуск
// в течение 4 минут пропускается). Что проверяем:
//   • новые ошибки сервера (data/errors.log) — со счётом и последней, не чаще раза в 30 минут;
//   • задачи расписания, которые давно не запускались (PN_CRON) — одним сообщением, не чаще раза в 12 часов;
//   • заявки, которые больше 15 минут не уходят в Telegram (с ответом Telegram) — не чаще раза в 6 часов;
//   • сертификат HTTPS, который истекает меньше чем через 14 дней — проверяем раз в сутки.
// Если сам сервер или хостинг недоступен, сообщить некому — для этого нужен внешний монитор (см. docs/ПЕРЕЕЗД_REG_RU.md).
const PN_ALERT_CRON_TEXT = [
    'leads:retry' => 'повтор отправки заявок и напоминание «заявку никто не взял»',
    'notify:run' => 'повтор уведомлений клиентам',
    'reminders:run' => 'напоминания о просмотрах и платежах, оповещения по поискам и фото стройки',
    'feeds:run' => 'загрузка квартир из фидов',
    'backup:run' => 'ежедневная резервная копия базы',
    'tg:poll' => 'бот Telegram: вход в кабинет, кнопка «Взять в работу», ответы клиентам из чата',
];

function pn_alert_chat(): string { return tg_chat_norm(trim((string) (Repo::settingsAll()['tg_alert_chat'] ?? ''))); }

// Отправить, если по этому ключу не писали последние $repeat секунд. true — ушло.
function pn_alert_send(string $key, string $text, int $now, int $repeat): bool {
    $sent = (array) (pn_setting_get('alert_sent') ?? []);
    if ($now - (int) ($sent[$key] ?? 0) < $repeat) return false;
    $site = pn_domain_label(Repo::settingsAll());
    if (!tg_send(pn_alert_chat(), '⚠️ ' . ($site !== '' ? $site : 'Сайт Платформы') . "\n" . $text)) return false;
    $sent[$key] = $now;
    pn_setting_set('alert_sent', $sent);
    return true;
}
function pn_alert_ago(int $sec): string { return $sec >= 3600 ? intdiv($sec, 3600) . ' ч' : max(1, intdiv($sec, 60)) . ' мин'; }

// Дней до конца сертификата HTTPS сайта; null — домен не задан или сайт не ответил. В тестах — $GLOBALS['PN_CERT_DAYS'].
function pn_cert_days(int $now): ?int {
    if (array_key_exists('PN_CERT_DAYS', $GLOBALS)) return $GLOBALS['PN_CERT_DAYS'];
    $host = pn_domain(Repo::settingsAll());
    if ($host === '') return null;
    $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'SNI_enabled' => true, 'peer_name' => $host, 'verify_peer' => false, 'verify_peer_name' => false]]);
    $s = @stream_socket_client("ssl://$host:443", $no, $err, 8, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) return null;
    $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null;
    fclose($s);
    $to = $cert ? (int) (openssl_x509_parse($cert)['validTo_time_t'] ?? 0) : 0;
    return $to > 0 ? (int) floor(($to - $now) / 86400) : null;
}

function pn_alerts_run(int $now): int {
    $s = Repo::settingsAll();
    if (pn_alert_chat() === '' || trim((string) ($s['tg_token'] ?? '')) === '') return 0;
    if ($now - (int) (pn_setting_get('alert_run_at') ?? 0) < 240) return 0;     // leads:retry и notify:run стартуют в одну минуту — второй пропускает
    pn_setting_set('alert_run_at', $now);
    $n = 0;

    // 1. Новые ошибки сервера (после последнего сообщения, но не старше суток)
    $edge = max((string) (pn_setting_get('alert_err_at') ?? ''), gmdate('Y-m-d H:i:s', $now - 86400));
    $f = pn_error_log_file(); $new = [];
    if (is_file($f)) foreach (array_slice(file($f, FILE_IGNORE_NEW_LINES) ?: [], -500) as $line)
        if (strlen($line) > 19 && substr($line, 0, 19) > $edge) $new[] = $line;
    if ($new) {
        $last = end($new);
        $msg = 'Ошибки сервера: ' . count($new) . ' с ' . substr($new[0], 11, 5) . " UTC.\nПоследняя: " . mb_substr($last, 0, 300)
            . "\nЖурнал — site/data/errors.log на сервере, сводка — «Обзор» админки.";
        if (pn_alert_send('errors', $msg, $now, 1800)) { pn_setting_set('alert_err_at', substr($last, 0, 19)); $n++; }
    }

    // 2. Задачи расписания, которые давно не запускались (без отметки — не настроены, это покажет check:server)
    $late = [];
    foreach (PN_CRON as $cmd => [, $max]) {
        $at = $s['cron_last_' . $cmd] ?? null;
        if ($at === null || $at === '' || $now - (int) $at <= $max) continue;
        $late[] = "• $cmd — не запускалась " . pn_alert_ago($now - (int) $at) . ' (' . (PN_ALERT_CRON_TEXT[$cmd] ?? 'служебная задача') . ')';
    }
    if ($late && pn_alert_send('cron', "Задачи по расписанию не запускаются:\n" . implode("\n", $late)
        . "\nПроверьте cron на хостинге: crontab -l и ~/platforma/cron-errors.log.", $now, 12 * 3600)) $n++;

    // 3. Заявки, которые больше 15 минут не уходят в Telegram
    if (trim((string) ($s['tg_chat_id'] ?? '')) !== '') {
        $st = pn_db()->prepare('select count(*) as n, max(id) as last from leads where delivered_tg = 0 and created_at <= ? and created_at >= ?');
        $st->execute([gmdate('Y-m-d H:i:s', $now - 900), gmdate('Y-m-d H:i:s', $now - 2 * 86400)]);
        $r = $st->fetch(); $st->closeCursor();   // closeCursor: не держать «снимок» базы, пока ждём внешний сервис (иначе запись после — «database is locked», tests/snapshot_test.php)
        if ((int) $r['n'] > 0) {
            $e = (array) (pn_setting_get('tg_last_error') ?? []);
            if (pn_alert_send('leads', 'Заявки не уходят в Telegram: ' . (int) $r['n'] . ' (последняя №' . (int) $r['last'] . ').'
                . (!empty($e['desc']) ? "\nTelegram ответил: " . $e['desc'] : '') . "\nЗаявки сохранены — они в админке → «Заявки».", $now, 6 * 3600)) $n++;
        }
    }

    // 4а. Ставки ипотеки в калькуляторе старше 30 дней (или без даты) — раз в неделю: иначе сайт показывает устаревшие платежи
    $rd = trim((string) ($s['rates_date'] ?? ''));
    if (!empty($s['mortgage_programs']) || $rd !== '') {
        $age = $rd !== '' && strtotime($rd . ' 00:00:00 UTC') ? intdiv($now - (int) strtotime($rd . ' 00:00:00 UTC'), 86400) : null;
        if (($age === null || $age > 30) && pn_alert_send('rates', 'Ставки ипотеки в калькуляторе ' . ($age === null ? 'без даты' : "обновлялись $age дн. назад (" . pn_rates_date_ru($s) . ')')
            . ". Сверьте программы банков и обновите: Админка → Настройки → «Ипотека».", $now, 7 * 86400)) $n++;
    }

    // 4. Сертификат HTTPS — раз в сутки
    $day = gmdate('Y-m-d', $now);
    if (pn_setting_get('alert_cert_day') !== $day) {
        pn_setting_set('alert_cert_day', $day);
        $d = pn_cert_days($now);
        if ($d !== null && $d < 14 && pn_alert_send('cert', "Сертификат HTTPS истекает через $d " . pn_ru_plural(max(0, $d), 'день', 'дня', 'дней')
            . '. Панель Reg.ru обычно продлевает его сама — проверьте «SSL-сертификаты» в ispmanager.', $now, 86400)) $n++;
    }
    return $n;
}
// «Обзор» админки: настроены ли сообщения о сбоях.
function pn_admin_alerts_check(): array {
    return [['Сообщения о сбоях приходят в Telegram', pn_alert_chat() !== '', 'Укажите чат в Настройках → «Чат для сообщений о сбоях» (напишите боту /chatid — он пришлёт номер)', '/admin/settings']];
}
