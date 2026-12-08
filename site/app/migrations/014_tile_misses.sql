-- Промахи кэша плиток карты (app/tiles.php): лимит скачиваний с OSM с одного IP (хеш), строки старше 10 минут удаляются.
CREATE TABLE tile_misses (ip_hash TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX tile_misses_ip ON tile_misses(ip_hash, at);
