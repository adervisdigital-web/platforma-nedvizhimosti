-- Личный кабинет: клиенты, их сессии, ожидание входа и одноразовые коды, избранное; поля заявок для записей на просмотр.
CREATE TABLE clients (
  id INTEGER PRIMARY KEY,
  phone TEXT NOT NULL UNIQUE,
  name TEXT, email TEXT,
  tg_user_id INTEGER, tg_chat_id INTEGER,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  last_login_at TEXT,
  consent_at TEXT, consent_ver TEXT,
  deleted_at TEXT,
  notify_tg INTEGER NOT NULL DEFAULT 1,
  notify_push INTEGER NOT NULL DEFAULT 1);
CREATE INDEX clients_tg ON clients (tg_user_id);
CREATE TABLE client_sessions (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  created_at INTEGER NOT NULL, last_seen_at INTEGER NOT NULL, expires_at INTEGER NOT NULL,
  ua TEXT);
CREATE INDEX client_sessions_client ON client_sessions (client_id);
CREATE TABLE login_tokens (
  id INTEGER PRIMARY KEY,
  phone TEXT NOT NULL,
  channel TEXT NOT NULL CHECK (channel IN ('tg','manager','call','sms','code')),
  token TEXT UNIQUE, code_hash TEXT,
  state TEXT NOT NULL DEFAULT 'pending' CHECK (state IN ('pending','confirmed','used','expired')),
  attempts INTEGER NOT NULL DEFAULT 0,
  client_id INTEGER, tg_user_id INTEGER, ip_hash TEXT,
  consent INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL, expires_at INTEGER NOT NULL);
CREATE INDEX login_tokens_phone ON login_tokens (phone, created_at);
CREATE INDEX login_tokens_ip ON login_tokens (ip_hash, created_at);
CREATE TABLE favorites (
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  item_type TEXT NOT NULL CHECK (item_type IN ('apartment','house')),
  item_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  PRIMARY KEY (client_id, item_type, item_id));
ALTER TABLE leads ADD COLUMN client_id INTEGER;
ALTER TABLE leads ADD COLUMN viewing_at TEXT;
ALTER TABLE leads ADD COLUMN canceled_at TEXT;
CREATE INDEX leads_client ON leads (client_id);
