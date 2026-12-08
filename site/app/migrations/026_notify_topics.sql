-- Уведомления по темам (app/notify.php, PN_NOTIFY_TOPICS): выключенные клиентом темы — JSON-список. В ленте кабинета остаются, во внешние каналы — нет.
ALTER TABLE clients ADD COLUMN notify_off TEXT NOT NULL DEFAULT '[]';
