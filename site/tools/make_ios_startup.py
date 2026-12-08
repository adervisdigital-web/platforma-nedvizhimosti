"""Стартовые экраны iPhone для приложения с экрана «Домой» (apple-touch-startup-image): тёмные, цвета заставки «П.» (#0E0E0F).
Без них iPhone при запуске показывает белый экран, а затем — тёмную заставку (вспышка). Картинка нужна точно под экран
устройства, поэтому — по одной на размер. Разметку <link> делает app/templates/ios_startup.php из того же списка (PN_IOS_STARTUP).
Запуск из корня репозитория: py -3 site/tools/make_ios_startup.py"""
import os, re
from PIL import Image

SITE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(SITE, 'public', 'assets', 'icons', 'startup')
SRC = open(os.path.join(SITE, 'app', 'pwa.php'), encoding='utf-8').read()
devices = re.findall(r"\[(\d+), (\d+), (\d)\]", SRC[SRC.index('PN_IOS_STARTUP'):SRC.index('];', SRC.index('PN_IOS_STARTUP'))])
os.makedirs(OUT, exist_ok=True)
for w, h, r in devices:
    W, H = int(w) * int(r), int(h) * int(r)
    p = os.path.join(OUT, f'ios-{W}x{H}.png')
    Image.new('RGB', (W, H), (14, 14, 15)).save(p, optimize=True)
    print(p, os.path.getsize(p))
