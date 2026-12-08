<?php
// Telegram-бот (тот же, что присылает заявки): отправка сообщений и вебхук входа в кабинет.
// Вход: /start <токен> → кнопка «Поделиться номером» → номер совпал с введённым на сайте → бот присылает код, его вводят на сайте
// (токен code). С галочкой «быстрый вход» — без кода: токен confirmed, страница входа пускает сама.
function tg_api(string $method, array $payload, array $curlOpts = []): array {
    $token = trim((string) (Repo::settingsAll()['tg_token'] ?? ''));
    if ($token === '') return [0, ''];
    return pn_http('POST', "https://api.telegram.org/bot$token/$method", ['Content-Type: application/json'], pn_json_enc($payload), $curlOpts);
}
// chat_id из настроек: id канала и супергруппы — «-100…», а при копировании минус теряется или становится тире («–», «−»).
// Исправляем при сохранении настроек и при отправке. Личные чаты (положительные, до 10–11 цифр) и @имя канала — как есть.
function tg_chat_norm(string $v): string {
    $v = (string) preg_replace('~\s+~u', '', str_replace(["\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}", "\u{2212}"], '-', $v));
    return preg_match('~^100\d{9,}$~', $v) ? '-' . $v : $v;
}
// Это рабочий чат заявок из настроек? Telegram присылает числовой id, а в настройках можно указать и «@имя» публичного канала или группы —
// тогда сверяем по username (иначе «Взять в работу» и ответы менеджеров клиентам молча не срабатывали).
function tg_is_lead_chat(array $chat): bool {
    $set = tg_chat_norm((string) (Repo::settingsAll()['tg_chat_id'] ?? ''));
    if ($set === '' || !isset($chat['id'])) return false;
    if ((string) $chat['id'] === $set) return true;
    return str_starts_with($set, '@') && is_string($chat['username'] ?? null) && strcasecmp('@' . $chat['username'], $set) === 0;
}
function tg_send(int|string $chatId, string $text, array $extra = []): bool {
    [$code] = tg_api('sendMessage', ['chat_id' => is_string($chatId) ? tg_chat_norm($chatId) : $chatId, 'text' => $text, 'disable_web_page_preview' => true] + $extra);
    return $code === 200;
}
// Секрет вебхука: Telegram присылает его в заголовке X-Telegram-Bot-Api-Secret-Token. Создаётся при первой настройке вебхука.
function tg_webhook_secret(): string {
    $v = pn_setting_get('tg_webhook_secret');
    if (!is_string($v) || $v === '') { $v = bin2hex(random_bytes(24)); pn_setting_set('tg_webhook_secret', $v); }
    return $v;
}

function tg_webhook(array $update, string $secretHeader, int $now): array {
    $secret = (string) (pn_setting_get('tg_webhook_secret') ?? '');
    if ($secret === '' || !hash_equals($secret, $secretHeader)) return [403, ''];
    tg_handle_update($update, $now);
    return [200, '{}'];
}

// Опрос вместо вебхука (cron tg:poll каждую минуту): сервер сам забирает сообщения — getUpdates держит запрос до 25 с и отвечает,
// как только что-то пришло. Нужен, когда Telegram не достучался до хостинга (Reg.ru: вебхук «Connection timed out»).
// Работает до $until (с запасом 3 с); $rounds — предел запросов (для тестов). offset — в настройке tg_offset: сдвигается до обработки,
// поэтому сообщение, на котором код упал, не повторяется бесконечно. 409 — у бота включён вебхук: снимаем его (один раз).
function tg_poll(int $until, int $rounds = PHP_INT_MAX): array {
    $n = 0; $err = ''; $unhooked = false;
    if (trim((string) (Repo::settingsAll()['tg_token'] ?? '')) === '') return ['n' => 0, 'error' => 'нет токена бота'];
    while ($rounds-- > 0 && ($left = $until - time()) > 3) {
        $wait = max(1, min(25, $left - 5));
        [$code, $body] = tg_api('getUpdates', ['offset' => (int) (pn_setting_get('tg_offset') ?? 0), 'timeout' => $wait, 'allowed_updates' => PN_TG_UPDATES],
            [CURLOPT_TIMEOUT => $wait + 10]);
        $j = json_decode($body, true);
        if ($code === 409 && !$unhooked) {
            $unhooked = true;
            [$dc, $db] = tg_api('deleteWebhook', ['drop_pending_updates' => false]);
            if ($dc !== 200) { $err = 'вебхук не снялся: ' . ($dc ? "Telegram ответил $dc " . mb_substr($db, 0, 200) : 'Telegram недоступен'); break; }
            continue;
        }
        if ($code !== 200 || empty($j['ok']) || !is_array($j['result'] ?? null)) {
            $err = $code ? 'Telegram ответил ' . $code . (isset($j['description']) ? ': ' . $j['description'] : '') : 'Telegram недоступен';
            break;
        }
        foreach ($j['result'] as $u) {
            if (!is_array($u) || !isset($u['update_id'])) continue;
            pn_setting_set('tg_offset', (int) $u['update_id'] + 1);
            try { tg_handle_update($u, time()); } catch (Throwable $e) { $err = 'сообщение ' . $u['update_id'] . ': ' . $e->getMessage(); }
            $n++;
        }
    }
    return ['n' => $n, 'error' => $err];
}

