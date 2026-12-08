# Личный кабинет, PWA и приложения — план работ

> **Для исполнителей-агентов:** обязательный навык — superpowers:subagent-driven-development (рекомендуется) или superpowers:executing-plans. Задачи выполняются по одной, шаги отмечаются чекбоксами (`- [ ]`).

**Цель:** к 10.12.2026 сделать на PHP-сайте:

- настоящий личный кабинет клиента;
- PWA;
- сборки приложения для RuStore и Google Play;
- проект приложения для App Store.

**Архитектура.**
- Кабинет — часть сайта `site/`: PHP 8.2+, SQLite, без фреймворков.
- Страницы `/kabinet/*` собирает сервер. Действия идут через JSON `/api/me/*`.
- Вход: Telegram-бот с кнопкой «Поделиться номером» и одноразовые коды.
- Уведомления — очередь в базе. Каналы:
  - лента в кабинете;
  - Telegram;
  - Web Push без содержимого, ключи VAPID, подпись ES256 через openssl;
  - APNs для iOS.
- Магазины получают тонкие оболочки: TWA через Bubblewrap и Capacitor.
- Адрес сайта везде берётся из настройки `domain`.

**Стек:**

| Где | Что |
|---|---|
| Сайт | PHP 8.2+ (PDO SQLite, openssl, curl), чистый JS без сборщика, Service Worker |
| Android | Bubblewrap CLI: Node 24 есть, JDK 17 Bubblewrap ставит сам |
| iOS | Capacitor и GitHub Actions на macOS |
| Инструменты в `tools/` | Python 3 |

**Спецификация:** `docs/superpowers/specs/2026-12-01-kabinet-pwa-app-design.md`

## Глобальные ограничения

**Код и данные.**
- База — SQLite через `pn_db()`. Composer, фреймворки и сборщики на сайте не используем.
- Новые модули — `site/app/*.php`, `bootstrap.php` подключает их сам. Миграции — `site/app/migrations/NNN_*.sql`.
- В спецификации одна миграция 006. Здесь их три — 006, 007, 008, — чтобы каждая задача владела своими таблицами.
- Домен в код не зашиваем. Абсолютный адрес — только через `pn_site_url(Repo::settingsAll())`, это настройка `domain`.
- Телефон в базе хранится в формате `phone_norm()`: `+7XXXXXXXXXX`.
- Время — только `pn_now()`, тесты подменяют `$GLOBALS['PN_NOW']`. Часовой пояс `Asia/Yekaterinburg` уже задан в `bootstrap.php`.
- Внешние запросы — только `pn_http()`, тесты подменяют `$GLOBALS['PN_HTTP']`. Тайм-ауты 3/6 с.
- Новые настройки закрыты для публичного API по умолчанию: открыто только то, что есть в белом списке `PN_PUBLIC_SETTINGS`.

**Вход.**
- Код — 6 цифр.
- Токен Telegram — 32 байта в base64url, это 43 символа. Живёт 600 с.
- Код в Telegram живёт 600 с, код менеджера — 86 400 с.
- Не больше 5 попыток ввода кода.
- Начать вход можно не чаще 5 раз в час на номер и 20 раз в час на IP.
- В базе хранятся только хеши: коды — `pn_hmac`, токены сессий — sha256.
- Сессия — cookie `pn_client` (httpOnly, SameSite=Lax, Secure при HTTPS). Живёт 90 дней с последнего визита.

**Безопасность.**
- `/kabinet/*` и `/api/me/*` отдаются:
  - со строгой CSP, как у `/admin`: `script-src 'self'`, без встроенных скриптов;
  - с `Cache-Control: no-store`;
  - с `X-Robots-Tag: noindex`.
- POST в `/api/me/*` требует заголовок `X-CSRF`. Исключение — `login/*`.
- Файлы сделок:
  - PDF, JPG или PNG до 20 МБ;
  - лежат в `site/data/private/deals/<deal_id>/` под случайными именами;
  - отдаются только через PHP.

**Интерфейс.**
- Тексты — по-русски, коротко, без неподтверждённых обещаний.
- Кнопки с белым текстом — `#D83C24`, акценты — `#F5553C`.
- Поля ввода на телефоне не меньше 16 px, кнопки не меньше 44 px, контраст текста не ниже 4.5:1, иконки — SVG.
- Новые CSS-классы — с префиксом `kb-`. Уже заняты: `.plan`, `.t`, `.w`, `.cur`, `.done`, `.on`, `.after`, `.devs`.
- Витрина `10_Сайт/` (`php site/build.php`) остаётся демо: старый манифест и демо `kabinet.html`, настоящего кабинета нет.
- JS главной правится в `site/src/js/*`, после этого — `php site/app/cli.php bundle`. `site/tools/split_proto.py` не запускать.

