"""Лист для заказчика: 4 экрана в рамках телефона + экраны целиком."""
import os
from PIL import Image, ImageDraw, ImageFont
H = os.path.dirname(os.path.abspath(__file__)); S = os.path.join(H, 'shots')
F = os.path.join(H, 'Manrope.ttf')


def font(sz, w):
    f = ImageFont.truetype(F, sz)
    try:
        f.set_variation_by_axes([w])
    except Exception:
        pass
    return f


def phone(img):
    sc = img.convert('RGB'); W, Hh = sc.size; bz = 22; R = 112
    fr = Image.new('RGBA', (W + 2 * bz, Hh + 2 * bz), (0, 0, 0, 0)); d = ImageDraw.Draw(fr)
    d.rounded_rectangle([0, 0, W + 2 * bz - 1, Hh + 2 * bz - 1], radius=R + bz, fill='#0E0E0F')
    m = Image.new('L', (W, Hh), 0); ImageDraw.Draw(m).rounded_rectangle([0, 0, W - 1, Hh - 1], radius=R, fill=255)
    fr.paste(sc, (bz, bz), m)
    ImageDraw.Draw(fr).rounded_rectangle([bz + W // 2 - 120, bz + 22, bz + W // 2 + 120, bz + 92], radius=36, fill='#000')  # «остров»
    return fr


def wrap(d, text, f, maxw):
    lines, cur = [], ''
    for w in text.split():
        t = (cur + ' ' + w).strip()
        if d.textlength(t, font=f) <= maxw:
            cur = t
        else:
            lines.append(cur); cur = w
    return lines + [cur]


items = [('m1_home', 'Главная', 'Поиск, быстрые фильтры, разделы и ленты квартир. Без рекламного первого экрана.'),
         ('m2_catalog', 'Каталог', 'Название экрана, поиск и фильтры сверху — карточки видны сразу.'),
         ('m3_apartment', 'Квартира', 'Фото от края экрана, цена и параметры коротко, остальное — списком. «Записаться» всегда внизу.'),
         ('m4_filters', 'Фильтры', 'Шторка снизу: все условия на одном экране, на кнопке — сколько квартир найдено.')]
ph = [phone(Image.open(os.path.join(S, n + '.png'))) for n, _, _ in items]
pw, phh = ph[0].size; gap = 90; pad = 110; top = 300
Wt = pad * 2 + 4 * pw + 3 * gap; Ht = top + phh + 330
sh = Image.new('RGB', (Wt, Ht), '#ECEAE6'); d = ImageDraw.Draw(sh)
d.text((pad, 96), 'Приложение «Платформа» — макет экранов', font=font(84, 600), fill='#0E0E0F')
d.ellipse([pad + d.textlength('Приложение «Платформа» — макет экранов', font=font(84, 600)) + 8, 160, pad + d.textlength('Приложение «Платформа» — макет экранов', font=font(84, 600)) + 30, 182], fill='#F5553C')
d.text((pad, 206), 'Только в установленном приложении. Сайт в браузере остаётся прежним. Данные — настоящие с платформа.com.', font=font(40, 500), fill='#6B675F')
x = pad
for (n, t, c), p in zip(items, ph):
    sh.paste(p, (x, top), p)
    ty = top + phh + 50
    d.text((x + 10, ty), t, font=font(52, 650), fill='#0E0E0F')
    for i, line in enumerate(wrap(d, c, font(36, 500), pw - 20)):
        d.text((x + 10, ty + 78 + i * 50), line, font=font(36, 500), fill='#4A463F')
    x += pw + gap
sh.save(os.path.join(H, 'Макет_приложения_экраны.jpg'), quality=90)

# экраны целиком
fl = [Image.open(os.path.join(S, n + '_full.png')).convert('RGB') for n in ('m1_home', 'm2_catalog', 'm3_apartment')]
names = ['Главная — целиком', 'Каталог — целиком', 'Квартира — целиком']
fh = max(i.height for i in fl); W2 = pad * 2 + sum(i.width for i in fl) + 2 * gap
s2 = Image.new('RGB', (W2, fh + 260), '#ECEAE6'); d2 = ImageDraw.Draw(s2); x = pad
for im, t in zip(fl, names):
    d2.text((x, 90), t, font=font(56, 650), fill='#0E0E0F')
    m = Image.new('L', im.size, 0); ImageDraw.Draw(m).rounded_rectangle([0, 0, im.width - 1, im.height - 1], radius=60, fill=255)
    s2.paste(im, (x, 200), m); x += im.width + gap
s2.save(os.path.join(H, 'Макет_приложения_целиком.jpg'), quality=88)
print(sh.size, s2.size)
