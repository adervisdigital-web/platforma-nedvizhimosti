-- Вход через бота с кодом: канал confirm (код после «Поделиться номером») и состояние code у ссылки на бота
-- (номер подтверждён, ждём код на сайте). SQLite не меняет CHECK на месте — таблица пересобирается с теми же данными.
CREATE TABLE login_tokens_new (
  id INTEGER PRIMARY KEY,
  phone TEXT NOT NULL,
  channel TEXT NOT NULL CHECK (channel IN ('tg','manager','call','sms','code','confirm')),
  token TEXT UNIQUE, code_hash TEXT,
  state TEXT NOT NULL DEFAULT 'pending' CHECK (state IN ('pending','confirmed','code','used','expired')),
  attempts INTEGER NOT NULL DEFAULT 0,
  client_id INTEGER, tg_user_id INTEGER, ip_hash TEXT,
  consent INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL, expires_at INTEGER NOT NULL,
  ua TEXT);
INSERT INTO login_tokens_new (id, phone, channel, token, code_hash, state, attempts, client_id, tg_user_id, ip_hash, consent, created_at, expires_at, ua)
  SELECT id, phone, channel, token, code_hash, state, attempts, client_id, tg_user_id, ip_hash, consent, created_at, expires_at, ua FROM login_tokens;
DROP TABLE login_tokens;
ALTER TABLE login_tokens_new RENAME TO login_tokens;
CREATE INDEX login_tokens_phone ON login_tokens (phone, created_at);
CREATE INDEX login_tokens_ip ON login_tokens (ip_hash, created_at);
