-- Ход строительства ЖК (app/progress.php): отчёт за месяц — что сделано и фото. notified — клиентам с квартирой ЖК в избранном уже сообщили.
CREATE TABLE complex_progress (
  id INTEGER PRIMARY KEY,
  complex_id INTEGER NOT NULL REFERENCES complexes(id) ON DELETE CASCADE,
  period TEXT NOT NULL,
  note TEXT,
  photos TEXT NOT NULL DEFAULT '[]',
  published INTEGER NOT NULL DEFAULT 0,
  notified INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX complex_progress_c ON complex_progress(complex_id, period);
