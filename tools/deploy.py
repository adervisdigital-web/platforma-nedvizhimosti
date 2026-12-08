"""Выкладка рабочего сайта на Reg.ru по SSH (инструкция — docs/ПЕРЕЕЗД_REG_RU.md).

    py -3 -X utf8 tools/deploy.py --target user@host:/путь/к/site [--php php] [--public /путь/к/корню/домена] [--port 22] [--dry-run] [--full]

Что уходит: папка site/ без базы, копий и документов сделок (data/, кроме стартовых данных data/seed/), без фото
(public/uploads/, кроме .htaccess), без app/local.php, tests/_tmp/, site/tools/, демо-кабинета витрины (public/kabinet.html)
и служебного. Архив tar.gz идёт в ssh: на сервере распаковывается в каталог сайта (tar xzf -), затем php app/cli.php migrate.

--dry-run  ничего не отправляет: печатает файлы и что изменилось с прошлой выкладки на этот адрес.
--full     отправить все файлы (по умолчанию после первой выкладки уходят только изменённые).
--public   корень домена — отдельная папка (Reg.ru: панель не принимает ссылку вместо корня, поэтому там лежит сам public/,
           а site/public — ссылка на него). Файлы public/ идут туда; tar распаковывает из общей папки — через ссылку он не пишет.
Из Git Bash пути сервера (--php, --public) передавать с MSYS_NO_PATHCONV=1, иначе они станут путями Windows (скрипт это заметит).
Состояние (хеши выложенных файлов) — tools/.deploy_state.json, не в git. Файлы, удалённые из репозитория,
на сервере не удаляются — их список печатается, удалить при необходимости вручную."""
import argparse, hashlib, io, json, os, posixpath, re, shlex, shutil, subprocess, sys, tarfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SITE = os.path.join(ROOT, 'site')
STATE = os.path.join(ROOT, 'tools', '.deploy_state.json')

KEEP = {'public/uploads/.htaccess'}                      # без него в uploads выполнялись бы загруженные скрипты
ALLOW = ('data/seed/',)                                  # стартовые данные — нужны командам seed и seed:details
SKIP_PREFIX = ('data/', 'public/uploads/', 'uploads/', 'tests/_tmp/', 'tools/')
SKIP_FILES = {'app/local.php', 'public/kabinet.html', 'preview.png'}
SKIP_PARTS = {'__pycache__', '.git', '.idea', '.vscode', 'node_modules'}
SKIP_SUFFIX = ('.pyc', '.bak', '.log', '.tmp', '.sqlite', '.sqlite-wal', '.sqlite-shm', '.DS_Store', 'Thumbs.db')


def wanted(rel):
    if rel in KEEP:
        return True
    if rel in SKIP_FILES or rel.endswith(SKIP_SUFFIX) or any(p in SKIP_PARTS for p in rel.split('/')):
        return False
    return rel.startswith(ALLOW) or not rel.startswith(SKIP_PREFIX)


def collect():
    out = {}
    for d, dirs, names in os.walk(SITE):
        dirs[:] = [x for x in dirs if x not in SKIP_PARTS]
        for n in names:
            p = os.path.join(d, n)
            rel = os.path.relpath(p, SITE).replace(os.sep, '/')
            if wanted(rel):
                with open(p, 'rb') as fh:
                    out[rel] = hashlib.md5(fh.read()).hexdigest()
    return dict(sorted(out.items()))


# Куда распаковывать на сервере и как назвать файлы в архиве. Без public — всё в каталог сайта;
# с public — из их общей папки: «<сайт>/app/…» и «<корень домена>/…» вместо «public/…».
def layout(site, public=None):
    site = posixpath.normpath(site)
    if not public:
        return site, lambda r: r
    if not public.startswith('/'):
        raise ValueError('--public: нужен абсолютный путь на сервере')
    public = posixpath.normpath(public)
    if public == site or public.startswith(site + '/'):
        raise ValueError('--public внутри каталога сайта — параметр не нужен')
    base = posixpath.commonpath([site, public])
    if base == '/':
        raise ValueError('у каталога сайта и --public нет общей папки (кроме корня диска)')
    sp, pp = posixpath.relpath(site, base), posixpath.relpath(public, base)
    return base, lambda r: pp + r[len('public'):] if r.startswith('public/') else sp + '/' + r


# Git Bash, вызывая программу Windows, переписывает «/opt/php/…» в «C:/Program Files/Git/opt/php/…».
def windows_path(v):
    return bool(re.match(r'^[A-Za-z]:[\\/]', v or ''))


