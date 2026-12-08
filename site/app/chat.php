<?php
// Чат с менеджером (04.12, «что улучшить» №5). Клиент пишет в кабинете или приложении (/kabinet/chat/) → сообщение в базе и в рабочем чате
// Telegram (тот же, что для заявок). Менеджер отвечает в админке («Сообщения») или прямо в Telegram — ответом («Ответить») на сообщение бота:
// в канале имя берётся из подписи автора (если подписи включены), в группе — имя в Telegram. Ответ клиент видит в чате кабинета и получает
// уведомлением (кабинет, Telegram, push). Когда ответили, бот ставит 👍 под сообщением клиента в Telegram — видно, что вопрос закрыт.
// Текст хранится как написан и экранируется при показе (strip_tags съел бы «цена <5 млн»). Страница кабинета опрашивает сервер раз в 8 с.
const PN_CHAT_MAX = 2000;
const PN_CHAT_PER_HOUR = 20;

// Без управляющих символов (кроме перевода строки), табуляция — пробел, не больше одной пустой строки подряд.
function chat_clean(string $t): string {
    $t = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $t);
    $t = (string) preg_replace('~[\x00-\x09\x0B-\x1F\x7F]~u', '', $t);
    $t = (string) preg_replace("~\n{3,}~", "\n\n", $t);
    return trim($t);
}
function chat_item(array $m): array {
    return ['id' => (int) $m['id'], 'author' => $m['author'], 'who' => $m['author'] === 'manager' ? (trim((string) $m['who']) ?: 'Менеджер') : '',
        'text' => $m['text'], 'at' => $m['created_at'], 'time' => pn_kb_date(pn_kb_local($m['created_at']))];
}
// Переписка клиента по порядку; $after — только новее этого сообщения (опрос со страницы).
function chat_list(int $clientId, int $after = 0, int $limit = 200): array {
    $st = pn_db()->prepare('select * from chat_messages where client_id = ? and id > ? order by id desc limit ?');
    $st->execute([$clientId, $after, $limit]);
    return array_reverse($st->fetchAll());
}
function chat_unread_client(int $clientId): int {
    $st = pn_db()->prepare("select count(*) from chat_messages where client_id = ? and author = 'manager' and read_at is null"); $st->execute([$clientId]);
    return (int) $st->fetchColumn();
}
function chat_unread_admin(): int {
    try { return (int) pn_db()->query("select count(*) from chat_messages m join clients c on c.id = m.client_id where m.author = 'client' and m.read_at is null and c.deleted_at is null")->fetchColumn(); }
    catch (Throwable $e) { return 0; }                                           // до миграции 019
}
// Клиент открыл чат: ответы менеджеров и уведомления о них — прочитаны.
function chat_read_client(int $clientId, int $now): void {
    $at = gmdate('Y-m-d H:i:s', $now);
    pn_db()->prepare("update chat_messages set read_at = ? where client_id = ? and author = 'manager' and read_at is null")->execute([$at, $clientId]);
    pn_db()->prepare("update notifications set read_at = ? where client_id = ? and kind = 'chat' and read_at is null")->execute([$at, $clientId]);
}
function chat_read_admin(int $clientId, int $now): void {
    pn_db()->prepare("update chat_messages set read_at = ? where client_id = ? and author = 'client' and read_at is null")->execute([gmdate('Y-m-d H:i:s', $now), $clientId]);
}

