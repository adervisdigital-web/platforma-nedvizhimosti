"""Уменьшенные копии фото в WebP: для каждого JPG в public/assets/img — <имя>-480.webp, -960.webp, -1600.webp
(шире оригинала не растягиваем: копия получает ширину оригинала) и -1920.webp для фото шире 1600 (фото-шапки).
Их берут pn_img_attrs() (srcset) и PN.img() в data.js. Готовые размеры JPG (<имя>-1280.jpg, -1920.jpg — make_hero_sizes.py)
и og-main.jpg (превью в мессенджерах — только JPG) пропускаются. Уже сделанные копии не пересоздаются, если JPG не новее.
После новых фото — запустить снова: py -3 site/tools/make_webp.py"""
import os, re, sys
from PIL import Image

ROOT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'public', 'assets', 'img')
WIDTHS = [480, 960, 1600]
SKIP = re.compile(r'-\d{3,4}\.jpg$|^og-')
made = skipped = 0
before = after = 0
for dp, dn, fn in os.walk(ROOT):
    for f in sorted(fn):
        if not f.lower().endswith('.jpg') or SKIP.search(f):
            continue
        src = os.path.join(dp, f)
        base = src[:-4]
        im = Image.open(src)
        im = im.convert('RGB')
        w0, h0 = im.size
        widths = WIDTHS + ([1920] if w0 > 1600 else [])
        before += os.path.getsize(src)
        for w in widths:
            out = f'{base}-{w}.webp'
            if os.path.exists(out) and os.path.getmtime(out) >= os.path.getmtime(src):
                skipped += 1; after += os.path.getsize(out) if w == 960 else 0
                continue
            tw = min(w, w0)
            img = im if tw == w0 else im.resize((tw, round(h0 * tw / w0)), Image.LANCZOS)
            img.save(out, 'WEBP', quality=78, method=6)
            made += 1
            if w == 960:
                after += os.path.getsize(out)
print(f'сделано {made}, уже были {skipped}; JPG всего {before // 1024} КБ, копии 960 px всего {after // 1024} КБ')
