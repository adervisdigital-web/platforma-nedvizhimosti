"""Копия базы рабочего сайта — на этот компьютер (резерв вне хостинга: если с аккаунтом Reg.ru что-то случится, заявки и клиенты не пропадут).

Берёт самую свежую копию из ~/platforma/site/data/backups (её раз в сутки делает cron backup:run), проверяет, что это целая база SQLite
(integrity_check), кладёт в _private/backups/ (папка в .gitignore) и хранит последние --keep (по умолчанию 14).
В копии — персональные данные клиентов: папку не синхронизировать с облаком, не пересылать.

  py -3 -X utf8 tools/pull_backup.py [--host ssh-host] [--keep 14] [--dry-run]

Раз в сутки (Планировщик Windows, создать один раз — только с согласия владельца данных):
  schtasks /Create /SC DAILY /ST 10:00 /TN "Platforma backup" /TR "py -3 -X utf8 \"<путь к репозиторию>\\tools\\pull_backup.py\""
"""
import argparse, os, sqlite3, subprocess, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
REMOTE_DIR = '~/platforma/site/data/backups'


def newest_remote(host: str) -> str:
    out = subprocess.run(['ssh', '-o', 'ConnectTimeout=15', host, f'ls -1t {REMOTE_DIR}/site-*.sqlite 2>/dev/null | head -1'],
                         capture_output=True, text=True, timeout=60)
    name = out.stdout.strip()
    if out.returncode != 0 or not name.endswith('.sqlite'):
        raise SystemExit(f'на сервере нет копий базы ({out.stderr.strip() or "пусто"}) — проверьте cron backup:run')
    return name


def check_db(path: str) -> None:
    with open(path, 'rb') as f:
        if f.read(16) != b'SQLite format 3\x00':
            raise SystemExit(f'{path}: не база SQLite')
    con = sqlite3.connect(f'file:{path}?mode=ro', uri=True)
    try:
        res = con.execute('pragma integrity_check').fetchone()[0]
    finally:
        con.close()
    if res != 'ok':
        raise SystemExit(f'{path}: integrity_check — {res}')


def rotate(folder: str, keep: int) -> list:
    """Оставить последние keep копий (по имени: site-ГГГГММДД-ЧЧММСС.sqlite). Возвращает удалённые."""
    files = sorted(f for f in os.listdir(folder) if f.startswith('site-') and f.endswith('.sqlite'))
    gone = files[:-keep] if keep > 0 and len(files) > keep else []
    for f in gone:
        os.remove(os.path.join(folder, f))
    return gone


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument('--host', default='ssh-host')
    ap.add_argument('--keep', type=int, default=14)
    ap.add_argument('--dry-run', action='store_true', help='только показать, что будет скачано')
    ap.add_argument('--dest', default=os.path.join(ROOT, '_private', 'backups'))
    a = ap.parse_args()
    remote = newest_remote(a.host)
    local = os.path.join(a.dest, os.path.basename(remote))
    if a.dry_run:
        print(f'скачал бы: {a.host}:{remote} → {local}')
        return
    os.makedirs(a.dest, exist_ok=True)
    if os.path.exists(local):
        print(f'уже есть: {local}')
    else:
        part = local + '.part'
        r = subprocess.run(['scp', '-q', '-o', 'ConnectTimeout=15', f'{a.host}:{remote}', part], timeout=600)
        if r.returncode != 0:
            raise SystemExit('scp не удался')
        check_db(part)
        os.replace(part, local)
        print(f'скачано и проверено: {local} ({os.path.getsize(local) // 1024} КБ)')
    for f in rotate(a.dest, a.keep):
        print(f'удалена старая копия: {f}')


if __name__ == '__main__':
    sys.exit(main())