// Какие события просим у Telegram: сообщения и my_chat_member — бота добавили или назначили администратором (канал присылает только его).
const PN_TG_UPDATES = ['message', 'my_chat_member', 'callback_query', 'channel_post'];   // callback_query — «Взять в работу»; channel_post — ответы клиентам из канала (app/chat.php)
function tg_handle_update(array $update, int $now): void {
    if (is_array($cm = $update['my_chat_member'] ?? null)) { tg_on_chat_member($cm, $now); return; }
    if (is_array($cq = $update['callback_query'] ?? null)) { tg_on_callback($cq, $now); return; }
    if (is_array($cp = $update['channel_post'] ?? null)) {
        if (!tg_chatid_cmd($cp) && !empty($cp['reply_to_message'])) chat_tg_reply($cp, $now);   // /chatid или ответ клиенту в канале
        return;
    }
    $m = $update['message'] ?? null;
    if (!is_array($m)) return;
    $from = (int) ($m['from']['id'] ?? 0); $chat = $m['chat']['id'] ?? null;
    if ($chat !== null && in_array($m['chat']['type'] ?? '', ['group', 'supergroup'], true)) {
        if (tg_chatid_cmd($m)) return;                                              // /chatid — номер этого чата для настроек
        if (!empty($m['reply_to_message']) && chat_tg_reply($m, $now)) return;     // ответ клиенту в группе менеджеров (app/chat.php)
        // Группа менеджеров: запоминаем, куда добавили бота (chat_id покажет check:server), но заявки туда не шлём,
        // пока группу не укажут в настройках, — бота мог добавить в свою группу кто угодно.
        pn_setting_set('tg_seen_group', ['id' => (string) $chat, 'title' => mb_substr((string) ($m['chat']['title'] ?? ''), 0, 80), 'at' => $now]);
        return;
    }
    if ($from <= 0 || $chat === null || ($m['chat']['type'] ?? '') !== 'private') return;
    if (!empty($m['reply_to_message']) && chat_tg_reply($m, $now)) return;          // рабочий чат — личный чат менеджера с ботом
    $text = trim((string) ($m['text'] ?? ''));
    if (tg_chatid_cmd($m)) return;
    if (preg_match('~^/start(?:@\w+)?\s+([A-Za-z0-9_-]{20,64})$~', $text, $mm)) tg_on_start($from, $chat, $mm[1], $now);
    elseif (isset($m['contact']) && is_array($m['contact'])) tg_on_contact($from, $chat, $m['contact'], $now);
    elseif (str_starts_with($text, '/start'))
        tg_send($chat, 'Это бот «Платформы недвижимости». Чтобы войти в личный кабинет, откройте его на сайте и нажмите «Получить код в Telegram».');
}
// /chatid (в личке, группе — /chatid@имя_бота, канале) — бот отвечает номером этого чата: его вставляют в настройки
// («Чат менеджеров», «Чат для сообщений о сбоях»). Номер чата — не секрет для тех, кто в нём состоит.
function tg_chatid_cmd(array $m): bool {
    if (!preg_match('~^/chatid(?:@\w+)?$~', trim((string) ($m['text'] ?? ''))) || !isset($m['chat']['id'])) return false;
    $id = (string) $m['chat']['id'];
    tg_send($id, "chat_id этого чата: $id\nВставьте его в админке → Настройки: «Чат для сообщений о сбоях» или «Чат менеджеров (chat_id)».");
    return true;
}
// Чат заявок глазами Telegram (check:server): есть ли такой чат, состоит ли в нём бот, может ли писать (в канале — «Публикация сообщений»).
// null — Telegram для заявок не настроен. Ответ: ok, chat, при ошибке — error (текст Telegram или что сделать), иначе title и type.
function tg_lead_chat_check(): ?array {
    $s = Repo::settingsAll(); $chat = tg_chat_norm((string) ($s['tg_chat_id'] ?? ''));
    if (trim((string) ($s['tg_token'] ?? '')) === '' || $chat === '') return null;
    $j = fn(array $r) => json_decode((string) ($r[1] ?? ''), true) ?: [];
    $r = tg_api('getChat', ['chat_id' => $chat]); $c = $j($r);
    if ($r[0] !== 200 || empty($c['ok'])) return ['ok' => false, 'chat' => $chat, 'error' => (string) ($c['description'] ?? ($r[0] ? "HTTP {$r[0]}" : 'Telegram недоступен'))];
    $type = (string) ($c['result']['type'] ?? ''); $title = (string) ($c['result']['title'] ?? '');
    $bid = (int) ($j(tg_api('getMe', []))['result']['id'] ?? 0);
    if ($bid > 0) {
        $m = $j(tg_api('getChatMember', ['chat_id' => $chat, 'user_id' => $bid])); $st = (string) ($m['result']['status'] ?? '');
        if (in_array($st, ['left', 'kicked'], true)) return ['ok' => false, 'chat' => $chat, 'error' => "бота нет в «{$title}» — добавьте его"];
        if ($type === 'channel' && $st !== 'creator' && !($st === 'administrator' && !empty($m['result']['can_post_messages'])))
            return ['ok' => false, 'chat' => $chat, 'error' => "у бота в канале «{$title}» нет права «Публикация сообщений» (Управление каналом → Администраторы)"];
    }
    return ['ok' => true, 'chat' => $chat, 'title' => $title, 'type' => $type];
}
// «Взять в работу» под заявкой в канале менеджеров: заявка «новая» → «в работе», в заметке — кто и когда, кнопка — «✅ В работе — Имя».
// Только из чата заявок из настроек; второе нажатие — «уже взяли» (обновление статуса одной записью, гонки нет).
function tg_on_callback(array $cq, int $now): void {
    $answer = fn(string $t) => tg_api('answerCallbackQuery', ['callback_query_id' => (string) ($cq['id'] ?? ''), 'text' => $t]);
    $chat = (string) ($cq['message']['chat']['id'] ?? ''); $msg = (int) ($cq['message']['message_id'] ?? 0);
    if ($chat === '' || !tg_is_lead_chat((array) $cq['message']['chat'])) return;
    $data = (string) ($cq['data'] ?? '');
    if ($data === 'noop') { $answer('Заявка уже в работе'); return; }
    if (!preg_match('~^take:(\d{1,9})$~', $data, $m)) return;
    $id = (int) $m[1]; $f = is_array($cq['from'] ?? null) ? $cq['from'] : [];
    $who = mb_substr((string) pn_plain(trim((string) ($f['first_name'] ?? '') . ' ' . (string) ($f['last_name'] ?? ''))), 0, 60);
    if ($who === '') $who = !empty($f['username']) ? '@' . mb_substr((string) pn_plain((string) $f['username']), 0, 40) : 'менеджер';
    $line = "Взял в Telegram: $who, " . pn_kb_date(pn_kb_local(gmdate('Y-m-d H:i:s', $now)));
    $st = pn_db()->prepare("update leads set status = 'work', assigned_name = ?, taken_at = coalesce(taken_at, ?), note = case when coalesce(note, '') = '' then ? else note || char(10) || ? end where id = ? and status = 'new'");
    $st->execute([$who, gmdate('Y-m-d H:i:s', $now), $line, $line, $id]);
    if ($st->rowCount() !== 1) { $answer("Заявку №$id уже взяли"); return; }
    audit('take_tg', 'leads', $id, ['who' => $who]);
    if ($msg > 0) tg_api('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $msg,
        'reply_markup' => ['inline_keyboard' => [[['text' => "✅ В работе — $who", 'callback_data' => 'noop']]]]]);
    $answer("Заявка №$id — ваша");
}
// Подсказка, куда добавили бота (поле chat_id в настройках и check:server).
function pn_tg_seen_hint(array $g, bool $field = true): string {
    $ch = ($g['type'] ?? '') === 'channel';
    return 'Последний чат, куда добавили бота: ' . ($ch ? 'канал' : 'группа') . " «{$g['title']}», chat_id: {$g['id']}. Бота может добавить к себе кто угодно — проверьте, что это ваш чат. Если заявки должны приходить туда — вставьте его "
        . ($field ? 'в это поле' : 'в Админка → Настройки → «Заявки в Telegram» → «Чат менеджеров (chat_id)»')
        . ($ch && empty($g['post']) ? '. Сначала дайте боту в канале право «Публикация сообщений» (Управление каналом → Администраторы)' : '') . '.';
}
// Бота добавили в группу или назначили администратором канала: запоминаем, куда (chat_id — подсказка в настройках и check:server).
// Заявки туда не шлём, пока chat_id не вставят в настройки: бота мог добавить к себе кто угодно. Бота убрали — запись не трогаем.
function tg_on_chat_member(array $cm, int $now): void {
    $chat = $cm['chat'] ?? []; $type = (string) ($chat['type'] ?? ''); $st = (string) ($cm['new_chat_member']['status'] ?? '');
    if (!isset($chat['id']) || !in_array($type, ['group', 'supergroup', 'channel'], true) || !in_array($st, ['administrator', 'member'], true)) return;
    $v = ['id' => (string) $chat['id'], 'title' => mb_substr((string) ($chat['title'] ?? ''), 0, 80), 'at' => $now, 'type' => $type === 'channel' ? 'channel' : 'group'];
    if ($type === 'channel') $v['post'] = $st === 'administrator' && !empty($cm['new_chat_member']['can_post_messages']);   // писать в канал может только админ с «Публикацией сообщений»
    pn_setting_set('tg_seen_group', $v);
}

