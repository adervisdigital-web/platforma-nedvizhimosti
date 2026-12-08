-- Поиск с оповещениями (app/searches.php): условия каталога клиента (подборка + параметры фильтра) и квартиры, которые он уже видел, с ценой.
CREATE TABLE saved_searches (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  path TEXT NOT NULL,
  query TEXT NOT NULL DEFAULT '',
  title TEXT NOT NULL,
  seen TEXT NOT NULL DEFAULT '{}',
  created_at TEXT NOT NULL,
  notified_at TEXT
);
CREATE UNIQUE INDEX saved_searches_uq ON saved_searches(client_id, path, query);
