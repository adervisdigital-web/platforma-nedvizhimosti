<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/deals_test.php';   // pn_deal_fixture(), pn_as_client(), pn_as_manager()
// 04.12, «что улучшить» №5: чат с менеджером в кабинете и приложении. Клиент пишет в /kabinet/chat/ → сообщение в базе и в рабочем чате
// Telegram; менеджер отвечает в админке («Сообщения») или прямо в Telegram ответом на сообщение бота → ответ в кабинете + уведомление.
const PN_CH_CHAT = '-1005550000001';
function pn_ch_tg(): void {
    foreach (['tg_token' => 'T', 'tg_chat_id' => PN_CH_CHAT] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP_LOG'] = [];
    $GLOBALS['PN_HTTP'] = function ($m, $url, $h, $body) {
        $GLOBALS['PN_HTTP_LOG'][] = [basename((string) $url), json_decode((string) $body, true)];
        return [200, '{"ok":true,"result":{"message_id":' . (500 + count($GLOBALS['PN_HTTP_LOG'])) . '}}'];
    };
}
function pn_ch_calls(string $method): array { return array_values(array_map(fn($x) => $x[1], array_filter($GLOBALS['PN_HTTP_LOG'] ?? [], fn($x) => $x[0] === $method))); }
function pn_ch_post(string $text): array {
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    [$code, , $b] = pn_route('POST', '/api/me/chat', ['text' => $text]);
    unset($_SERVER['HTTP_X_CSRF']);
    return [$code, json_decode($b, true) ?: []];
}
function pn_ch_get(int $after = 0): array { [$c, , $b] = pn_route('GET', '/api/me/chat' . ($after ? "?after=$after" : '')); return [$c, json_decode($b, true) ?: []]; }
function pn_ch_rows(): array { return pn_db()->query('select * from chat_messages order by id')->fetchAll(); }

pn_t('чат: клиент пишет — сообщение в базе и в рабочем чате Telegram (имя, телефон, как ответить); пустое и длинное — нет', function () {
    [$a] = pn_deal_fixture(); pn_ch_tg();
    pn_db()->prepare("update clients set name = 'Анна' where id = ?")->execute([$a]);
    pn_as_client($a);
    [$c, $j] = pn_ch_post("Здравствуйте! <b>Квартира</b> на Академическом\nещё свободна?");
    pn_eq([$c, $j['ok'] ?? false], [200, true]);
    $r = pn_ch_rows()[0];
    pn_eq([(int) $r['client_id'], $r['author'], $r['text']], [$a, 'client', "Здравствуйте! <b>Квартира</b> на Академическом\nещё свободна?"], 'как написал (экранируется при показе)');
    $tg = pn_ch_calls('sendMessage');
    pn_eq(count($tg), 1);
    pn_eq($tg[0]['chat_id'], PN_CH_CHAT);
    pn_ok(str_contains($tg[0]['text'], 'Анна') && str_contains($tg[0]['text'], '+7 (912) 345-67-89') && str_contains($tg[0]['text'], 'ещё свободна?')
        && str_contains($tg[0]['text'], 'Ответить'), $tg[0]['text']);
    pn_eq((int) $r['tg_msg_id'], 501, 'номер сообщения в Telegram — для ответа');
    pn_eq(pn_ch_post('   ')[0], 400, 'пустое');
    pn_eq(pn_ch_post(str_repeat('а', 2001))[0], 400, 'длиннее 2000');
    $_COOKIE = []; ClientAuth::reset();
    pn_eq(pn_route('POST', '/api/me/chat', ['text' => 'x'])[0], 401, 'гость');
});
pn_t('чат: не больше 20 сообщений в час от клиента', function () {
    [$a] = pn_deal_fixture(); pn_as_client($a);
    for ($i = 0; $i < 20; $i++) pn_ch_post("вопрос $i");
    [$c, $j] = pn_ch_post('ещё один');
    pn_eq([$c, $j['error'] ?? ''], [429, 'rate']);
    $GLOBALS['PN_NOW'] += 3601;
    pn_eq(pn_ch_post('через час')[0], 200);
});
pn_t('чат: менеджер отвечает в админке — ответ у клиента, уведомление со ссылкой на чат, в Telegram — отметка «отвечено»; прочитано', function () {
    [$a, $b] = pn_deal_fixture(); pn_ch_tg(); pn_as_client($a);
    pn_ch_post('Можно ипотеку без взноса?');
    pn_as_manager();
    [$c, , $h] = pn_route('GET', '/admin/chat');
    pn_ok($c === 200 && str_contains($h, 'Можно ипотеку без взноса?') && str_contains($h, "/admin/chat/$a"), 'список переписок');
    pn_ok(str_contains(pn_route('GET', '/admin/overview')[2], 'cp-nav-chat'), 'пункт меню');
    [$c, , $h] = pn_route('GET', "/admin/chat/$a");
    pn_ok($c === 200 && str_contains($h, 'name="text"'), 'переписка и форма');
    pn_ok(pn_db()->query("select read_at from chat_messages where author = 'client'")->fetchColumn() !== null, 'открыл — прочитано');
    [$c] = pn_route('POST', "/admin/chat/$a", ['do' => 'reply', 'text' => 'Да, есть программы с взносом от 0 %. Позвоню вам.', '_csrf' => csrf_token()]);
    pn_eq($c, 302);
    $m = pn_db()->query("select * from chat_messages where author = 'manager'")->fetch();
    pn_eq([(int) $m['client_id'], $m['text']], [$a, 'Да, есть программы с взносом от 0 %. Позвоню вам.']);
    $n = pn_db()->query("select * from notifications where kind = 'chat'")->fetch();
    pn_eq([(int) $n['client_id'], $n['link']], [$a, '/kabinet/chat/']);
    pn_ok(str_contains($n['body'], 'программы с взносом'), $n['body']);
    $re = pn_ch_calls('setMessageReaction');
    pn_eq([count($re), $re[0]['message_id'] ?? 0, $re[0]['chat_id'] ?? ''], [1, 501, PN_CH_CHAT], 'отметка под сообщением клиента');
    pn_eq(pn_route('POST', '/admin/chat/99999', ['do' => 'reply', 'text' => 'x', '_csrf' => csrf_token()])[0], 404, 'нет такого клиента');
    pn_as_client($a);
    [$c, $j] = pn_ch_get();
    pn_eq([$c, count($j['items']), $j['items'][1]['author'], $j['items'][1]['who']], [200, 2, 'manager', 'Менеджер']);
    pn_ok(pn_db()->query("select read_at from chat_messages where author = 'manager'")->fetchColumn() !== null, 'клиент прочитал');
    pn_eq(count(pn_ch_get((int) $j['items'][1]['id'])[1]['items']), 0, 'after — только новые');
    pn_as_client($b);
    pn_eq(count(pn_ch_get()[1]['items']), 0, 'чужую переписку не видно');
});
pn_t('чат: ответ прямо в Telegram (канал — подпись автора, группа — имя) доходит до клиента; чужой чат, не-ответ и не текст — мимо', function () {
    [$a] = pn_deal_fixture(); pn_ch_tg(); pn_as_client($a);
    pn_ch_post('Когда сдача дома?');
    $tgId = (int) pn_ch_rows()[0]['tg_msg_id'];
    $post = fn(array $over) => tg_handle_update(['update_id' => 1, 'channel_post' => array_merge(['message_id' => 900, 'chat' => ['id' => (int) PN_CH_CHAT, 'type' => 'channel'],
        'text' => 'Во втором квартале 2027 года.', 'reply_to_message' => ['message_id' => $tgId]], $over)], pn_now());
    $post(['chat' => ['id' => -1001112223334, 'type' => 'channel']]);
    $post(['reply_to_message' => null]);
    $post(['text' => null, 'photo' => [['file_id' => 'x']]]);
    $post(['reply_to_message' => ['message_id' => 12345]]);
    pn_eq(count(pn_ch_rows()), 1, 'ничего лишнего');
    $post(['author_signature' => 'Артём']);
    $m = pn_db()->query("select * from chat_messages where author = 'manager'")->fetch();
    pn_eq([(int) $m['client_id'], $m['who'], $m['text']], [$a, 'Артём', 'Во втором квартале 2027 года.']);
    pn_eq((int) pn_db()->query("select count(*) from notifications where kind = 'chat'")->fetchColumn(), 1);
    pn_setting_set('tg_chat_id', '-1009998887776');                              // чат менеджеров сменили на группу
    $reply = fn(int $to) => tg_handle_update(['update_id' => 2, 'message' => ['message_id' => 901, 'chat' => ['id' => -1009998887776, 'type' => 'supergroup'],
        'from' => ['id' => 42, 'first_name' => 'Саша'], 'text' => 'И ключи сразу.', 'reply_to_message' => ['message_id' => $to]]], pn_now());
    pn_as_client($a); pn_ch_post('А ключи?');
    $reply($tgId);
    pn_eq((int) pn_db()->query("select count(*) from chat_messages where author = 'manager'")->fetchColumn(), 1, 'номер сообщения из прежнего чата — не наш');
    $reply((int) pn_db()->query("select tg_msg_id from chat_messages where author = 'client' order by id desc")->fetchColumn());
    $who = pn_db()->query("select who from chat_messages where author = 'manager' order by id desc")->fetchColumn();
    pn_eq($who, 'Саша', 'группа: имя из Telegram');
    pn_ok(in_array('channel_post', PN_TG_UPDATES, true), 'бот получает сообщения канала');
});
pn_t('чат: страница кабинета (текст экранирован, форма), вход на главной кабинета, счётчик непрочитанного; удаление аккаунта стирает переписку', function () {
    [$a] = pn_deal_fixture(); pn_as_client($a);
    pn_ch_post('<img src=x onerror=alert(1)> вопрос');
    chat_manager_send($a, 'Ответ <script>alert(1)</script>', 'Артём', pn_now(), 0);
    [$c, , $h] = pn_route('GET', '/kabinet/');
    pn_ok(str_contains($h, 'href="/kabinet/chat/"') && str_contains($h, 'data-kb-chat-n'), 'главная кабинета: «Написать в чат» и счётчик');
    [$c, , $h] = pn_route('GET', '/kabinet/chat/');
    pn_ok($c === 200 && str_contains($h, 'data-kb-chat') && str_contains($h, 'name="text"'), 'страница чата');
    pn_ok(!str_contains($h, '<script>alert(1)') && str_contains($h, '&lt;script&gt;'), 'ответ экранирован');
    pn_ok(!str_contains($h, '<img src=x'), 'теги клиента вырезаны');
    pn_eq((int) pn_db()->query("select count(*) from notifications where kind = 'chat' and read_at is null")->fetchColumn(), 0, 'открыл чат — уведомления о нём прочитаны');
    ClientAuth::delete($a, pn_now());
    pn_eq((int) pn_db()->query("select count(*) from chat_messages where client_id = $a")->fetchColumn(), 0);
});
pn_t('чат: в политике ПДн — переписка с менеджером и её передача в Telegram', function () {
    $h = pn_render('privacy_text', ['s' => Repo::settingsAll(), 'base' => '']);
    pn_ok(str_contains($h, 'Чат с менеджером') && str_contains($h, 'сообщения из чата'), 'раздел и передача');
});
