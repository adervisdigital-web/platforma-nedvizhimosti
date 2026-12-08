-- Ответственный за заявку (админка: «Ответственный», фильтр «Мои»; Telegram «Взять в работу» — имя взявшего) и повтор: тот же телефон за 24 часа.
ALTER TABLE leads ADD COLUMN assigned_to INTEGER;
ALTER TABLE leads ADD COLUMN assigned_name TEXT;
ALTER TABLE leads ADD COLUMN dup_of INTEGER;