**Процесс.**
- Тесты: `C:/tools/php/php.exe site/tests/run.php`. Проходят все, сейчас их 137.
- Работа идёт в ветке `kabinet-app`. Коммиты по-русски, в конце строка `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Push — только с разрешения пользователя.
- Рабочую базу `site/data/site.sqlite` в проверках не трогать, только её копии.

## Что проверить отдельно (Review Focus)

1. **Telegram недоступен с хостинга.** Вход не висит дольше ~6 с. Страница предлагает код от менеджера (задача 2).
2. **Формат номера из Telegram.** Номер приходит без «+» (`79655002918`) или с «8». После `phone_norm` он совпадает с номером, введённым на сайте (задача 2).
3. **Повторные действия.** Второй опрос статуса не выдаёт вторую сессию. Повторное «Подтверждаю» по акту возвращает `already` (задачи 2 и 5).
4. **Подмена номеров в адресе.** Клиент Б не получает сделку, файл, платёж или уведомление клиента А (задачи 5 и 6).
5. **Адрес push-подписки.** Принимается только https и только на известных push-сервисах. Иначе через подписку сервер можно заставить ходить на любые адреса (задача 7).

## Файлы

```
site/app/migrations/006_clients.sql   clients, client_sessions, login_tokens, favorites, новые поля leads (задача 1)
site/app/migrations/007_deals.sql     deals, deal_stages, deal_files, payments (задача 5)
site/app/migrations/008_notify.sql    notifications, push_subscriptions, devices, напоминания в leads (задача 6)
site/app/client_auth.php              ClientAuth, pn_set_cookie, pn_app_secret, pn_hmac (1), удаление (8)
site/app/client_login.php             login_* (2)
site/app/tg_bot.php                   tg_send, tg_webhook, tg_webhook_set (2, 9)
site/app/cabinet.php                  pn_cabinet_route, pn_api_me, fav_*, viewing_* (3, 4, 5, 6, 7, 8)
site/app/deals.php                    сделки, этапы, файлы, акты, платежи (5)
site/app/notify.php                   notify*, reminders_run (6)
site/app/push.php                     VAPID, push_send, push_subscribe, apns_send (7, 12)
site/app/hosting.php                  check_server, backup_run (9)
site/app/templates/kabinet/*.php      layout, vhod, home, izbrannoe, zapisi, sdelka, uvedomleniya, profil
site/app/templates/admin/clients.php, client.php, deals.php, deal.php
site/app/templates/privacy_text.php   текст политики (10)
site/public/assets/css/kabinet.css, assets/js/kabinet.js, assets/js/pwa.js
site/public/manifest.webmanifest, sw.js, offline.html
apps/android/  make_twa_manifest.py, README.md        apps/ios/  Capacitor + .github/workflows/ios.yml
tools/deploy.py, tools/test_cabinet_live.py           docs/ПРИЛОЖЕНИЯ.md, docs/ПОЛИТИКА_ПДН_черновик.md
```

Тесты запускаются из корня репозитория: `C:/tools/php/php.exe site/tests/run.php <фильтр>`. Фильтр — часть имени файла теста.

---

### Задача 1: Клиенты и сессии

**Файлы:**
- создать `site/app/migrations/006_clients.sql`;
- создать `site/app/client_auth.php`;
- тест: `site/tests/client_auth_test.php`.

**Интерфейсы.**
- Использует: `pn_db()`, `pn_now()`, `PnHttp`, `Repo::settingsAll()`.
- Отдаёт:
  - `pn_set_cookie(string $name, string $value, int $maxAge): void` — в CLI пишет в `$GLOBALS['PN_COOKIES'][$name] = ['value'=>…, 'maxAge'=>…]`;
  - `pn_app_secret(): string` — настройка `app_secret`, при первом вызове создаётся из 32 случайных байт;
  - `pn_hmac(string $data): string` — sha256-HMAC с этим секретом;
  - класс `ClientAuth`:
    - `findOrCreate(string $phone): array`;
    - `issueSession(int $clientId, string $ua = ''): string` — возвращает сырой токен;
    - `current(): ?array`;
    - `requirePage(string $next): array` — без входа PnHttp 302 на `/kabinet/vhod/?next=…`;
    - `logout(bool $everywhere = false): void`;
    - `csrf(): string`, `checkCsrf(?string $v): bool`;
    - `reset(): void` — сброс кэша для тестов;
    - константа `TTL = 7776000`.

**Миграция 006.**
- `clients`:
  - `id`, `phone` (UNIQUE NOT NULL), `name`, `email`;
  - `tg_user_id`, `tg_chat_id`;
  - `created_at`, `last_login_at`;
  - `consent_at`, `consent_ver`;
  - `deleted_at`;
  - `notify_tg` и `notify_push` (INTEGER DEFAULT 1).
- `client_sessions`:
  - `id`, `client_id` (FK ON DELETE CASCADE);
  - `token_hash` (UNIQUE);
  - `created_at`, `last_seen_at`, `expires_at` (INTEGER);
  - `ua`.
- `login_tokens`:
  - `id`, `phone`;
  - `channel`: CHECK `tg`, `manager`, `call`, `sms`, `code`;
  - `token` (UNIQUE), `code_hash`;
  - `state`: CHECK `pending`, `confirmed`, `used`, `expired`;
  - `attempts`, `client_id`;
  - `tg_user_id`, `ip_hash`;
  - `consent`;
  - `created_at`, `expires_at` (INTEGER).
  - Индексы: (`phone`, `created_at`) и (`ip_hash`, `created_at`).
- `favorites`:
  - `client_id`;
  - `item_type`: CHECK `apartment`, `house`;
  - `item_id`, `created_at`;
  - первичный ключ — первые три поля.
- `ALTER TABLE leads`: добавить `client_id`, `viewing_at`, `canceled_at`, индекс по `client_id`.

- [ ] **Шаг 1. Тест**

```php
pn_t('клиент: один на номер', function () {
    pn_test_db(); $a = ClientAuth::findOrCreate('+79655002918'); $b = ClientAuth::findOrCreate('+79655002918');
    pn_eq($a['id'], $b['id']); pn_eq((int) pn_db()->query('select count(*) from clients')->fetchColumn(), 1);
});
pn_t('сессия: токен в cookie, в базе только sha256', function () {
    pn_test_db(); ClientAuth::reset(); $GLOBALS['PN_NOW'] = 1_000_000;
    $id = ClientAuth::findOrCreate('+79655002918')['id']; $t = ClientAuth::issueSession($id, 'test');
    pn_eq(strlen($t), 43); pn_eq($GLOBALS['PN_COOKIES']['pn_client']['value'], $t);
    pn_eq(pn_db()->query('select token_hash from client_sessions')->fetchColumn(), hash('sha256', $t));
    $_COOKIE['pn_client'] = $t; ClientAuth::reset(); pn_eq(ClientAuth::current()['id'], $id);
});
pn_t('сессия: 90 дней с последнего визита', function () { /* +89 д → есть; ещё +89 д → есть; +91 д без визита → null */ });
pn_t('выход: текущий и на всех устройствах', function () { /* 2 сессии; logout() → вторая жива; logout(true) → 0 строк, cookie maxAge < 0 */ });
pn_t('удалённый клиент не входит', function () { /* deleted_at → current() === null */ });
pn_t('CSRF кабинета привязан к сессии', function () { /* checkCsrf(csrf()) true; 'x' false; csrf другой сессии false */ });
pn_t('requirePage без входа → 302 с next', function () { /* PnHttp status 302, Location /kabinet/vhod/?next=%2Fkabinet%2F */ });
```

- [ ] **Шаг 2.** `C:/tools/php/php.exe site/tests/run.php client_auth` → ожидается FAIL «Class "ClientAuth" not found».
- [ ] **Шаг 3.** Написать миграцию и `client_auth.php` по интерфейсам.
  - `current()` берёт токен из `$_COOKIE['pn_client']`.
  - Срок продлевается, только если с прошлого визита прошло больше 60 с: меньше записей в базу.
  - `pn_app_secret()` пишет ключ через `insert or ignore` в `settings`.
- [ ] **Шаг 4.**
  - `run.php client_auth` → «7 passed, 0 failed».
  - `run.php` → «0 failed».
- [ ] **Шаг 5.** Коммит «Кабинет: клиенты и сессии (миграция 006, ClientAuth)».

### Задача 2: Вход через Telegram, коды, лимиты, номер для проверяющих

**Файлы:**
- создать `site/app/client_login.php` и `site/app/tg_bot.php`;
- изменить:
  - `site/app/crud.php` — `pn_settings_fields()`: раздел «Вход в кабинет» с полями `tg_bot_name`, `review_enabled` (bool), `review_phone`, `review_code` (secret);
  - `site/app/router.php` — маршрут `POST /tg/hook/`;
- тест: `site/tests/client_login_test.php`.

**Интерфейсы.**
- Использует: `ClientAuth`, `pn_hmac`, `phone_norm`, `pn_http`, `audit()`.
- Отдаёт:
  - `login_start(string $phoneRaw, bool $consent, string $ip, int $now): array`
    - успех: `['ok'=>true, 'token'=>…, 'link'=>"https://t.me/{tg_bot_name}?start={token}", 'known'=>bool]`;
    - ошибки: `phone`, `consent`, `rate`, `bot`.
  - `login_status(string $token, int $now): array` — `state`: `pending`, `expired`, `unknown` или `['state'=>'ok','next'=>'/kabinet/']`. Сессию выдаёт один раз: условие `UPDATE … WHERE state='confirmed'` и проверка `rowCount()`.
  - `login_send_code(string $phoneRaw, string $ip, int $now): array` — `ok`, `no_tg`, `rate` или `bot`.
  - `login_check_code(string $phoneRaw, string $code, bool $consent, string $ip, int $now): array`
    - успех: `['ok'=>true,'next'=>'/kabinet/']`;
    - ошибки: `code`, `expired`, `attempts`, `rate`, `consent`.
  - `login_manager_code(string $phoneRaw, int $userId, int $now): array` → `['ok'=>true,'code'=>'NNNNNN','client_id'=>int]`.
  - `tg_send(int|string $chatId, string $text, array $extra = []): bool`.
  - `tg_webhook(array $update, string $secretHeader, int $now): array` → `[код, тело]`.
  - Настройка `tg_webhook_secret` создаётся автоматически.

- [ ] **Шаг 1. Тест.** Подготовка: `pn_test_db()`, в настройки записать `tg_token` = `T`, `tg_bot_name` = `platforma_bot`, `tg_webhook_secret` = `S`. Запросы `$GLOBALS['PN_HTTP']` складывать в лог.

```php
pn_t('старт: первый вход без согласия → consent', fn() => pn_eq(login_start('+7 965 500-29-18', false, '1.1.1.1', 1_000_000)['error'], 'consent'));
pn_t('старт: ссылка на бота, токен 43 символа, живёт 600 с', function () { /* link === 'https://t.me/platforma_bot?start=' . token; expires_at - created_at === 600 */ });
pn_t('старт: бот не настроен → bot', function () { /* tg_token пуст */ });
pn_t('лимит: 6-й старт за час на номер → rate; 21-й с IP → rate', function () { /* как в lead_test */ });
pn_t('бот: неверный секрет → 403', fn() => pn_eq(tg_webhook([], 'не тот', 1_000_000)[0], 403));
pn_t('бот: /start <токен> → кнопка request_contact', function () { /* в логе HTTP есть "request_contact":true; login_tokens.tg_user_id = from.id */ });
pn_t('бот: чужой контакт (contact.user_id ≠ from.id) → токен pending', function () {});
pn_t('бот: номер не совпал → pending и ответ «не совпадает»', function () {});
pn_t('бот: свой номер «79655002918» без плюса → confirmed, у клиента tg_chat_id', function () {});
pn_t('статус: confirmed → ok и cookie один раз; повтор → unknown', function () {});
pn_t('статус: через 601 с → expired', function () {});
pn_t('код в Telegram: только известному номеру; 5 неверных → attempts', function () { /* no_tg для нового; верный код → ok */ });
pn_t('код менеджера: 24 ч, создаёт клиента, пишет в журнал', function () { /* через 86 401 с → expired; audit action login_code */ });
pn_t('номер для проверяющих: выключен → code; включён → только этот номер', function () {});
pn_t('коды хранятся только как HMAC', function () { /* code_hash !== code и === pn_hmac(...) */ });
pn_t('Telegram недоступен: send_code → bot быстро', function () { /* PN_HTTP → [0,''] ; ответ bot; в логе 1 запрос */ });
```

- [ ] **Шаг 2.** `run.php client_login` → ожидается FAIL «Call to undefined function login_start()».
- [ ] **Шаг 3.** Написать функции.
  - Номер из контакта: `phone_norm('+' . ltrim($c['phone_number'], '+'))`.
  - Маршрут вебхука сверяет заголовок `X-Telegram-Bot-Api-Secret-Token` с настройкой и отвечает `200 {}`.
  - `login_start` создаёт или находит клиента только после подтверждения, при старте — нет.
- [ ] **Шаг 4.** `run.php client_login` → «16 passed, 0 failed». Весь набор → «0 failed».
- [ ] **Шаг 5.** Коммит «Кабинет: вход через Telegram-бота, коды, лимиты, номер для проверяющих».

### Задача 3: Каркас кабинета, страница входа, заголовки, вход из шапки

**Файлы:**
- создать:
  - `site/app/cabinet.php`;
  - шаблоны `site/app/templates/kabinet/layout.php`, `vhod.php`, `home.php`;
  - `site/public/assets/css/kabinet.css`, `site/public/assets/js/kabinet.js`;
- изменить:
  - `router.php`: `/kabinet` → 301 на `/kabinet/`; `/kabinet/*` → кабинет; `/api/me/*` → раньше общего `/api/`;
  - `security.php`: заголовки для кабинета;
  - `templates/header.php`: на рабочем сайте «Войти» или «Кабинет» → `/kabinet/`;
  - `templates/sections/cab.php`: на рабочем сайте кнопка «Открыть кабинет», в демо — прежняя ссылка;
- тест: `site/tests/cabinet_pages_test.php`, допись в `build_test.php`.

**Интерфейсы.**
- Использует: `ClientAuth`, `login_*`.
- Отдаёт:
  - `pn_cabinet_route(string $method, string $path, string $query, array $post): array`;
  - `pn_api_me(string $path, string $method, array $post, ?string $csrf): array`
    - endpoints: `login/start`, `login/status?t=`, `login/send-code`, `login/code`, `logout`, `me`;
    - ответ `me` — `{id, name, phone_masked, csrf}`;
  - `pn_kb_page(string $tpl, string $title, string $tab, array $vars, ?array $client): array`;
  - шаблон `layout.php` получает `$title`, `$client`, `$tab` (`home|fav|zap|deal|prof`), `$body`, `$csrf`.

- [ ] **Шаг 1. Тест**

```php
pn_t('/kabinet → 301 /kabinet/', fn() => pn_eq(pn_route('GET', '/kabinet')[1]['Location'], '/kabinet/'));
pn_t('без входа /kabinet/ → 302 на вход с next', fn() => pn_eq(pn_route('GET', '/kabinet/')[1]['Location'], '/kabinet/vhod/?next=%2Fkabinet%2F'));
pn_t('вход: 200, поле телефона inputmode=tel, без встроенных скриптов', function () { /* name="phone", inputmode="tel"; нет '<script>' без src */ });
pn_t('после входа: главная 200, вкладки kb-tabs, номер замаскирован «+7 965 •••-••-18»', function () {});
pn_t('API без входа → 401 {"ok":false,"error":"auth"}', function () {});
pn_t('API POST без X-CSRF → 403', function () { /* logout без заголовка */ });
pn_t('заголовки кабинета: CSP script-src self, no-store, noindex', function () { /* pn_security_headers('/kabinet/', true) и '/api/me/me' */ });
pn_t('выход: POST logout с CSRF → сессий 0, cookie очищена', function () {});
pn_t('шапка рабочего сайта: ссылка /kabinet/', function () { /* pn_route GET / → содержит href="/kabinet/" */ });
// build_test.php: в витрине нет kabinet/index.html и manifest.webmanifest, есть kabinet.html
```

- [ ] **Шаг 2.** `run.php cabinet_pages` → ожидается FAIL: 404 вместо 301.
- [ ] **Шаг 3.** Написать каркас.
  - **Вид — как демо-кабинет v2:**
    - капсула сверху;
    - иконки `t-*` из `08_Сайт_пример/kabinet.html`;
    - тёмная нижняя капсула на телефоне, на ПК — меню сверху.
  - **`kabinet.js` на странице входа:**
    - телефон, затем «Получить код в Telegram» открывает ссылку;
    - опрос статуса каждые 2 с, не дольше 10 минут;
    - при `visibilitychange` опрос возобновляется: возврат из Telegram на iPhone;
    - через 6 с без ответа сервера — подсказка «Нет Telegram или не работает? Попросите код у менеджера» и поле кода;
    - для известного номера — «Прислать код в Telegram».
  - **Пустая главная:** «Здесь появятся записи и сделка» и кнопка «Выбрать квартиру».
  - **Режим установленного приложения** (`@media (display-mode: standalone)`): отступы под вырезы экрана `env(safe-area-inset-*)`, вкладки внизу, без подвала сайта.
- [ ] **Шаг 4.**
  - `run.php cabinet_pages` → «9 passed, 0 failed».
  - `run.php build` → «0 failed».
  - Весь набор → «0 failed».
- [ ] **Шаг 5. Проверка в браузере.**
  - Сервер на копии базы: `C:/tools/php/php.exe -S localhost:8080 -t site/public site/router.php`, переменная `PN_DSN` указывает на копию.
  - `py -3 -X utf8 tools/shot_block.py` для страницы `/kabinet/vhod/`: поле 16 px, кнопка не меньше 44 px.
- [ ] **Шаг 6.** Коммит «Кабинет: каркас, вход, заголовки безопасности, ссылки с сайта».

### Задача 4: Избранное и записи на просмотр

**Файлы:**
- изменить:
  - `cabinet.php`: страницы `/kabinet/izbrannoe/` и `/kabinet/zapisi/`; API `favorites` (GET, POST toggle, POST merge), `viewings` (GET), `viewings/<id>/cancel` (POST);
  - `client_auth.php` и `client_login.php`: при входе привязать прошлые заявки;
  - `leads/accept.php`: `lead_accept(array $in, string $ip, int $now, ?int $clientId = null)`;
  - `api.php`: передать id клиента, если он вошёл и телефон заявки совпадает;
  - `admin.php` и `templates/admin/leads.php`: у заявки `viewing` поле «Время просмотра», действие `do=viewing`;
  - `public/assets/js/lead.js`:
    - дни «Сегодня / Завтра / В выходные / Другой день (дата) / Обсудим по телефону»;
    - время суток «Утро / День / Вечер»;
    - в `slot` пишется, например, «Завтра, вечер»;
    - если клиент вошёл, имя и телефон подставлены;
  - `public/assets/js/shell.js` и `site/src/js/04*`: при входе синхронизация `pn_fav` с сервером;
- создать шаблоны `kabinet/izbrannoe.php`, `kabinet/zapisi.php`;
- тест: `site/tests/cabinet_fav_zapisi_test.php`.

**Интерфейсы.** Отдаёт:
- `fav_list(int $clientId): array` — id опубликованных квартир;
- `fav_toggle(int $clientId, int $aptId, bool $on): array`;
- `fav_merge(int $clientId, array $ids): array` — не больше 200 id, неизвестные и скрытые пропускаются;
- `client_link_leads(int $clientId, string $phone): int`;
- `viewing_status(array $lead): string` — `requested`, `confirmed`, `done` или `canceled`;
- `viewing_cancel(int $clientId, int $leadId, int $now): bool`;
- `viewing_confirm(int $leadId, string $atLocal, int $userId): bool`
  - время в формате `'Y-m-d H:i'` по Екатеринбургу;
  - ставит заявке статус `work`, пишет в журнал;
  - уведомление клиенту добавит задача 6.

- [ ] **Шаг 1. Тест**

```php
pn_t('избранное: переключение и список; скрытые и несуществующие id не сохраняются', function () {});
pn_t('избранное: слияние без дублей, не больше 200', function () {});
pn_t('запись: lead_accept с clientId сохраняет client_id', function () { /* без входа — null */ });
pn_t('вход привязывает прошлые заявки с тем же телефоном', function () {});
pn_t('статусы: requested → confirmed → done; отменённая → canceled', function () {});
pn_t('отмена: только своя и не закрытая', function () { /* чужая → false; менеджерам Telegram «Клиент отменил просмотр» */ });
pn_t('админка: «Время просмотра» → viewing_at и статус work', function () { /* POST /admin/leads/<id>, do=viewing, _csrf */ });
pn_t('API избранного: 401 без входа, 403 без X-CSRF, 200 с ним', function () {});
```

- [ ] **Шаг 2.** `run.php cabinet_fav` → ожидается FAIL «Call to undefined function fav_list()».
- [ ] **Шаг 3.** Написать функции, страницы, правки JS. Затем `php site/app/cli.php bundle`.
- [ ] **Шаг 4.**
  - `run.php cabinet_fav` → «8 passed, 0 failed».
  - `py -3 -X utf8 tools/test_site.py 10_Сайт/index.html` → `errors=` пусто.
  - Весь набор → «0 failed».
- [ ] **Шаг 5.** Коммит «Кабинет: избранное с синхронизацией, записи на просмотр со временем».

### Задача 5: Сделки — данные, админка, кабинет

**Файлы:**
- создать:
  - `migrations/007_deals.sql`;
  - `site/app/deals.php`;
  - шаблоны `admin/clients.php`, `admin/client.php`, `admin/deals.php`, `admin/deal.php`, `kabinet/sdelka.php`;
- изменить:
  - `admin.php`: разделы `clients` (`pn_admin_clients`) и `deals` (`pn_admin_deals`), уровень доступа — `manager`;
  - `cabinet.php`: `/kabinet/sdelka/<id>/`, `/kabinet/fajl/<id>/`, API `acts/<id>/confirm`;
  - `kabinet/home.php`: блок сделки;
- тест: `site/tests/deals_test.php`.

**Миграция 007.**
- `deals`:
  - `id`, `client_id` (FK);
  - `kind`: CHECK `kvartira`, `remont`, `dom`;
  - `title`, `object_ref`, `address`;
  - `manager_id`;
  - `status`: CHECK `active`, `done`, `canceled`;
  - `created_at`, `updated_at`.
- `deal_stages`:
  - `id`, `deal_id` (FK CASCADE), `ord`;
  - `title`;
  - `status`: CHECK `plan`, `work`, `done`;
  - `date_plan`, `date_done`;
  - `note`.
- `deal_files`:
  - `id`, `deal_id` (FK CASCADE), `stage_id`;
  - `kind`: CHECK `contract`, `estimate`, `plan`, `act`, `other`;
  - `title`, `path`, `size`, `mime`;
  - `created_at`, `uploaded_by`;
  - `act_state`: CHECK `pending`, `confirmed` или NULL;
  - `confirmed_at`, `confirmed_ip_hash`.
- `payments`:
  - `id`, `deal_id` (FK CASCADE);
  - `due_date`, `amount` (INTEGER);
  - `status`: CHECK `plan`, `paid`;
  - `paid_at`, `note`;
  - `reminded_3d`, `reminded_0d`.

**Интерфейсы.** Отдаёт:
- `PN_DEAL_TEMPLATES` — этапы из спецификации:
  - `kvartira` — 5 этапов;
  - `remont` — 6 этапов;
  - `dom` — 6 этапов;
- `deal_create(int $clientId, string $kind, string $title, string $objectRef, string $address, ?int $managerId): int`;
- `deal_get(int $dealId, ?int $clientId = null): ?array` — с `stages`, `files`, `payments`. Если клиент чужой — `null`;
- `deals_for_client(int $clientId): array`;
- `deal_stage_save(int $dealId, array $rows): void`;
- `deal_file_add(int $dealId, array $upload, string $kind, string $title, ?int $stageId, bool $isAct, int $userId): array` → `ok` или ошибка `type`, `size`, `upload`;
- `deal_file_send(int $fileId, ?int $clientId): ?array` → `['path','mime','name']`;
- `act_confirm(int $fileId, int $clientId, string $ip, int $now): string` → `ok`, `already` или `not_found`;
- `payments_split(int $dealId, int $total, string $firstDate, int $count, int $stepMonths = 1): void`;
- `payment_mark_paid(int $paymentId, bool $paid, int $userId, int $now): void`;
- `deal_progress(array $deal): array` → `['done','total','current']`.

- [ ] **Шаг 1. Тест**

```php
pn_t('сделка из шаблона: ремонт → 6 этапов по порядку, первый «Замер»', function () {});
pn_t('доступ: клиент Б не получает сделку, файл и платежи клиента А', function () { /* deal_get(..., $b) === null; deal_file_send(..., $b) === null; /kabinet/sdelka/<id>/ → 404 */ });
pn_t('файл: PDF принят и лежит вне public; EXE и 20 МБ + 1 байт — отказ', function () { /* путь начинается с site/data/private/deals/; имя случайное, 32 hex */ });
pn_t('файл: отдача хозяину и менеджеру, чужому — 404', function () {});
pn_t('акт: подтверждение один раз; повтор → already; не акт → not_found', function () {});
pn_t('платежи: 1 000 000 на 3 → 333 333, 333 333, 333 334', function () {});
pn_t('платежи: с 31.01 шагом в месяц → 31.01, 28.02, 31.03', function () {});
pn_t('оплачено: отметка и снятие, запись в журнале', function () {});
pn_t('прогресс: 2 из 6, текущий «Договор»', function () {});
pn_t('админка: менеджер создаёт сделку POST с CSRF; этапы из шаблона', function () {});
pn_t('кабинет: подтверждение акта через API с X-CSRF → ok, менеджерам Telegram', function () {});
```

- [ ] **Шаг 2.** `run.php deals` → ожидается FAIL «Call to undefined function deal_create()».
- [ ] **Шаг 3.** Написать функции, разделы админки и страницу сделки.
  - Тип файла проверяется по `finfo` и по расширению.
  - Каталог файлов создаётся с правами `0750`.
  - Для отдачи файла — `Content-Disposition: inline; filename*=UTF-8''…`.
- [ ] **Шаг 4.** `run.php deals` → «11 passed, 0 failed». Весь набор → «0 failed».
- [ ] **Шаг 5.** Коммит «Кабинет: сделки — этапы, документы, акты, платежи; разделы «Клиенты» и «Сделки» в админке».

### Задача 6: Уведомления и напоминания

**Файлы:**
- создать:
  - `migrations/008_notify.sql`;
  - `site/app/notify.php`;
  - шаблон `kabinet/uvedomleniya.php`;
- изменить:
  - `cli.php`: команды `notify:run` и `reminders:run`;
  - точки, где происходят события: `viewing_confirm` (задача 4), `deal_file_add`, `deal_stage_save` (этап стал `done`);
  - `cabinet.php`: API `notifications?unread=1`, `notifications/read`, страница ленты, счётчик в `layout.php`;
- тест: `site/tests/notify_test.php`.

**Миграция 008.**
- `notifications`:
  - `id`, `client_id` (FK CASCADE);
  - `kind`, `title`, `body`, `link`;
  - `created_at`, `read_at`;
  - `sent_tg`, `sent_push`;
  - `attempts`.
- `push_subscriptions`:
  - `id`, `client_id` (FK CASCADE);
  - `endpoint` (UNIQUE);
  - `ua`;
  - `created_at`, `last_ok_at`;
  - `failed`.
- `devices`:
  - `id`, `client_id` (FK CASCADE);
  - `platform`;
  - `token` (UNIQUE);
  - `created_at`.
- `ALTER TABLE leads`: добавить `reminded_1d` и `reminded_2h` (INTEGER DEFAULT 0).

**Интерфейсы.** Отдаёт:
- `notify(int $clientId, string $kind, string $title, string $body, string $link, int $now): int` — сразу пытается отправить;
- `notify_send(int $id): array` → `['tg'=>0|1|2, 'push'=>0|1|2]`, где 2 — канала нет или он выключен;
- `notify_pending(int $limit = 50, float $budget = 20.0): int`;
- `reminders_run(int $now): int`;
- `notify_list(int $clientId, bool $unreadOnly, int $limit = 50): array`;
- `notify_read(int $clientId, ?int $id): void`;
- виды уведомлений: `viewing_confirmed`, `viewing_reminder`, `act`, `doc`, `payment`, `stage`;
- канал push пока заглушка: возвращает 2. Подключается в задаче 7.

- [ ] **Шаг 1. Тест**

```php
pn_t('уведомление: в ленте; Telegram при tg_chat_id и notify_tg=1, иначе sent_tg=2', function () {});
pn_t('повтор по cron: Telegram 500 → attempts+1; после 5 попыток не шлём', function () {});
pn_t('просмотр: напоминание накануне в 18:00 и за 2 ч, каждое один раз', function () { /* viewing_at '2026-12-05 19:00'; PN_NOW = 04.12 18:00 и 05.12 17:00 по Екатеринбургу */ });
pn_t('платёж: за 3 дня и в день платежа в 10:00; оплаченный — нет', function () {});
pn_t('события: подтверждение записи, новый акт, новый документ, этап закрыт → уведомления', function () {});
pn_t('лента: непрочитанные, «прочитать все»; чужие не видны', function () {});
```

- [ ] **Шаг 2.** `run.php notify` → ожидается FAIL «Call to undefined function notify()».
- [ ] **Шаг 3.** Написать функции и команды cron.
  - Текст в Telegram: заголовок, текст и абсолютная ссылка через `pn_site_url()`.
  - Время сравнивается в `DateTimeZone('Asia/Yekaterinburg')`.
- [ ] **Шаг 4.** `run.php notify` → «6 passed, 0 failed». Весь набор → «0 failed».
- [ ] **Шаг 5.** Коммит «Кабинет: уведомления — лента, Telegram, напоминания о просмотрах и платежах».

### Задача 7: Web Push и PWA

**Файлы:**
- создать:
  - `site/app/push.php`;
  - `site/public/manifest.webmanifest`, `sw.js`, `offline.html`;
  - `site/public/assets/js/pwa.js`;
- изменить:
  - `cli.php`: команда `push:keys`;
  - `notify.php`: канал push;
  - `cabinet.php`: API `push/subscribe`, `push/unsubscribe`;
  - `templates/head.php`: на рабочем сайте — `/manifest.webmanifest`, `theme-color`, `pwa.js`; в витрине — прежний `assets/icons/site.webmanifest`;
  - `kabinet.js`:
    - кнопка «Установить приложение» (`beforeinstallprompt`);
    - подсказка для iPhone;
    - кнопка «Включить уведомления»;
  - `security.php`: `manifest-src 'self'`, `worker-src 'self'`;
- тест: `site/tests/push_test.php`.

**Интерфейсы.** Отдаёт:
- `push_keys(): array` → `['public'=>base64url 65 байт, 'private_pem'=>…]`, ключи из настроек `vapid_public` и `vapid_private`;
- `push_keys_create(): array`;
- `push_jwt(string $audience, int $now): string`
  - алгоритм ES256;
  - `exp = now + 43200`;
  - `sub` — `mailto:` + `mail_to` или адрес сайта;
- `push_der_to_raw(string $der): string` → 64 байта;
- `push_send(array $sub, int $now): int`
  - без тела, `TTL: 86400`, `Urgency: normal`;
  - заголовок `Authorization: vapid t=…, k=…`;
  - ответ 404 или 410 удаляет подписку;
- `push_subscribe(int $clientId, string $endpoint, string $ua): bool`
  - только https;
  - хост из списка: `fcm.googleapis.com`, `updates.push.services.mozilla.com`, `*.push.apple.com`, `*.notify.windows.com`, `push.yandex.ru`.

- [ ] **Шаг 1. Тест**

```php
pn_t('VAPID: ключи создаются один раз; публичный — 65 байт', function () {});
pn_t('JWT: подпись проверяется openssl_verify после перевода raw → DER', function () {});
pn_t('push_send: Authorization vapid, TTL 86400, пустое тело', function () { /* через PN_HTTP смотреть заголовки */ });
pn_t('подписка: http и чужие хосты отклоняются', function () { /* https://evil.example/x → false; https://fcm.googleapis.com/fcm/send/abc → true */ });
pn_t('ответ 410 → подписка удалена', function () {});
pn_t('notify_send: push по всем подпискам при notify_push=1', function () {});
pn_t('манифест: start_url /kabinet/?src=pwa, scope /, иконки 192 и 512 maskable, ярлыки', function () {});
pn_t('sw.js не кэширует /api/me/, /kabinet/fajl/, /admin/', function () {});
pn_t('head: на сайте /manifest.webmanifest и pwa.js; в витрине — прежний манифест', function () {});
```

- [ ] **Шаг 2.** `run.php push` → ожидается FAIL «Call to undefined function push_keys()».
- [ ] **Шаг 3.** Написать модуль и файлы PWA.
  - `sw.js`:
    - версия кэша — хеш списка оболочки;
    - по событию `push` запрашивает `/api/me/notifications?unread=1&limit=1`, затем `showNotification`;
    - по `notificationclick` открывает ссылку уведомления.
  - `offline.html` — экран «Нет сети» в стиле бренда.
- [ ] **Шаг 4.** `run.php push` → «9 passed, 0 failed». Весь набор → «0 failed».
- [ ] **Шаг 5. Проверка в браузере.**
  - В Chrome на `localhost:8080` сервис-воркер зарегистрирован.
  - Приложение ставится.
  - Без сети открывается `offline.html`.
- [ ] **Шаг 6.** Коммит «PWA: манифест, сервис-воркер, установка; Web Push без сторонних библиотек».

### Задача 8: Профиль и удаление аккаунта

**Файлы:**
- создать шаблон `kabinet/profil.php`;
- изменить:
  - `cabinet.php`: API `profile` (имя, переключатели уведомлений), `logout?all=1`, `account/delete`;
  - `client_auth.php`: удаление;
  - `admin/client.php`: кнопка «Выдать код входа» (через `login_manager_code`) и показ кода;
- тест: `site/tests/cabinet_profile_test.php`.

**Интерфейсы.** Отдаёт:
- `ClientAuth::delete(int $clientId, int $now): string` → `deleted` или `request`.
  - **Удаление:** удаляются сессии, избранное, подписки, устройства и уведомления. Телефон заменяется на `deleted:<id>`, имя и почта стираются, ставится `deleted_at`.
  - **Активная сделка:** создаётся заявка `callback` с `want` «Удаление аккаунта».

- [ ] **Шаг 1. Тест**

```php
pn_t('имя: сохраняется, обрезается до 80 символов', function () {});
pn_t('переключатели Telegram и push сохраняются', function () {});
pn_t('удаление без сделок: данные удалены, телефон обезличен; тот же номер → новый клиент', function () {});
pn_t('удаление при активной сделке: заявка менеджеру, аккаунт цел', function () {});
pn_t('админка: «Выдать код входа» доступна менеджеру, код 6 цифр', function () {});
```

- [ ] **Шаг 2.** `run.php cabinet_profile` → ожидается FAIL.
- [ ] **Шаг 3.** Написать функции и страницу.
- [ ] **Шаг 4.** `run.php cabinet_profile` → «5 passed, 0 failed». Весь набор → «0 failed».
- [ ] **Шаг 5.** Коммит «Кабинет: профиль, уведомления по каналам, удаление аккаунта, код входа от менеджера».

### Задача 9: Хостинг Reg.ru

**Файлы:**
- создать `site/app/hosting.php` и `tools/deploy.py`;
- изменить:
  - `cli.php`: команды `check:server`, `backup:run`, `tg:webhook`;
  - `docs/ПЕРЕЕЗД_REG_RU.md`: домен из настройки, команды cron, вебхук, push-ключи, копии базы, выкладка;
- тест: `site/tests/hosting_test.php`.

**Интерфейсы.** Отдаёт:
- `check_server_env(): array`;
- `check_server(array $env): array` → список `['name','ok','hint']`;
- `backup_run(string $dir, int $now, int $keepDays = 14): string` — `VACUUM INTO`;
- `tg_webhook_set(): array` — адрес `pn_site_url(...) . 'tg/hook/'`, `secret_token`, `allowed_updates: ["message"]`.

- [ ] **Шаг 1. Тест**

```php
pn_t('check:server: PHP 8.1, нет pdo_sqlite, нет записи в data → ошибки; всё есть → ok', function () {});
pn_t('check:server: домен в настройке ≠ HTTP_HOST → предупреждение', function () {});
pn_t('backup:run: копия открывается и содержит leads; старше 14 дней удаляются', function () {});
pn_t('tg:webhook: адрес из настройки domain + tg/hook/, секрет передан', function () {});
```

- [ ] **Шаг 2.** `run.php hosting` → ожидается FAIL.
- [ ] **Шаг 3.** Написать функции.
  - `deploy.py` упаковывает `site/` без:
    - `data/`;
    - `public/uploads/`;
    - `app/local.php`;
    - `tests/_tmp`.

    Архив уходит через `ssh`: `tar xzf -` в каталог сайта, затем `php app/cli.php migrate`.
  - Пробный запуск `--dry-run` только печатает список файлов.
- [ ] **Шаг 4.**
  - `run.php hosting` → «4 passed, 0 failed».
  - `py -3 -X utf8 tools/deploy.py --dry-run --target u@h:/www` → в списке нет `site/data/`.
- [ ] **Шаг 5. На хостинге**, после доступа и домена: `check:server`, выкладка, cron по таблице из спецификации, `tg:webhook`, `push:keys`. Ожидается `check:server`: все пункты ok.
- [ ] **Шаг 6.** Коммит «Хостинг: проверка сервера, выкладка, копии базы, вебхук Telegram».

### Задача 10: Политика ПДн и согласие

**Файлы:**
- создать:
  - `docs/ПОЛИТИКА_ПДН_черновик.md`;
  - `site/app/templates/privacy_text.php` с константой `PN_PRIVACY_VER = '2026-12-02'`;
- изменить:
  - `templates/privacy.php`: текст и пометка «черновик», пока настройка `privacy_approved` = 0;
  - `client_login.php`: при согласии записывать `consent_ver = PN_PRIVACY_VER`;
- тест: `site/tests/privacy_test.php`.

**Состав политики:**
- оператор — реквизиты ИП из настроек подвала;
- цели;
- данные:
  - телефон, имя;
  - Telegram id;
  - избранное, записи;
  - документы сделки;
  - cookies и Метрика;
  - push-уведомления;
- сроки хранения;
- права пользователя, отзыв согласия, удаление аккаунта;
- контакты.

- [ ] **Шаг 1. Тест**

```php
pn_t('/privacy/: разделы «Личный кабинет», «Telegram», «Уведомления», версия', function () {});
pn_t('согласие при входе записывает consent_at и consent_ver', function () {});
```

- [ ] **Шаг 2.** `run.php privacy` → ожидается FAIL.
- [ ] **Шаг 3.** Написать текст и шаблон.
- [ ] **Шаг 4.** `run.php privacy` → «2 passed, 0 failed».
- [ ] **Шаг 5.** Коммит «Политика обработки персональных данных (черновик) и версия согласия».

### Задача 11: Android — TWA для RuStore и Google Play

Зависит от задачи 9: окончательный домен и рабочий HTTPS.

**Файлы:**
- изменить:
  - `router.php`: `GET /.well-known/assetlinks.json` из настроек `android_package` и `android_sha256` (отпечатки построчно). Если пусто — 404;
  - `crud.php`: раздел настроек «Приложения»: `app_name`, `android_package`, `android_sha256`;
- создать:
  - `apps/android/make_twa_manifest.py`: адрес из настройки `domain`, `startUrl` `/kabinet/?src=twa`, цвета, иконки, `fallbackType: "webview"`, путь ключа в `_private/`;
  - `apps/android/README.md`;
  - `docs/ПРИЛОЖЕНИЯ.md`:
    - аккаунты и оплата;
    - 12 тестировщиков;
    - хранение ключа;
    - порядок при смене домена;
- тест: `site/tests/assetlinks_test.php`.

- [ ] **Шаг 1. Тест**

```php
pn_t('assetlinks: пакет и отпечатки из настроек, JSON по стандарту', function () {});
pn_t('assetlinks: без настроек → 404', function () {});
```

- [ ] **Шаг 2.** `run.php assetlinks` → ожидается FAIL «404».
- [ ] **Шаг 3.** Написать маршрут и скрипт.
- [ ] **Шаг 4.** `run.php assetlinks` → «2 passed, 0 failed».
- [ ] **Шаг 5. Сборка.**
  - `npm i -g @bubblewrap/cli`, затем `bubblewrap doctor` → все проверки ok.
  - `py -3 apps/android/make_twa_manifest.py`, затем `bubblewrap build` → получаются `app-release-signed.apk` и `app-release-bundle.aab`.
  - Отпечаток ключа заносится в `android_sha256`.
  - APK ставится на телефон: TWA открывается без адресной строки, значит, привязка домена работает.
- [ ] **Шаг 6.** Отправка в RuStore и в закрытое тестирование Google Play. Тексты и скриншоты — по `docs/ПРИЛОЖЕНИЯ.md`.
- [ ] **Шаг 7.** Коммит «Android: TWA-сборка, привязка домена, инструкция по магазинам». Ключ в git не попадает.

### Задача 12: iOS — Capacitor, APNs, сборка в облаке

Код и тесты пишутся сейчас. Сборка и загрузка — когда появится аккаунт Apple.

**Файлы:**
- создать:
  - `apps/ios/package.json`: `@capacitor/core`, `@capacitor/ios`, `@capacitor/push-notifications`, плагин Face ID;
  - `apps/ios/make_config.py`: `capacitor.config.json` из настройки `domain`;
  - `apps/ios/www/index.html`: экран без сети;
  - `.github/workflows/ios.yml`: macOS, `npx cap add ios`, если платформы нет, `npx cap sync`, `xcodebuild archive`, загрузка ключом App Store Connect API из секретов;
- изменить:
  - `cabinet.php`: API `devices` (POST `{platform:'ios', token}`);
  - `push.php`: функция `apns_send`;
  - `notify.php`: канал APNs;
  - `deliver.php`: у `pn_http` необязательный параметр `$curlOpts = []` для HTTP/2;
- тест: `site/tests/apns_test.php`.

**Интерфейсы.**
- `apns_jwt(int $now): string` — ES256, `kid` = `apns_key_id`, `iss` = `apns_team_id`, ключ `apns_p8` из секретов.
- `apns_send(string $token, string $title, string $body, string $link): int` — POST `https://api.push.apple.com/3/device/<token>` с `apns-topic` = `ios_bundle_id`. Ответ 410 удаляет устройство.

