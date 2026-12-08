-- Код из приложения-аутентификатора при входе в админку (app/totp.php): секрет base32 (пусто — выключен) и последний принятый шаг (повтор кода не проходит).
ALTER TABLE users ADD COLUMN totp_secret TEXT;
ALTER TABLE users ADD COLUMN totp_last INTEGER NOT NULL DEFAULT 0;
