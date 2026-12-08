<?php
// Отзыв после сделки (04.12, «что улучшить» №6): менеджер завершает сделку → клиенту уведомление «Как всё прошло?» → форма в кабинете
// (/kabinet/sdelka/<id>/otzyv/) → отзыв в таблице reviews скрытым (published = 0) на проверку, в канал менеджеров — сообщение.
// На сайт выходит, только если клиент разрешил (allow_publish) и менеджер опубликовал в админке. Один отзыв на сделку.
const PN_REVIEW_TOPIC = ['kvartira' => 'apartment', 'remont' => 'renovation', 'dom' => 'house'];

function deal_review_get(int $dealId): ?array {
    $st = pn_db()->prepare('select * from reviews where deal_id = ?'); $st->execute([$dealId]);
    return $st->fetch() ?: null;
}
// Сделка перешла в «завершена» (админка): попросить отзыв. Повторное сохранение «завершена» — не повод для второго уведомления.
function deal_on_done(int $dealId): void {
    $d = deal_get($dealId);
    if (!$d || deal_review_get($dealId)) return;
    $st = pn_db()->prepare("select count(*) from notifications where client_id = ? and kind = 'review_ask' and link = ?");
    $link = "/kabinet/sdelka/$dealId/otzyv/"; $st->execute([(int) $d['client_id'], $link]);
    if ((int) pn_val($st) > 0) return;
    notify((int) $d['client_id'], 'review_ask', 'Сделка завершена — как всё прошло?', 'Оцените нашу работу: это займёт минуту и поможет другим выбрать.', $link, pn_now());
}
// Сохранить отзыв клиента. Ответ: ['ok' => true] или ['ok' => false, 'error' => not_found|already|rating|text, 'message' => …].
function deal_review_save(int $clientId, int $dealId, array $in, int $now): array {
    $fail = fn(string $e, string $m) => ['ok' => false, 'error' => $e, 'message' => $m];
    $d = deal_get($dealId, $clientId);
    if (!$d || $d['status'] !== 'done') return $fail('not_found', 'Сделка не найдена или ещё не завершена');
    if (deal_review_get($dealId)) return $fail('already', 'Отзыв по этой сделке уже есть — спасибо!');
    $rating = filter_var($in['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    if ($rating === false) return $fail('rating', 'Поставьте оценку от 1 до 5');
    $text = trim((string) preg_replace('~\s+~u', ' ', strip_tags((string) ($in['text'] ?? ''))));
    if (mb_strlen($text) < 10 || mb_strlen($text) > 1500) return $fail('text', 'Напишите пару предложений — от 10 до 1500 знаков');
    $st = pn_db()->prepare('select name from clients where id = ?'); $st->execute([$clientId]);
    $name = mb_substr(trim(strip_tags((string) ($in['name'] ?? ''))), 0, 60) ?: (mb_substr(trim((string) pn_val($st)), 0, 60) ?: 'Клиент');
    $allow = !empty($in['publish']) ? 1 : 0;
    pn_db()->prepare('insert into reviews(name, text, about, rating, topic, is_demo, published, sort, deal_id, client_id, allow_publish, created_at) values (?,?,?,?,?,0,0,0,?,?,?,?)')
        ->execute([$name, $text, mb_substr((string) $d['title'], 0, 100), $rating, PN_REVIEW_TOPIC[$d['kind']] ?? null, $dealId, $clientId, $allow, gmdate('Y-m-d H:i:s', $now)]);
    $s = Repo::settingsAll();
    if (!empty($s['tg_token']) && !empty($s['tg_chat_id']))
        tg_send((string) $s['tg_chat_id'], "Новый отзыв по сделке №$dealId «{$d['title']}»: " . str_repeat('★', $rating) . str_repeat('☆', 5 - $rating)
            . ($allow ? '' : ' (клиент не разрешил публиковать)') . ". Проверьте и опубликуйте: Админка → Отзывы.");
    return ['ok' => true];
}