- [ ] **Шаг 1. Тест**

```php
pn_t('devices: токен ios сохраняется один раз, чужой клиент не перезаписывает', function () {});
pn_t('APNs: JWT с kid и iss, запрос HTTP/2 на /3/device/<token>, тема — bundle id', function () {});
pn_t('APNs: ответ 410 → устройство удалено', function () {});
```

- [ ] **Шаг 2.** `run.php apns` → ожидается FAIL.
- [ ] **Шаг 3.** Написать функции, проект и CI.
- [ ] **Шаг 4.** `run.php apns` → «3 passed, 0 failed». Весь набор → «0 failed».
- [ ] **Шаг 5.** Коммит «iOS: проект Capacitor, push через APNs, сборка в GitHub Actions (ждёт аккаунта Apple)».

### Задача 13: Сквозная проверка и журнал проекта

**Файлы:**
- создать `tools/test_cabinet_live.py`: CDP, ширина 390;
- изменить:
  - `tools/qa_site.py`: пункты кабинета;
  - `AGENTS.md`: запись в журнале решений.

**Сценарий `test_cabinet_live.py`.**
- Все шаги — на копии базы:
  1. менеджер выдаёт код;
  2. клиент входит;
  3. избранное;
  4. запись на просмотр;
  5. менеджер подтверждает время;
  6. уведомление в ленте;
  7. сделка;
  8. подтверждение акта;
  9. выход.
