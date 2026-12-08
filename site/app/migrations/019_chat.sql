-- Чат клиента с менеджером (app/chat.php): сообщения клиента и ответы менеджеров. tg_chat + tg_msg_id — сообщение клиента в рабочем чате Telegram
-- (ответ на него там же уходит клиенту). read_at — прочитано другой стороной. user_id — кто ответил из админки, who — имя из Telegram.
CREATE TABLE chat_messages (
  id INTEGER PRIMARY KEY,
  client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
  author TEXT NOT NULL CHECK (author IN ('client', 'manager')),
  who TEXT,
  user_id INTEGER,
  text TEXT NOT NULL,
  created_at TEXT NOT NULL,
  read_at TEXT,
  tg_chat TEXT,
  tg_msg_id INTEGER
);
CREATE INDEX chat_client ON chat_messages(client_id, id);
CREATE INDEX chat_tg ON chat_messages(tg_chat, tg_msg_id) WHERE tg_msg_id IS NOT NULL;
