-- Подборки: о каких квартирах менеджерам уже написали «понравилась» (app/selections.php). Снять и снова поставить отметку — нового
-- сообщения нет: иначе по ссылке можно засыпать рабочий чат и задержать настоящие заявки (лимит Telegram ~20 сообщений в минуту на группу).
ALTER TABLE selections ADD COLUMN liked_sent TEXT NOT NULL DEFAULT '[]';
UPDATE selections SET liked_sent = liked;
