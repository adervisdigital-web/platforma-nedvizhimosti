# Android-приложение (TWA)

Приложение — это личный кабинет сайта в **Trusted Web Activity**: Android-оболочка открывает `https://<домен>/kabinet/` в Chrome (или в другом подходящем браузере) без адресной строки. Если подходящего браузера нет, открывается встроенный WebView. Своего кода у приложения нет: правки сайта сразу видны в приложении. Новая сборка нужна, только если меняются домен, иконка, название или цвета.

Магазины, аккаунты, ключ и тестировщики — `docs/ПРИЛОЖЕНИЯ.md`.

## Подготовка (один раз)

1. Node.js 18 или новее, затем `npm i -g @bubblewrap/cli`.
2. `bubblewrap doctor`. При первом запуске Bubblewrap предложит скачать JDK 17 и Android SDK — соглашайтесь, он запомнит пути. Готово, когда doctor сообщает, что пути к JDK и Android SDK верные.
3. Ключ подписи, если его ещё нет. `keytool` — из JDK, который скачал Bubblewrap:

   ```
   keytool -genkeypair -v -keystore _private/android/upload.jks -alias upload -keyalg RSA -keysize 2048 -validity 10000
   ```

   `_private/` не попадает в git. Пароли — в менеджер паролей заказчика. Копия ключа — у заказчика: без этого ключа обновления в RuStore не выпустить.

## Сборка

1. В админке:
   - «Домен» — окончательный;
   - «Приложения» → «Android: имя пакета» (например `ru.platforma.kabinet`, после публикации не меняется) и «Название под иконкой».
2. Настройки сборки из настроек сайта:

   ```
   py -3 -X utf8 apps/android/make_twa_manifest.py
   ```

   Если база не на этом компьютере — передайте значения: `--domain <домен> --package <пакет>`. Скрипт проверит имя пакета по правилам Bubblewrap и запишет `apps/android/twa-manifest.json`: старт с `/kabinet/?src=twa`, цвета бренда, иконки с сайта, ярлыки «Избранное» и «Записи».
3. Проект и сборка:

   ```
   cd apps/android
   bubblewrap update --skipVersionUpgrade
   bubblewrap build
   ```

   `update` создаёт Android-проект из `twa-manifest.json` и скачивает иконки с сайта — домен уже должен открываться по HTTPS. `build` спросит пароли ключа (или возьмёт их из `BUBBLEWRAP_KEYSTORE_PASSWORD` и `BUBBLEWRAP_KEY_PASSWORD`). Получатся:
   - `app-release-bundle.aab` — Google Play и RuStore;
   - `app-release-signed.apk` — RuStore и установка на телефон.
4. Отпечаток ключа:

   ```
   keytool -list -v -keystore ../../_private/android/upload.jks -alias upload
   ```

   Строку `SHA256: …` вставьте в настройки «Android: отпечатки SHA-256». После загрузки в Google Play добавьте второй строкой отпечаток ключа подписи Google: Play Console → «Целостность приложения» → «Подпись приложения». Сайт сам отдаёт их в `https://<домен>/.well-known/assetlinks.json`.
5. Проверка на телефоне:
   - поставьте APK (`bubblewrap install` по USB с отладкой или просто скопируйте файл);
   - приложение должно открыться **без адресной строки**;
   - если адресная строка видна — сайт не подтвердил приложение: откройте `https://<домен>/.well-known/assetlinks.json` и сверьте пакет и отпечатки.

## Новая версия

Нужна при смене домена, иконки, названия или цвета:
1. `make_twa_manifest.py`;
2. `bubblewrap update` — поднимет номер версии;
3. `bubblewrap build`;
4. загрузить AAB или APK в магазины.

Сгенерированный Android-проект и сборки в git не хранятся (`.gitignore` рядом): их всегда можно получить заново из `twa-manifest.json`.
