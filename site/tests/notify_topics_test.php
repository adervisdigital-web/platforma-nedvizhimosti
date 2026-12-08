<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12, план улучшений №10: уведомления по темам. В профиле кабинета — переключатели: новое по поискам, цены и наличие в избранном, фото стройки,
// подборки, ответы менеджера. Выключенная тема остаётся в ленте кабинета, но в Telegram и на телефон не уходит. Служебные (просмотры, сделка,
// платежи) не выключаются.
function pn_nt_setup(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = time();
    foreach (['tg_token' => 'T', 'tg_chat_id' => '-100'] as $k => $v) pn_setting_set($k, $v);
    $GLOBALS['PN_HTTP'] = fn() => [200, '{"ok":true,"result":{"message_id":1}}'];
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    pn_db()->exec("update clients set tg_chat_id = '555', notify_tg = 1 where id = $id");
    ClientAuth::issueSession($id); $_COOKIE[ClientAuth::MARK] = '1';
    return $id;
}
function pn_nt_pref(array $body): array {
    $_SERVER['HTTP_X_CSRF'] = ClientAuth::csrf();
    [$c, , $b] = pn_route('POST', '/api/me/profile', $body);
    unset($_SERVER['HTTP_X_CSRF']); ClientAuth::reset();
    return [$c, json_decode($b, true) ?: []];
}
function pn_nt_tg(int $nid): int { return (int) pn_db()->query("select sent_tg from notifications where id = $nid")->fetchColumn(); }

pn_t('уведомления по темам: выключил «новое по поискам» — в ленте есть, в Telegram нет; служебные приходят; включил — снова приходят', function () {
    $c = pn_nt_setup();
    pn_eq(pn_nt_tg(notify($c, 'search', 'Новое по поиску', '', '/kvartiry/', pn_now())), 1, 'по умолчанию — приходит');
    [$code, $j] = pn_nt_pref(['topic_search' => 0]);
    pn_eq([$code, $j['off'] ?? null], [200, ['search']]);
    $n = notify($c, 'search', 'Новое по поиску', '', '/kvartiry/', pn_now());
    pn_eq(pn_nt_tg($n), 2, 'выключено — не в Telegram');
    pn_eq((int) pn_db()->query("select sent_push from notifications where id = $n")->fetchColumn(), 2, 'и не push');
    pn_ok(notify_unread($c) >= 2, 'в ленте кабинета — есть');
    pn_eq(pn_nt_tg(notify($c, 'viewing', 'Просмотр подтверждён', '', '/kabinet/zapisi/', pn_now())), 1, 'служебное — приходит');
    pn_eq(pn_nt_tg(notify($c, 'fav_price', 'Подешевела', '', '/', pn_now())), 1, 'другая тема — приходит');
    pn_nt_pref(['topic_search' => 1]);
    pn_eq(pn_nt_tg(notify($c, 'search', 'Новое', '', '/', pn_now())), 1, 'включил — снова приходит');
    pn_eq(pn_nt_pref(['topic_nonsense' => 0])[1]['off'] ?? null, [], 'неизвестная тема — игнор');
});
pn_t('уведомления по темам: в профиле — переключатели тем, выключенная — без галочки', function () {
    $c = pn_nt_setup();
    pn_nt_pref(['topic_progress' => 0]);
    $h = pn_route('GET', '/kabinet/profil/')[2];
    foreach (['search', 'fav', 'progress', 'selection', 'chat'] as $k) pn_ok(str_contains($h, "data-kb-pref=\"topic_$k\""), "тема $k");
    pn_ok(preg_match('~data-kb-pref="topic_progress"(?![^>]*checked)~', $h) === 1 && preg_match('~data-kb-pref="topic_search"[^>]*checked~', $h) === 1, 'состояние');
});
