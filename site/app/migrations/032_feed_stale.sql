-- Выгрузка не загружается 3 дня — её квартиры снимаются с сайта (старые цены не показываем), в Telegram — сообщение; загрузилась — квартиры возвращаются.
ALTER TABLE feeds ADD COLUMN stale_at TEXT;                                  -- когда квартиры сняты из-за сбоя; NULL — выгрузка в порядке
ALTER TABLE feeds ADD COLUMN stale_told INTEGER NOT NULL DEFAULT 0;         -- сообщение о снятии ушло в Telegram (не ушло — повторим при следующей попытке)
ALTER TABLE apartments ADD COLUMN feed_stale_hid INTEGER NOT NULL DEFAULT 0; -- квартиру менеджер включил сам, а сбой её скрыл — вернуть при восстановлении
