"""Доработка iOS-проекта Capacitor после `npx cap add ios` / `npx cap sync ios` (запускается в CI, повторный запуск безопасен).

    python3 apps/ios/patch_native.py

- AppDelegate.swift: передать токен APNs плагину PushNotifications (как требует его README);
- Info.plist: зачем нужен Face ID (без этой строки приложение падает), стандартное шифрование (HTTPS) — без вопроса об экспорте;
- App.entitlements: push (aps-environment = production). Файл подключается в сборке: CODE_SIGN_ENTITLEMENTS=App/App.entitlements;
- иконка 1024 и заставка 2732 — из assets/ (бренд «П.» на ночном фоне)."""
import os, plistlib, shutil, sys

HERE = os.path.dirname(os.path.abspath(__file__))
APP = os.path.join(HERE, 'ios', 'App', 'App')

PUSH_HOOKS = '''
    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        NotificationCenter.default.post(name: .capacitorDidRegisterForRemoteNotifications, object: deviceToken)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        NotificationCenter.default.post(name: .capacitorDidFailToRegisterForRemoteNotifications, object: error)
    }
'''


def app_delegate():
    p = os.path.join(APP, 'AppDelegate.swift')
    s = open(p, encoding='utf-8').read()
    if 'capacitorDidRegisterForRemoteNotifications' in s:
        return 'AppDelegate: уже'
    i = s.rstrip().rfind('}')                            # конец класса AppDelegate — последняя закрывающая скобка файла
    if i < 0:
        sys.exit('AppDelegate.swift: не нашёл конец класса')
    open(p, 'w', encoding='utf-8').write(s[:i].rstrip() + '\n' + PUSH_HOOKS + s[i:])
    return 'AppDelegate: push'


def info_plist():
    p = os.path.join(APP, 'Info.plist')
    with open(p, 'rb') as fh:
        d = plistlib.load(fh)
    d['NSFaceIDUsageDescription'] = 'Face ID — чтобы входить в личный кабинет без кода.'
    d['ITSAppUsesNonExemptEncryption'] = False
    with open(p, 'wb') as fh:
        plistlib.dump(d, fh)
    return 'Info.plist: Face ID, шифрование'


def entitlements():
    p = os.path.join(APP, 'App.entitlements')
    with open(p, 'wb') as fh:
        plistlib.dump({'aps-environment': 'production'}, fh)
    return 'App.entitlements: push'


def assets():
    a = os.path.join(HERE, 'assets')
    xc = os.path.join(APP, 'Assets.xcassets')
    shutil.copyfile(os.path.join(a, 'AppIcon-512@2x.png'), os.path.join(xc, 'AppIcon.appiconset', 'AppIcon-512@2x.png'))
    for n in ('splash-2732x2732.png', 'splash-2732x2732-1.png', 'splash-2732x2732-2.png'):
        shutil.copyfile(os.path.join(a, 'splash-2732x2732.png'), os.path.join(xc, 'Splash.imageset', n))
    return 'иконка и заставка'


if __name__ == '__main__':
    if not os.path.isdir(APP):
        sys.exit('Нет ios/App/App — сначала npx cap add ios')
    print('; '.join([app_delegate(), info_plist(), entitlements(), assets()]))
