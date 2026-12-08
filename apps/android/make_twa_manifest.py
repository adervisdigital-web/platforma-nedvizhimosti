"""twa-manifest.json для Bubblewrap: Android-приложение — личный кабинет сайта в Trusted Web Activity (TWA).

    py -3 -X utf8 apps/android/make_twa_manifest.py [--domain p.example.ru] [--package ru.platforma.kabinet]
        [--name Платформа] [--version-code 2 --version-name 1.1.0] [--db site/data/site.sqlite] [--out apps/android/twa-manifest.json]

Домен, имя пакета, название под иконкой и отпечатки ключей берутся из настроек сайта («Домен», раздел «Приложения»),
если не заданы аргументами; база открывается только для чтения. Версии без аргументов сохраняются из прежнего файла.
Поля — как в @bubblewrap/core 1.28 (TwaManifestJson); проверки — как у Bubblewrap (имя пакета, minSdkVersion >= 24).
Дальше — apps/android/README.md: bubblewrap update --skipVersionUpgrade, bubblewrap build."""
import argparse, json, os, pathlib, re, sqlite3, sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
JAVA = set('abstract assert boolean break byte case catch char class const continue default do double else enum extends final finally float '
           'for goto if implements import instanceof int interface long native new package private protected public return short static '
           'strictfp super switch synchronized this throw throws transient try void volatile while true false null'.split())
COLOR = '#0E0E0F'                                        # ночь: фон заставки, шапка, панель навигации


def settings(db):
    """Настройки сайта (значения в базе — JSON). Только чтение; нет базы — пустой словарь."""
    if not os.path.exists(db):
        return {}
    con = sqlite3.connect(pathlib.Path(db).resolve().as_uri() + '?mode=ro', uri=True)
    try:
        out = {}
        for k, v in con.execute('select key, value from settings'):
            try:
                out[k] = json.loads(v) if v not in (None, '') else None
            except ValueError:
                out[k] = v
        return out
    finally:
        con.close()


def package_error(p):
    parts = p.split('.')
    if len(parts) < 2:
        return 'нужно не меньше двух частей через точку, например ru.platforma.kabinet'
    for x in parts:
        if x in JAVA:
            return f'«{x}» — служебное слово Java, его нельзя использовать в имени пакета'
        if not re.fullmatch(r'[a-zA-Z][a-zA-Z0-9_]*', x):
            return f'«{x}»: только латиница, цифры и _, и каждая часть начинается с буквы'
    return None


def fingerprints(v):
    lines = v if isinstance(v, list) else str(v or '').splitlines()
    out = []
    for line in lines:
        h = re.sub(r'[\s:]+', '', str(line)).upper()
        if re.fullmatch(r'[0-9A-F]{64}', h):
            fp = ':'.join(h[i:i + 2] for i in range(0, 64, 2))
            if fp not in out:
                out.append(fp)
    return out


def main():
    ap = argparse.ArgumentParser(description='twa-manifest.json для Bubblewrap из настроек сайта')
    ap.add_argument('--domain'); ap.add_argument('--package'); ap.add_argument('--name')
    ap.add_argument('--version-code', type=int); ap.add_argument('--version-name')
    ap.add_argument('--db', default=os.path.join(ROOT, 'site', 'data', 'site.sqlite'))
    ap.add_argument('--out', default=os.path.join(HERE, 'twa-manifest.json'))
    a = ap.parse_args()
    s = settings(a.db)

    domain = (a.domain or s.get('domain') or '').strip().lower()
    domain = re.sub(r'^https?://', '', domain).strip('/')
    try:
        domain = domain.encode('idna').decode('ascii')              # домен в .рф — в punycode
    except UnicodeError:
        sys.exit(f'Домен «{domain}» не похож на адрес сайта')
    pkg = (a.package or s.get('android_package') or '').strip()
    errors = []
    if not re.fullmatch(r'[a-z0-9-]+(\.[a-z0-9-]+)+', domain):
        errors.append('нет домена: настройка «Домен» в админке или --domain (без https://)')
    if not pkg:
        errors.append('нет имени пакета: настройки → «Приложения» → «Android: имя пакета» или --package')
    elif package_error(pkg):
        errors.append(f'имя пакета {pkg}: {package_error(pkg)}')
    prev = {}
    if os.path.exists(a.out):
        with open(a.out, encoding='utf-8') as fh:
            prev = json.load(fh)
    code = a.version_code or prev.get('appVersionCode') or 1
    ver = a.version_name or prev.get('appVersion') or '1.0.0'
    if code < 1:
        errors.append('--version-code должен быть не меньше 1')
    if errors:
        sys.exit('Не собрано:\n  - ' + '\n  - '.join(errors))

    base = f'https://{domain}'
    icon = lambda n: f'{base}/assets/icons/{n}'
    m = {
        'packageId': pkg, 'host': domain,
        'name': 'Платформа недвижимости', 'launcherName': (a.name or s.get('app_name') or 'Платформа').strip(),
        'display': 'standalone',
        'themeColor': COLOR, 'themeColorDark': COLOR, 'navigationColor': COLOR, 'navigationColorDark': COLOR,
        'navigationDividerColor': COLOR, 'navigationDividerColorDark': COLOR, 'backgroundColor': COLOR,
        'enableNotifications': True,
        'startUrl': '/kabinet/?src=twa',
        'iconUrl': icon('icon-512.png'), 'maskableIconUrl': icon('icon-512.png'), 'monochromeIconUrl': icon('badge-96.png'),
        'splashScreenFadeOutDuration': 300,
        'signingKey': {'path': '../../_private/android/upload.jks', 'alias': 'upload'},   # ключ вне git — docs/ПРИЛОЖЕНИЯ.md
        'appVersionCode': code, 'appVersion': ver,
        'shortcuts': [
            {'name': 'Избранное', 'shortName': 'Избранное', 'url': f'{base}/kabinet/izbrannoe/?src=twa',
             'chosenIconUrl': icon('icon-192.png'), 'chosenMaskableIconUrl': icon('icon-192.png')},
            {'name': 'Записи', 'shortName': 'Записи', 'url': f'{base}/kabinet/zapisi/?src=twa',
             'chosenIconUrl': icon('icon-192.png'), 'chosenMaskableIconUrl': icon('icon-192.png')},
        ],
        'generatorApp': 'bubblewrap-cli',
        'webManifestUrl': f'{base}/manifest.webmanifest',
        'fallbackType': 'webview',                       # нет подходящего браузера — встроенный WebView
        'features': {}, 'alphaDependencies': {'enabled': False},
        'enableSiteSettingsShortcut': True, 'isChromeOSOnly': False, 'isMetaQuest': False,
        'fullScopeUrl': f'{base}/', 'minSdkVersion': 24, 'orientation': 'default',
        'fingerprints': [{'name': f'ключ {i + 1}', 'value': v} for i, v in enumerate(fingerprints(s.get('android_sha256')))],
        'additionalTrustedOrigins': [], 'retainedBundles': [],
    }
    with open(a.out, 'w', encoding='utf-8') as fh:
        json.dump(m, fh, ensure_ascii=False, indent=2)
        fh.write('\n')
    print(f'Готово: {a.out}\n  сайт {base}, пакет {pkg}, версия {ver} ({code}), отпечатков в настройках: {len(m["fingerprints"])}')
    if not m['fingerprints']:
        print('  Отпечатков ещё нет: после первой сборки — bubblewrap fingerprint, затем в настройки «Android: отпечатки SHA-256».')


if __name__ == '__main__':
    main()
