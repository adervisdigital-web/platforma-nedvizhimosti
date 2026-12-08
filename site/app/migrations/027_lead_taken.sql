-- Когда заявку взяли в работу (app/funnel.php): «ответили за 15 минут» в воронке и сводке. Пишут админка (статус «в работе») и Telegram («Взять в работу»).
ALTER TABLE leads ADD COLUMN taken_at TEXT;
