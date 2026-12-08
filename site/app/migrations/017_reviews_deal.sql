-- Отзывы клиентов по завершённой сделке (app/reviews.php): сделка, клиент, разрешение публиковать на сайте, время. Один отзыв на сделку.
ALTER TABLE reviews ADD COLUMN deal_id INTEGER;
ALTER TABLE reviews ADD COLUMN client_id INTEGER;
ALTER TABLE reviews ADD COLUMN allow_publish INTEGER NOT NULL DEFAULT 1;
ALTER TABLE reviews ADD COLUMN created_at TEXT;
CREATE UNIQUE INDEX reviews_deal ON reviews(deal_id) WHERE deal_id IS NOT NULL;
