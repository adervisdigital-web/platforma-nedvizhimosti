"""capacitor.config.json и экран без сети (www/index.html) для приложения на iPhone.

    python3 apps/ios/make_config.py [--domain p.example.ru] [--bundle ru.platforma.kabinet] [--name Платформа] [--phone "+7 965 500-29-18"]
        [--db site/data/site.sqlite]

Приложение открывает личный кабинет https://<домен>/kabinet/?src=ios (server.url) и ходит только по этому домену; ссылки на
другие адреса (Telegram, карты) Capacitor открывает в Safari. Не загрузилось (нет сети) — показывается www/index.html (server.errorPath).
Домен, Bundle ID, название и телефон — из настроек сайта, если не заданы аргументами (база только для чтения).
В CI (.github/workflows/ios.yml) значения передаются аргументами из переменных репозитория."""
import argparse, html, json, os, pathlib, re, sqlite3, sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))


def settings(db):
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


OFFLINE = """<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Нет сети · Платформа недвижимости</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0E0E0F; color: #F4F2EE;
    padding: calc(24px + env(safe-area-inset-top)) 24px calc(24px + env(safe-area-inset-bottom));
    font: 400 17px/1.5 -apple-system, system-ui, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
  main { width: 100%; max-width: 360px; text-align: center; }
  svg { width: 58px; height: 55px; margin-bottom: 26px; }
  h1 { margin: 0 0 10px; font-weight: 300; font-size: 44px; letter-spacing: -.02em; }
  h1 i { display: inline-block; width: .17em; height: .17em; margin-left: .06em; border-radius: 50%; background: #F5553C; }
  p { margin: 0 0 28px; color: rgba(244, 242, 238, .72); }
  a { display: flex; align-items: center; justify-content: center; min-height: 50px; margin-top: 10px; border-radius: 999px; font-weight: 600; text-decoration: none; }
  .btn { background: #D83C24; color: #fff; }
  .gh { color: #F4F2EE; box-shadow: inset 0 0 0 1.5px rgba(244, 242, 238, .4); }
</style>
</head>
<body>
<main>
  <svg viewBox="0 0 76 72" aria-hidden="true"><path d="M0 72 V24 A24 24 0 0 1 48 24 V72 H33 V26 A9 9 0 0 0 15 26 V72 Z" fill="#F4F2EE"/><circle cx="67" cy="63" r="9" fill="#F5553C"/></svg>
  <h1>Нет сети<i></i></h1>
  <p>Проверьте интернет — кабинет откроется, как только связь вернётся. Позвонить менеджеру можно и без интернета.</p>
  <a class="btn" href="{start}">Повторить</a>
  <a class="gh" href="tel:{tel}">{phone}</a>
</main>
</body>
</html>
"""


def main():
    ap = argparse.ArgumentParser(description='capacitor.config.json и экран без сети для iOS')
    ap.add_argument('--domain'); ap.add_argument('--bundle'); ap.add_argument('--name'); ap.add_argument('--phone')
    ap.add_argument('--db', default=os.path.join(ROOT, 'site', 'data', 'site.sqlite'))
    a = ap.parse_args()
    s = settings(a.db)
    domain = re.sub(r'^https?://', '', (a.domain or s.get('domain') or '').strip().lower()).strip('/')
    try:
        domain = domain.encode('idna').decode('ascii')
    except UnicodeError:
        sys.exit(f'Домен «{domain}» не похож на адрес сайта')
    bundle = (a.bundle or s.get('ios_bundle_id') or '').strip()
    errors = []
    if not re.fullmatch(r'[a-z0-9-]+(\.[a-z0-9-]+)+', domain):
        errors.append('нет домена: настройка «Домен» в админке или --domain')
    if not re.fullmatch(r'[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+', bundle):
        errors.append('нет Bundle ID (латиница, цифры, «-» и точки, например ru.platforma.kabinet): настройки → «Приложения» или --bundle')
    if errors:
        sys.exit('Не собрано:\n  - ' + '\n  - '.join(errors))
    name = (a.name or s.get('app_name') or 'Платформа').strip()
    phone = (a.phone or s.get('phone') or '+7 965 500-29-18').strip()
    start = f'https://{domain}/kabinet/?src=ios'
    config = {
        'appId': bundle, 'appName': name, 'webDir': 'www',
        'server': {'url': start, 'errorPath': 'index.html'},
        'ios': {'appendUserAgent': 'PlatformaApp-iOS', 'limitsNavigationsToAppBoundDomains': False},
        'plugins': {'PushNotifications': {'presentationOptions': ['badge', 'sound', 'banner', 'list']}},
    }
    with open(os.path.join(HERE, 'capacitor.config.json'), 'w', encoding='utf-8') as fh:
        json.dump(config, fh, ensure_ascii=False, indent=2)
        fh.write('\n')
    os.makedirs(os.path.join(HERE, 'www'), exist_ok=True)
    page = OFFLINE.replace('{start}', html.escape(start)).replace('{tel}', html.escape(re.sub(r'[^\d+]', '', phone))).replace('{phone}', html.escape(phone))
    with open(os.path.join(HERE, 'www', 'index.html'), 'w', encoding='utf-8') as fh:
        fh.write(page)
    print(f'Готово: capacitor.config.json и www/index.html — {start}, {bundle}, «{name}»')


if __name__ == '__main__':
    main()