// Сообщение клиента. Ответ для API: ok + item или error (empty|long|rate) с текстом для человека.
function chat_client_send(int $clientId, string $text, int $now): array {
    $fail = fn(string $e, string $m) => ['ok' => false, 'error' => $e, 'message' => $m];
    $t = chat_clean($text);
    if ($t === '') return $fail('empty', 'Напишите сообщение');
    if (mb_strlen($t) > PN_CHAT_MAX) return $fail('long', 'Слишком длинно — до ' . PN_CHAT_MAX . ' знаков. Разбейте на несколько сообщений');
    $db = pn_db();
    $st = $db->prepare("select count(*) from chat_messages where client_id = ? and author = 'client' and created_at > ?");
    $st->execute([$clientId, gmdate('Y-m-d H:i:s', $now - 3600)]);
    $cnt = (int) $st->fetchColumn(); $st->closeCursor();   // closeCursor: не держать «снимок» базы, пока ждём внешний сервис (иначе запись после — «database is locked», tests/snapshot_test.php)
    if ($cnt >= PN_CHAT_PER_HOUR) return $fail('rate', 'Много сообщений подряд — менеджер их уже видит и ответит. Если срочно — позвоните');
    $db->prepare("insert into chat_messages(client_id, author, text, created_at) values (?, 'client', ?, ?)")->execute([$clientId, $t, gmdate('Y-m-d H:i:s', $now)]);
    $id = (int) $db->lastInsertId();
    try { chat_to_managers($clientId, $id, $t); } catch (Throwable $e) { /* сообщение в базе и в админке; Telegram — не обязателен */ }
    $st = $db->prepare('select * from chat_messages where id = ?'); $st->execute([$id]);
    return ['ok' => true, 'item' => chat_item($st->fetch())];
}
// В рабочий чат Telegram: кто пишет и как ответить. Номер сообщения запоминаем — ответ на него уйдёт клиенту.
function chat_to_managers(int $clientId, int $msgId, string $text): void {
    $s = Repo::settingsAll(); $chat = tg_chat_norm((string) ($s['tg_chat_id'] ?? ''));
    if (trim((string) ($s['tg_token'] ?? '')) === '' || $chat === '') return;
    $st = pn_db()->prepare('select name, phone from clients where id = ?'); $st->execute([$clientId]); $c = $st->fetch() ?: []; $st->closeCursor();
    $who = trim((string) ($c['name'] ?? '')) ?: 'без имени';
    $msg = "💬 Чат кабинета — $who, " . pn_kb_phone_fmt((string) ($c['phone'] ?? '')) . "\n\n" . $text
        . "\n\nОтветьте на это сообщение («Ответить») — ответ придёт клиенту в кабинет. Вся переписка: " . pn_site_url($s) . "admin/chat/$clientId";
    [$code, $body] = tg_api('sendMessage', ['chat_id' => $chat, 'text' => $msg, 'disable_web_page_preview' => true]);
    $res = (json_decode((string) $body, true) ?: [])['result'] ?? []; $tid = (int) ($res['message_id'] ?? 0);
    $tchat = isset($res['chat']['id']) ? (string) $res['chat']['id'] : $chat;   // числовой id (в настройках может быть «@имя») — с ним приходят ответы
    if ($code === 200 && $tid > 0) pn_db()->prepare('update chat_messages set tg_chat = ?, tg_msg_id = ? where id = ?')->execute([$tchat, $tid, $msgId]);
}
// Ответ менеджера (админка — $userId, Telegram — $who). $replyTo — сообщение клиента в Telegram, на которое ответили (иначе — последнее).
// null — пустой текст или клиента нет / аккаунт удалён.
function chat_manager_send(int $clientId, string $text, string $who, int $now, int $userId = 0, int $replyTo = 0): ?int {
    $t = chat_clean($text);
    if ($t === '' || mb_strlen($t) > 4000) return null;
    $db = pn_db();
    $st = $db->prepare('select id from clients where id = ? and deleted_at is null'); $st->execute([$clientId]);
    if (!pn_val($st)) return null;
    $who = mb_substr(trim((string) pn_plain($who)), 0, 60);
    $db->prepare("insert into chat_messages(client_id, author, who, user_id, text, created_at) values (?, 'manager', ?, ?, ?, ?)")
        ->execute([$clientId, $who !== '' ? $who : null, $userId ?: null, $t, gmdate('Y-m-d H:i:s', $now)]);
    $id = (int) $db->lastInsertId();
    chat_read_admin($clientId, $now);                                            // ответили — значит, прочитали
    notify($clientId, 'chat', 'Ответ менеджера', ($who !== '' ? "$who: " : '') . mb_substr($t, 0, 300), '/kabinet/chat/', $now);
    try { chat_mark_answered($clientId, $replyTo); } catch (Throwable $e) {}
    return $id;
}
// 👍 под сообщением клиента в рабочем чате Telegram — «отвечено». Без доступа к реакциям Telegram просто откажет — не страшно.
function chat_mark_answered(int $clientId, int $replyTo): void {
    $st = pn_db()->prepare("select tg_chat, tg_msg_id from chat_messages where client_id = ? and author = 'client' and tg_msg_id is not null"
        . ($replyTo ? ' and tg_msg_id = ?' : '') . ' order by id desc limit 1');
    $st->execute($replyTo ? [$clientId, $replyTo] : [$clientId]);
    $m = pn_row($st);
    if ($m) tg_api('setMessageReaction', ['chat_id' => $m['tg_chat'], 'message_id' => (int) $m['tg_msg_id'], 'reaction' => [['type' => 'emoji', 'emoji' => '👍']]]);
}
// Ответ в рабочем чате Telegram на сообщение клиента (канал — channel_post, группа — message). true — дошло до клиента.
function chat_tg_reply(array $m, int $now): bool {
    $chat = (string) ($m['chat']['id'] ?? '');
    if ($chat === '' || !tg_is_lead_chat((array) $m['chat'])) return false;
    $to = (int) ($m['reply_to_message']['message_id'] ?? 0); $text = $m['text'] ?? null;
    if ($to <= 0 || !is_string($text) || trim($text) === '') return false;
    $st = pn_db()->prepare("select client_id from chat_messages where tg_chat in (?, ?) and tg_msg_id = ? and author = 'client' order by id desc limit 1");
    $st->execute([$chat, isset($m['chat']['username']) ? '@' . $m['chat']['username'] : $chat, $to]);   // старые записи — с «@имя» из настроек
    $cid = (int) pn_val($st);
    if ($cid <= 0) return false;
    $f = is_array($m['from'] ?? null) ? $m['from'] : [];
    $who = (string) ($m['author_signature'] ?? '') ?: trim((string) ($f['first_name'] ?? '') . ' ' . (string) ($f['last_name'] ?? ''));
    return chat_manager_send($cid, $text, $who, $now, 0, $to) !== null;
}

