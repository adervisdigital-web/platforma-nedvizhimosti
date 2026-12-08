-- Выгрузки: кроме фидов Яндекс.Недвижимости — фиды Авито и Циана, таблицы CSV/Excel; файл вместо ссылки; только Екатеринбург.
ALTER TABLE feeds ADD COLUMN only_ekb INTEGER NOT NULL DEFAULT 1;   -- квартиры из других городов не загружаем
ALTER TABLE feeds ADD COLUMN file TEXT;                              -- загруженный файл (data/private/feeds/…), если нет ссылки
ALTER TABLE feeds ADD COLUMN format TEXT;                            -- формат последней загрузки: yandex, avito, cian, csv, xlsx
