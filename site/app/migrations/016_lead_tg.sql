-- Заявка в канале менеджеров: номер сообщения (кнопка «Взять в работу» меняется на «✅ В работе — Имя», напоминание — ответом на него)
-- и отметка, что напоминание «15 минут никто не взял» уже было (lead_sla_run).
ALTER TABLE leads ADD COLUMN tg_msg_id INTEGER;
ALTER TABLE leads ADD COLUMN sla_reminded INTEGER NOT NULL DEFAULT 0;