def pack(rels, arc=lambda r: r):
    buf = io.BytesIO()
    with tarfile.open(fileobj=buf, mode='w:gz') as t:
        for rel in rels:
            p = os.path.join(SITE, rel)
            ti = t.gettarinfo(p, arcname=arc(rel))
            ti.mode, ti.uid, ti.gid, ti.uname, ti.gname = 0o644, 0, 0, '', ''
            with open(p, 'rb') as fh:
                t.addfile(ti, fh)
    return buf.getvalue()


def main():
    ap = argparse.ArgumentParser(description='Выкладка site/ на хостинг по SSH')
    ap.add_argument('--target', required=True, help='user@host:/путь/к/site — каталог, где лежат app/, public/ …')
    ap.add_argument('--php', default='php', help='PHP на сервере (на Reg.ru бывает /opt/php82/bin/php)')
    ap.add_argument('--public', help='абсолютный путь на сервере к корню домена, если это отдельная папка (файлы public/ — туда)')
    ap.add_argument('--port', type=int, default=22)
    ap.add_argument('--dry-run', action='store_true')
    ap.add_argument('--full', action='store_true')
    a = ap.parse_args()
    if ':' not in a.target or not a.target.split(':', 1)[1].startswith('/'):
        sys.exit('--target: user@host:/абсолютный/путь')
    host, path = a.target.split(':', 1)
    for name, v in (('--php', a.php), ('--public', a.public), ('--target', path)):
        if windows_path(v):
            sys.exit(f'{name} = {v}: похоже, Git Bash переписал путь сервера в путь Windows. '
                     'Запустите с MSYS_NO_PATHCONV=1 перед командой (или из PowerShell).')
    try:
        base, arc = layout(path, a.public)
    except ValueError as e:
        sys.exit(str(e))

    files = collect()
    state = {}
    if os.path.exists(STATE):
        with open(STATE, encoding='utf-8') as fh:
            state = json.load(fh)
    prev = state.get(a.target, {})
    new = [r for r in files if r not in prev]
    changed = [r for r in files if r in prev and prev[r] != files[r]]
    gone = [r for r in prev if r not in files]
    send = list(files) if a.full or not prev else new + changed
    size = sum(os.path.getsize(os.path.join(SITE, r)) for r in send)

    print(f"Выкладка на {a.target}{'  (пробный запуск — ничего не отправлено)' if a.dry_run else ''}")
    if a.public:
        print(f"  public/ → {a.public} (распаковка из {base})")
    print(f"  файлов в site/: {len(files)}; к отправке: {len(send)}, {size / 1048576:.1f} МБ"
          + ('' if prev else ' — первая выкладка на этот адрес'))
    if prev:
        print(f"  новых: {len(new)}, изменённых: {len(changed)}, нет в репозитории (на сервере останутся): {len(gone)}")
    for r in send:
        print(('  + ' if r in new or not prev else '  ~ ') + 'site/' + r)
    for r in gone:
        print('  - site/' + r)
    git = subprocess.run(['git', '-C', ROOT, 'status', '--porcelain', '--', 'site'], capture_output=True, text=True, encoding='utf-8')
    if git.stdout.strip():
        print('  Внимание: в site/ есть незакоммиченные изменения — они тоже уйдут.')
    if a.dry_run:
        return
    if not send:
        print('Нечего отправлять.')
        return
    if not shutil.which('ssh'):
        sys.exit('Не найден ssh (OpenSSH-клиент Windows: «Параметры → Приложения → Дополнительные компоненты»).')
    q = shlex.quote(path)
    dirs = ' '.join(shlex.quote(d) for d in [path] + ([a.public] if a.public else []))
    remote = f"mkdir -p {dirs} && tar xzf - -C {shlex.quote(base)} && cd {q} && {a.php} app/cli.php migrate"
    r = subprocess.run(['ssh', '-p', str(a.port), host, remote], input=pack(send, arc))
    if r.returncode != 0:
        sys.exit(f'Выкладка не удалась (ssh вернул {r.returncode}). Состояние не изменено — следующий запуск отправит те же файлы.')
    state[a.target] = files
    with open(STATE, 'w', encoding='utf-8') as fh:
        json.dump(state, fh, ensure_ascii=False, indent=0)
    print(f"Готово. Проверка сервера: ssh {host} \"cd {q} && {a.php} app/cli.php check:server\"")


if __name__ == '__main__':
    main()
