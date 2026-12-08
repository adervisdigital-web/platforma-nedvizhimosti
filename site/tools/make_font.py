"""Manrope для сайта: один вариативный файл (насыщенность 200–800), только нужные знаки → public/assets/fonts/manrope.woff.
Источник — tools/fonts/Manrope[wght].ttf (OFL). woff2 требует модуль brotli — без него woff (zlib), ~40 КБ.
Запуск из корня репозитория: py -3 site/tools/make_font.py"""
import os, sys
from fontTools import subset

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
SRC = os.path.join(ROOT, 'tools', 'fonts', 'Manrope[wght].ttf')
OUT = os.path.join(ROOT, 'site', 'public', 'assets', 'fonts', 'manrope.woff')
# латиница, кириллица (с украинскими/казахскими буквами — встречаются в адресах), пунктуация, ₽, €, №, ™, стрелки, математика
UNICODES = ('U+0020-007E,U+00A0-00FF,U+0131,U+0152-0153,U+02C6,U+02DA,U+02DC,U+0400-045F,U+0490-0491,U+04B0-04B1,'
            'U+2000-206F,U+20AC,U+20BD,U+2116,U+2122,U+2190-2199,U+2212,U+2215,U+2248,U+2260,U+2264-2265,U+25CF,U+2713,U+FEFF')
os.makedirs(os.path.dirname(OUT), exist_ok=True)
subset.main([SRC, f'--unicodes={UNICODES}', '--layout-features=*', '--flavor=woff', f'--output-file={OUT}'])
print(OUT, os.path.getsize(OUT), 'байт')