// ---- Админка: «Сообщения» ----
function pn_admin_chat(string $method, string $sub, array $post, array $files, array $u): array {
    $db = pn_db();
    if (ctype_digit($sub)) {
        $cid = (int) $sub;
        $st = $db->prepare('select * from clients where id = ?'); $st->execute([$cid]);
        $c = pn_row($st);
        if (!$c) throw new PnHttp(404, [], 'Нет такого клиента');
        if ($method === 'POST' && ($post['do'] ?? '') === 'reply') {
            $id = $c['deleted_at'] === null ? chat_manager_send($cid, (string) ($post['text'] ?? ''), '', pn_now(), (int) $u['id']) : null;
            if ($id === null) return pn_redirect("/admin/chat/$cid", $c['deleted_at'] === null ? 'Напишите текст ответа' : 'Аккаунт клиента удалён');
            audit('reply', 'chat', $cid);
            return pn_redirect("/admin/chat/$cid", 'Отправлено: клиент увидит ответ в кабинете и получит уведомление');
        }
        chat_read_admin($cid, pn_now());
        $st = $db->prepare('select m.*, u.login from chat_messages m left join users u on u.id = m.user_id where m.client_id = ? order by m.id');
        $st->execute([$cid]);
        return pn_admin_page('Сообщения', 'admin/chat_thread', ['active' => 'chat', 'c' => $c, 'items' => $st->fetchAll()]);
    }
    $rows = $db->query("select c.id, c.name, c.phone, m.text, m.author, m.created_at,
            (select count(*) from chat_messages x where x.client_id = c.id and x.author = 'client' and x.read_at is null) as unread
        from (select client_id, max(id) as mid from chat_messages group by client_id) l
        join chat_messages m on m.id = l.mid join clients c on c.id = l.client_id
        where c.deleted_at is null order by l.mid desc limit 300")->fetchAll();
    return pn_admin_page('Сообщения', 'admin/chat', ['active' => 'chat', 'rows' => $rows]);
}
