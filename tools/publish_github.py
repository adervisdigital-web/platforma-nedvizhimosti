"""Выкладка проекта на GitHub одним очищенным снимком — без внутренних данных.

Репозиторий на GitHub публичный. Локальная история содержит внутреннее (данные хостинга, логины админки, служебные номера),
поэтому на GitHub уходит не история, а один коммит поверх origin/main: дерево текущего HEAD, в котором такие места заменены.
Локальные файлы и ветки не меняются. Перед отправкой снимок проверяется ещё раз — нашлось запретное — отказ.

Правила замены лежат в _private/github_publish.json (папка в .gitignore: правила сами содержат то, что прячут):
  {"replace": [[регулярка, замена, null или [".md", …]], …], "forbidden": [регулярка, …], "exclude": ["папка/", …]}
Регулярки замены тоже считаются запретными. Без файла правил скрипт не работает.

  py -3 -X utf8 tools/publish_github.py            — проверка и что изменится (ничего не отправляет)
  py -3 -X utf8 tools/publish_github.py --yes      — отправить в origin main (GitHub Pages обновится сам)

Паролей, токенов и ссылок с логином в репозитории нет и не должно быть: секреты живут только в настройках сайта на сервере
и в _private/. Новое внутреннее, что появится в AGENTS.md или docs/, — добавить в файл правил.
"""
import argparse
import json
import os
import re
import subprocess
import sys
import tempfile
from datetime import date

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
RULES = os.path.join(ROOT, '_private', 'github_publish.json')

# Общие признаки секретов — проверяются всегда, вдобавок к правилам из файла
GENERIC = [
    r'[0-9]{8,10}:AA[A-Za-z0-9_-]{30,}',                        # токен Telegram-бота
    r'gh[pousr]_[A-Za-z0-9]{30,}', r'github_pat_[A-Za-z0-9_]{20,}', r'sk-ant-[A-Za-z0-9_-]{20,}', r'AKIA[0-9A-Z]{16}',
    r'-----BEGIN [A-Z ]*PRIVATE KEY-----[A-Za-z0-9+/=\s]{80,}',  # настоящий ключ (в тестах — короткие заглушки)
    r'[?&]login=[^&\s"\']+&password=[^&\s"\']+',                # ссылка с логином и паролем
]


def git(*args, inp=None, env=None):
    r = subprocess.run(['git', *args], cwd=ROOT, input=inp, capture_output=True, env=env)
    if r.returncode != 0:
        sys.exit('git ' + ' '.join(args) + ' — ошибка:\n' + r.stderr.decode('utf-8', 'replace'))
    return r.stdout


