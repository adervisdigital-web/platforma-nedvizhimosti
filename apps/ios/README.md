# Приложение для iPhone (Capacitor)

Приложение открывает личный кабинет сайта (`https://<домен>/kabinet/?src=ios`) и добавляет то, без чего Apple не пропустит приложение-сайт (правило 4.2):

- **push через APNs.** Токен телефона уходит на сайт (`POST /api/me/devices`), уведомления кабинета приходят на iPhone. Нажатие на уведомление открывает нужную страницу.
- **вход по Face ID** при первом открытии и после 5 минут в фоне. Выключается в профиле.
- **экран без сети** — `www/index.html`: кнопки «Повторить» и звонок менеджеру.
- **режим приложения** (с 2 декабря 2026): каталог и кабинет — с верхней панелью и вкладками, переходы, «потяни — обновить», последние экраны без сети. Включается на сайте по признаку `PlatformaApp-iOS` в User-Agent (`site/public/assets/js/appmode.js`), пересобирать приложение не нужно.
- **вибрация** на действиях (♡, вкладки, «Записаться») — `@capacitor/haptics`; появится со следующей сборкой, до неё сайт просто не вибрирует.

Код на стороне сайта: `site/public/assets/js/kabinet.js` вызывает плагины через мост Capacitor и проверен на поддельном мосте. Сервер — `site/app/push.php` (APNs). Своего интерфейса у приложения нет: правки сайта видны сразу.

Магазин, аккаунты и материалы — `docs/ПРИЛОЖЕНИЯ.md`.

## Версии

Capacitor 8.3.7, `@capacitor/push-notifications` 8.1.3, `@capgo/capacitor-native-biometric` 8.9.3, `@capacitor/haptics` 8.0.2 — в `package.json` точными номерами. Capacitor 9.0.0 вышел 1 декабря 2026 года; для первой публикации берём проверенную ветку 8.

## Что нужно один раз

1. **Аккаунт Apple Developer** заказчика (Individual), Team ID — developer.apple.com → Membership.
2. **Приложение в App Store Connect:** My Apps → «+» → New App, Bundle ID — тот же, что в настройках сайта «iPhone: Bundle ID» (например `ru.platforma.kabinet`). Bundle ID после публикации не меняется.
3. **Ключ APNs** — для уведомлений с сайта:
   - Certificates, IDs & Profiles → Keys → «+» → Apple Push Notifications service;
   - файл `AuthKey_….p8` скачивается один раз — сохраните у заказчика;
   - в админке сайта, Настройки → «Приложения»: Team ID, Key ID и содержимое `.p8`.
4. **Ключ App Store Connect API** — для сборки:
   - App Store Connect → Users and Access → Integrations → App Store Connect API → ключ с ролью App Manager;
   - нужны Issuer ID, Key ID и файл `.p8`.
5. **GitHub** → Settings → Secrets and variables → Actions:
   - переменные `SITE_DOMAIN`, `IOS_BUNDLE_ID` (и при желании `APP_NAME`, `SITE_PHONE`);
   - секреты `APPLE_TEAM_ID`, `ASC_KEY_ID`, `ASC_ISSUER_ID`, `ASC_KEY_P8`.

## Сборка

GitHub → Actions → «iOS» → Run workflow → версия (`1.0.0`). Workflow `.github/workflows/ios.yml` на macOS по шагам:
1. ставит пакеты;
2. собирает `capacitor.config.json` и экран без сети (`make_config.py`);
3. создаёт iOS-проект (`npx cap add ios`, `npx cap sync ios`) и дорабатывает его (`patch_native.py`): push в AppDelegate, Face ID и шифрование в Info.plist, entitlements push, иконка и заставка из `assets/`;
4. собирает архив с автоматической подписью по ключу API и загружает его в App Store Connect.

Номер сборки — номер запуска workflow. Через 15–30 минут сборка появляется в TestFlight.

Сборка на macOS расходует платные минуты GitHub Actions: одна сборка — примерно 15–25 минут.

Локально на Windows `npx cap add ios` тоже работает — им проверен `patch_native.py`. Но папку `ios/` из Windows **не коммитить**: в `Package.swift` пути с обратной косой чертой, на Mac проект не соберётся. Она в `.gitignore`, CI каждый раз создаёт её заново.

## Проверка Apple

- В App Store Connect: описание, скриншоты, политика ПДн (`https://<домен>/privacy/`), раздел App Privacy (ответы — как в разделе «Безопасность данных» в `docs/ПРИЛОЖЕНИЯ.md`).
- Для проверяющих (App Review Information):
  - номер и код из настроек «Номер для проверяющих магазинов приложений»;
  - путь к удалению аккаунта: «Профиль → Удалить аккаунт»;
  - что умеет приложение: уведомления, Face ID, избранное, записи, сделка.

## Риск

Capacitor в документации помечает загрузку сайта с сервера (`server.url`) как режим «не для продакшена». Этот режим выбран в спецификации: приложение = кабинет сайта, без отдельной сборки интерфейса. Технически он работает (мост и плагины доступны странице сайта). Но Apple может отклонить приложение как «обёртку сайта». Чтобы снизить риск, сайт в приложении выглядит и ведёт себя как приложение (панель, вкладки, жесты, вибрация, экраны без сети — `docs/superpowers/specs/2026-12-02-app-mode-design.md`).

Если Apple отклонит, есть надёжный путь — собрать интерфейс кабинета внутрь приложения (`webDir`), а данные брать из `/api/me/*`. Это отдельная задача.