function tg_on_start(int $from, int|string $chat, string $token, int $now): void {
    $st = pn_db()->prepare("select id from login_tokens where token = ? and channel = 'tg' and state = 'pending' and expires_at > ?");
    $st->execute([$token, $now]);
    $id = $st->fetchColumn(); $st->closeCursor();   // closeCursor: не держать «снимок» базы, пока ждём внешний сервис (иначе запись после — «database is locked», tests/snapshot_test.php)
    if (!$id) { tg_send($chat, 'Ссылка для входа устарела. Запросите вход на сайте ещё раз.'); return; }
    pn_db()->prepare('update login_tokens set tg_user_id = ? where id = ?')->execute([$from, $id]);
    $st = pn_db()->prepare('select created_at, ua from login_tokens where id = ?'); $st->execute([$id]); $t = $st->fetch(); $st->closeCursor();
    $when = pn_kb_date(pn_kb_local(gmdate('Y-m-d H:i:s', (int) $t['created_at'])));
    $warn = login_tg_quick()
        ? "Если вход начинали не вы — ничего не нажимайте: кнопка впустит в кабинет того, кто прислал вам ссылку.\nЕсли это вы — подтвердите номер кнопкой ниже."
        : "Если это вы — подтвердите номер кнопкой ниже, и мы пришлём код для входа.\nЕсли вход начинали не вы — ничего не нажимайте и никому не сообщайте коды из этого чата.";
    tg_send($chat, "Вход в личный кабинет «Платформы недвижимости» начат $when (время Екатеринбурга), устройство: " . ($t['ua'] ?: 'неизвестное') . ".\n\n" . $warn,
        ['reply_markup' => ['keyboard' => [[['text' => 'Поделиться номером', 'request_contact' => true]]], 'one_time_keyboard' => true, 'resize_keyboard' => true]]);
}