def grep_files(rev, pattern):
    """Текстовые файлы ревизии, где есть совпадение (-I — без двоичных, -P — регулярки как в Python)."""
    r = subprocess.run(['git', 'grep', '-z', '-l', '-I', '-P', '-e', pattern, rev], cwd=ROOT, capture_output=True)   # -e: регулярка с «-» в начале — не ключ
    if r.returncode not in (0, 1):
        sys.exit('git grep — ошибка:\n' + r.stderr.decode('utf-8', 'replace'))
    pref = (rev + ':').encode()
    return [p[len(pref):].decode('utf-8') for p in r.stdout.split(b'\0') if p]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--yes', action='store_true', help='отправить на GitHub')
    ap.add_argument('--remote', default='origin')
    ap.add_argument('--branch', default='main')
    a = ap.parse_args()

    if not os.path.isfile(RULES):
        sys.exit(f'Нет файла правил {RULES} — без него не публикую (см. описание в начале скрипта).')
    rules = json.load(open(RULES, encoding='utf-8'))
    replace = [(p, r, tuple(e) if e else None) for p, r, e in rules.get('replace', [])]
    forbidden = GENERIC + rules.get('forbidden', []) + [p for p, _, _ in replace]

    if git('status', '--porcelain', '--untracked-files=no').strip():
        print('Внимание: есть незакоммиченные изменения — на GitHub уйдёт только закоммиченное (HEAD).')
    git('fetch', a.remote, a.branch)
    base = git('rev-parse', 'FETCH_HEAD').decode().strip()
    head = git('rev-parse', 'HEAD').decode().strip()

    fd, idx = tempfile.mkstemp(prefix='pn_pub_index_'); os.close(fd); os.unlink(idx)
    env = dict(os.environ, GIT_INDEX_FILE=idx)
    changed = []
    try:
        git('read-tree', 'HEAD', env=env)
        modes = {}
        for line in git('ls-tree', '-r', '-z', 'HEAD').split(b'\0'):
            if line:
                meta, path = line.split(b'\t', 1)
                modes[path.decode('utf-8')] = meta.split()[0].decode()
        if replace:
            for path in grep_files('HEAD', '|'.join(f'(?:{p})' for p, _, _ in replace)):
                data = git('cat-file', 'blob', 'HEAD:' + path).decode('utf-8')
                new = data
                for pat, rep, exts in replace:
                    if exts is None or path.lower().endswith(exts):
                        new = re.sub(pat, lambda m: rep, new)
                if new != data:
                    sha = git('hash-object', '-w', '--no-filters', '--stdin', inp=new.encode('utf-8')).decode().strip()
                    git('update-index', '--index-info', inp=f'{modes[path]} {sha}\t{path}\n'.encode('utf-8'), env=env)
                    changed.append(path)
        excluded = 0
        for pref in rules.get('exclude', []):                          # папки, которые на GitHub не нужны (внутренние документы)
            n = sum(1 for p in modes if p.startswith(pref))
            if n:
                git('rm', '--cached', '-r', '-q', '--ignore-unmatch', '--', pref, env=env)
                excluded += n
                changed = [p for p in changed if not p.startswith(pref)]
        tree = git('write-tree', env=env).decode().strip()
    finally:
        if os.path.exists(idx):
            os.unlink(idx)

    print(f'не публикуются (exclude): {", ".join(rules.get("exclude", [])) or "—"} — файлов {excluded}')
    print(f'очищено файлов: {len(changed)}')
    for p in changed:
        print('  ~', p)
    left = {}
    for i, pat in enumerate(forbidden):
        for p in grep_files(tree, pat):
            left.setdefault(p, []).append('общее' if i < len(GENERIC) else 'правило')
    if left:
        print('ОТКАЗ: в снимке остались запретные места (что именно — по правилам в _private/github_publish.json):')
        for p, kinds in left.items():
            print('  !', p, '—', ', '.join(sorted(set(kinds))))
        sys.exit(1)
    if git('rev-parse', base + '^{tree}').decode().strip() == tree:
        print('На GitHub уже это же — отправлять нечего.')
        return
    stat = git('diff', '--shortstat', base, tree).decode().strip()
    print(f'{a.remote}/{a.branch} {base[:7]} → снимок HEAD {head[:7]}: {stat}')
    if not a.yes:
        print('Проверка пройдена. Отправить: py -3 -X utf8 tools/publish_github.py --yes')
        return
    subj = git('log', '-1', '--format=%s', 'HEAD').decode('utf-8').strip()
    msg = (f'Снимок проекта на {date.today():%d.%m.%Y} (локально {head[:7]})\n\n'
           f'Последнее изменение: {subj}\n\n'
           'Опубликован очищенный снимок без внутренних данных (tools/publish_github.py); подробная история ведётся локально.\n')
    commit = git('commit-tree', tree, '-p', base, inp=msg.encode('utf-8')).decode().strip()
    out = subprocess.run(['git', 'push', a.remote, f'{commit}:refs/heads/{a.branch}'], cwd=ROOT, capture_output=True)
    sys.stdout.write(out.stdout.decode('utf-8', 'replace')); sys.stdout.write(out.stderr.decode('utf-8', 'replace'))
    if out.returncode != 0:
        sys.exit('push не прошёл')
    print(f'Отправлено: {commit[:7]} → {a.remote}/{a.branch}')


if __name__ == '__main__':
    main()
