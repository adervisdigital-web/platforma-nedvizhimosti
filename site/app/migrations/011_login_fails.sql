-- Неудачные проверки кода входа по IP (хеш): лимит подбора кода не только на номер, но и на адрес. Строки старше суток удаляются.
CREATE TABLE login_fails (id INTEGER PRIMARY KEY, ip_hash TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX login_fails_ip ON login_fails(ip_hash, at);