function tg_on_contact(int $from, int|string $chat, array $contact, int $now): void {
    $hide = ['reply_markup' => ['remove_keyboard' => true]];
    if ((int) ($contact['user_id'] ?? 0) !== $from) { tg_send($chat, 'Отправьте, пожалуйста, свой номер — кнопкой «Поделиться номером».'); return; }
    $st = pn_db()->prepare("select * from login_tokens where channel = 'tg' and state = 'pending' and tg_user_id = ? and expires_at > ? order by id desc limit 1");
    $st->execute([$from, $now]);
    $t = $st->fetch(); $st->closeCursor();
    if (!$t) { tg_send($chat, 'Ссылка для входа устарела. Запросите вход на сайте ещё раз.', $hide); return; }
    $raw = preg_replace('~\D~', '', (string) ($contact['phone_number'] ?? ''));
    if (!preg_match('~^7\d{10}$~', $raw)) {                                     // Telegram шлёт номер в международном виде: «8…» — не Россия
        tg_send($chat, 'Вход в кабинет — по российскому номеру (+7). Позвоните менеджеру — он продиктует код для входа.', $hide);
        return;
    }
    $phone = phone_norm('+' . $raw);
    if ($phone === null || $phone !== $t['phone']) {
        tg_send($chat, 'Номер в Telegram не совпадает с номером, который вы ввели на сайте. Проверьте номер на сайте и попробуйте снова.', $hide);
        return;
    }
    $c = ClientAuth::findOrCreate($phone);
    pn_db()->prepare('update clients set tg_user_id = null, tg_chat_id = null where tg_user_id = ? and id <> ?')->execute([$from, $c['id']]);
    pn_db()->prepare('update clients set tg_user_id = ?, tg_chat_id = ? where id = ?')->execute([$from, $chat, $c['id']]);
    if (!login_tg_quick()) {                                                    // по умолчанию: код из бота вводят на сайте
        if (!login_confirm_code($t, (int) $c['id'], $chat, $now))
            tg_send($chat, 'Не получилось отправить код. Вернитесь на сайт и нажмите «Прислать код в Telegram».', $hide);
        return;
    }
    pn_db()->prepare("update login_tokens set state = 'confirmed', client_id = ? where id = ?")->execute([$c['id'], $t['id']]);
    tg_send($chat, 'Готово! Вернитесь на сайт — вход выполнится сам. Сюда будут приходить коды для входа и уведомления о записях и сделке.', $hide);
}
