-- История цен и снятых с продажи квартир (app/pricewatch.php). Пишут триггеры базы — ловят и загрузку фидов, и правки в админке.
-- handled — клиентам с квартирой в избранном уже сообщили (или сообщать нечего).
CREATE TABLE price_history (
  id INTEGER PRIMARY KEY,
  apartment_id INTEGER NOT NULL,
  old_price INTEGER NOT NULL,
  new_price INTEGER NOT NULL,
  at TEXT NOT NULL DEFAULT (datetime('now')),
  handled INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX price_history_a ON price_history(apartment_id, at);
CREATE TRIGGER apartments_price_hist AFTER UPDATE OF price ON apartments WHEN new.price <> old.price
BEGIN
  INSERT INTO price_history(apartment_id, old_price, new_price) VALUES (new.id, old.price, new.price);
END;
-- снята с продажи (опубликованная стала скрытой или удалена): что это была за квартира — для ссылки на похожие
CREATE TABLE apt_off (
  apartment_id INTEGER PRIMARY KEY,
  rooms INTEGER, area REAL, price INTEGER, complex_id INTEGER, district TEXT, market TEXT,
  at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TRIGGER apartments_off AFTER UPDATE OF published ON apartments WHEN old.published = 1 AND new.published = 0
BEGIN
  INSERT OR REPLACE INTO apt_off(apartment_id, rooms, area, price, complex_id, district, market) VALUES (new.id, new.rooms, new.area, new.price, new.complex_id, new.district, new.market);
END;
CREATE TRIGGER apartments_del AFTER DELETE ON apartments WHEN old.published = 1
BEGIN
  INSERT OR REPLACE INTO apt_off(apartment_id, rooms, area, price, complex_id, district, market) VALUES (old.id, old.rooms, old.area, old.price, old.complex_id, old.district, old.market);
END;
