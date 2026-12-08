-- Подборки от менеджера (app/selections.php): ссылка /podborka/<token>/ для клиента. items — id квартир по порядку, liked — что клиент отметил.
CREATE TABLE selections (
  id INTEGER PRIMARY KEY,
  token TEXT NOT NULL UNIQUE,
  title TEXT NOT NULL,
  note TEXT,
  phone TEXT,
  client_id INTEGER REFERENCES clients(id) ON DELETE SET NULL,
  lead_id INTEGER,
  items TEXT NOT NULL DEFAULT '[]',
  liked TEXT NOT NULL DEFAULT '[]',
  user_id INTEGER,
  created_at TEXT NOT NULL,
  opened_at TEXT,
  views INTEGER NOT NULL DEFAULT 0
);
