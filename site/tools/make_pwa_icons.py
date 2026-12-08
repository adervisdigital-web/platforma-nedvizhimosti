"""Значок push-уведомлений для строки состояния Android: public/assets/icons/badge-96.png.
Знак «П.» белым на прозрачном (Android красит значок сам, цвет не важен — нужна форма). Запуск из папки site: py -3 tools/make_pwa_icons.py
Обычные иконки приложения (192/512, они же maskable — знак в безопасной зоне) делает tools/make_icons.py."""
import os
from PIL import Image, ImageDraw

SITE = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
OUT = os.path.join(SITE, 'public', 'assets', 'icons', 'badge-96.png')

S, SS = 96, 8                      # размер и сглаживание (рисуем в 8 раз крупнее)
SC = 80 / 76                       # знак (viewBox 76×72) шириной 80 px из 96, по центру
OX, OY = (S - 76 * SC) / 2, (S - 72 * SC) / 2
m = Image.new('L', (S * SS, S * SS), 0)
d = ImageDraw.Draw(m)
P = lambda x, y: ((OX + x * SC) * SS, (OY + y * SC) * SS)
d.pieslice([P(0, 0), P(48, 48)], 180, 360, fill=255)           # арка: R 24
d.rectangle([P(0, 24), P(48, 72)], fill=255)
d.pieslice([P(15, 17), P(33, 35)], 180, 360, fill=0)           # проём: r 9
d.rectangle([P(15, 26), P(33, 72)], fill=0)
d.ellipse([P(58, 54), P(76, 72)], fill=255)                    # точка Ø18
m = m.resize((S, S), Image.LANCZOS)
img = Image.new('RGBA', (S, S), (255, 255, 255, 0))
img.putalpha(m)
img.save(OUT, optimize=True)
print('ok', OUT)
