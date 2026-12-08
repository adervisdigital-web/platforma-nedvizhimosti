"""Проверки tools/pull_backup.py без сервера: хранение последних N копий, проверка целостности базы. py -3 -X utf8 tools/test_pull_backup.py"""
import os, sqlite3, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import pull_backup as pb

errors = []
def ok(name, cond):
    print(('OK  ' if cond else 'FAIL') + ' ' + name)
    if not cond: errors.append(name)

with tempfile.TemporaryDirectory() as d:
    for i in range(1, 18):
        open(os.path.join(d, f'site-202612{i:02d}-054002.sqlite'), 'wb').close()
    open(os.path.join(d, 'other.txt'), 'w').close()
    gone = pb.rotate(d, 14)
    left = sorted(f for f in os.listdir(d) if f.endswith('.sqlite'))
    ok('хранятся 14 последних', len(left) == 14 and left[0] == 'site-20261204-054002.sqlite' and len(gone) == 3)
    ok('чужие файлы не трогаем', os.path.exists(os.path.join(d, 'other.txt')))

    good = os.path.join(d, 'good.sqlite')
    con = sqlite3.connect(good); con.execute('create table t(x)'); con.execute('insert into t values (1)'); con.commit(); con.close()
    try: pb.check_db(good); ok('целая база — принимается', True)
    except SystemExit: ok('целая база — принимается', False)
    bad = os.path.join(d, 'bad.sqlite'); open(bad, 'wb').write(b'<html>login page</html>')
    try: pb.check_db(bad); ok('не база (страница ошибки) — отказ', False)
    except SystemExit: ok('не база (страница ошибки) — отказ', True)

print('errors=' + str(errors))
sys.exit(1 if errors else 0)