- Проверки PWA: манифест корректен, сервис-воркер зарегистрирован, без сети открывается `offline.html`.
- На каждом шаге: нет ошибок JS и нет горизонтальной прокрутки.

- [ ] **Шаг 1.** Написать сценарий.
- [ ] **Шаг 2.** `py -3 -X utf8 tools/test_cabinet_live.py` → `errors=` пусто.
- [ ] **Шаг 3. Чек-лист AGENTS.md:**
  - `tools/test_site.py`;
  - `tools/check_anim.py`;
  - `tools/shot_mobile.py` для страниц кабинета;
  - поля не меньше 16 px;
  - новые классы `kb-` не пересекаются с существующими (`grep`);
  - весь набор PHP-тестов → «0 failed».
- [ ] **Шаг 4.** Запись в `AGENTS.md` и коммит «Кабинет и PWA: сквозная проверка, журнал проекта».

## Порядок по дням

| Дата | Задачи |
|---|---|
| 2 дек | 1, 2 |
| 3 дек | 3, 4 |
| 4–5 дек | 5 |
| 6 дек | 6, 7, 8 |
| 7 дек | 9, 10 (нужны домен и доступ к Reg.ru) |
| 8 дек | 11, 12 |
| 9 дек | 13, правки |
| 10 дек | запуск |
