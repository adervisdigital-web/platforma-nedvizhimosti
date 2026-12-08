-- Сделки клиентов кабинета: этапы, документы и акты (файлы вне public), график платежей.
CREATE TABLE deals (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id),
  kind TEXT NOT NULL CHECK (kind IN ('kvartira','remont','dom')),
  title TEXT NOT NULL,
  object_ref TEXT, address TEXT,
  manager_id INTEGER,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','done','canceled')),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX deals_client ON deals (client_id);
CREATE TABLE deal_stages (
  id INTEGER PRIMARY KEY,
  deal_id INTEGER NOT NULL REFERENCES deals(id) ON DELETE CASCADE,
  ord INTEGER NOT NULL DEFAULT 0,
  title TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'plan' CHECK (status IN ('plan','work','done')),
  date_plan TEXT, date_done TEXT, note TEXT);
CREATE INDEX deal_stages_deal ON deal_stages (deal_id, ord);
CREATE TABLE deal_files (
  id INTEGER PRIMARY KEY,
  deal_id INTEGER NOT NULL REFERENCES deals(id) ON DELETE CASCADE,
  stage_id INTEGER,
  kind TEXT NOT NULL CHECK (kind IN ('contract','estimate','plan','act','other')),
  title TEXT NOT NULL, path TEXT NOT NULL, size INTEGER NOT NULL, mime TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  uploaded_by INTEGER,
  act_state TEXT CHECK (act_state IN ('pending','confirmed')),
  confirmed_at TEXT, confirmed_ip_hash TEXT);
CREATE INDEX deal_files_deal ON deal_files (deal_id);
CREATE TABLE payments (
  id INTEGER PRIMARY KEY,
  deal_id INTEGER NOT NULL REFERENCES deals(id) ON DELETE CASCADE,
  due_date TEXT NOT NULL,
  amount INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'plan' CHECK (status IN ('plan','paid')),
  paid_at TEXT, note TEXT,
  reminded_3d INTEGER NOT NULL DEFAULT 0, reminded_0d INTEGER NOT NULL DEFAULT 0);
CREATE INDEX payments_deal ON payments (deal_id, due_date);
