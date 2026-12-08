-- Уведомления клиентов кабинета (лента, Telegram, push), подписки Web Push, устройства iOS-приложения; отметки напоминаний о просмотре.
CREATE TABLE notifications (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  kind TEXT NOT NULL,
  title TEXT NOT NULL, body TEXT, link TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  read_at TEXT,
  sent_tg INTEGER NOT NULL DEFAULT 0,      -- 0 ждёт, 1 отправлено, 2 канала нет или выключен
  sent_push INTEGER NOT NULL DEFAULT 0,
  attempts INTEGER NOT NULL DEFAULT 0);
CREATE INDEX notifications_client ON notifications (client_id, id);
CREATE INDEX notifications_pending ON notifications (attempts, sent_tg, sent_push);
CREATE TABLE push_subscriptions (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  endpoint TEXT NOT NULL UNIQUE,
  ua TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  last_ok_at TEXT,
  failed INTEGER NOT NULL DEFAULT 0);
CREATE INDEX push_subscriptions_client ON push_subscriptions (client_id);
CREATE TABLE devices (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  platform TEXT NOT NULL,
  token TEXT NOT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT (datetime('now')));
ALTER TABLE leads ADD COLUMN reminded_1d INTEGER NOT NULL DEFAULT 0;
ALTER TABLE leads ADD COLUMN reminded_2h INTEGER NOT NULL DEFAULT 0;
