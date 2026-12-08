"""Макет экранов приложения из настоящих данных платформа.com (main.html.json). py -3 -X utf8 gen.py"""
import json, re, os
HERE = os.path.dirname(os.path.abspath(__file__))
D = json.load(open(os.path.join(HERE, 'main.html.json'), encoding='utf-8'))
IMG = 'https://xn--80aa5afjdkos.com/assets/img/'
NB = '\u00a0'
APPBAR = open(r'C:/Users/MSI/Desktop/ПЛАТФОРМА -приложение/site/app/templates/appbar.php', encoding='utf-8').read()
PA = ''.join(re.findall(r'<symbol id="pa-[a-z]+".*?</symbol>', APPBAR, re.S))

S = 'fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"'
DOT = '<circle cx="{}" cy="{}" r="{}" fill="#F5553C"/>'
ICONS = {
    'search': f'<circle cx="11" cy="11" r="6.5" {S}/><path d="M16 16l4.5 4.5" {S}/>',
    'filter': f'<path d="M4 7h9.5M18.5 7H20M4 17h3.5M12.5 17H20" {S}/><circle cx="16" cy="7" r="2.3" {S}/><circle cx="10" cy="17" r="2.3" {S}/>',
    'map': f'<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0c0 5-6.5 11-6.5 11z" {S}/>' + DOT.format(12, 10, 2.3),
    'sort': f'<path d="M7 5v14M4 16l3 3 3-3M17 19V5M14 8l3-3 3 3" {S}/>',
    'chev': f'<path d="M9.5 5.5 16 12l-6.5 6.5" {S}/>',
    'chevd': f'<path d="M6.5 9.5 12 15l5.5-5.5" {S}/>',
    'heart': '<path d="M12 20.3s-8-4.7-8-10.6A4.6 4.6 0 0 1 12 6.9a4.6 4.6 0 0 1 8 2.8c0 5.9-8 10.6-8 10.6z" style="fill:var(--hfill,none)" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>',
    'cmp': f'<rect x="3.5" y="5.5" width="7.5" height="13" rx="1.8" {S}/><rect x="13" y="5.5" width="7.5" height="13" rx="1.8" {S}/>',
    'share': f'<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 13v6.5h14V13" {S}/>',
    'back': '<path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>',
    'phone': f'<path d="M5.2 3.8h3.6l1.9 4.8-2.4 1.5a11 11 0 0 0 5.6 5.6l1.5-2.4 4.8 1.9v3.6a2 2 0 0 1-2.2 2A16.5 16.5 0 0 1 3.2 6a2 2 0 0 1 2-2.2z" {S}/>',
    'pct': f'<path d="M18 5 6 19" {S}/><circle cx="7" cy="7" r="2.6" {S}/>' + DOT.format(17, 17, 2.8),
    'shield': f'<path d="M12 3.2 19 6v5.2c0 4.4-2.9 8.1-7 9.6-4.1-1.5-7-5.2-7-9.6V6z" {S}/><path d="m8.8 12 2.2 2.2 4.3-4.4" {S}/>',
    'doc': f'<path d="M6 3.5h8l4 4v13H6z" {S}/><path d="M9 12h6M9 15.5h6M9 8.5h3" {S}/>',
    'plan': f'<rect x="3.5" y="3.5" width="17" height="17" rx="2.2" {S}/><path d="M3.5 11.5h7V3.5M10.5 15.5v5M14.5 11.5h6" {S}/>',
    'list': f'<path d="M9 6.5h11M9 12h11M9 17.5h11" {S}/><circle cx="4.6" cy="6.5" r="1.2" fill="currentColor"/><circle cx="4.6" cy="12" r="1.2" fill="currentColor"/><circle cx="4.6" cy="17.5" r="1.2" fill="currentColor"/>',
    'zk': f'<path d="M5 20.5V6l8-2.5v17M13 9h6v11.5M3.5 20.5h17M8.3 8.5h1.4M8.3 12h1.4M8.3 15.5h1.4M15.6 12.5h.8M15.6 16h.8" {S}/>',
    'c-new': f'<path d="M6 21V7.5l6-3.5V21M12 10h6v11M4 21h16M8.5 10h1M8.5 13.5h1M8.5 17h1M14.7 13.5h.6M14.7 17h.6" {S}/>' + DOT.format(19.5, 5.5, 2.2),
    'c-sec': f'<circle cx="8.5" cy="15.5" r="4" {S}/><path d="m11.4 12.6 7.6-7.6M15.8 8.2l2.4 2.4M13.6 10.4l1.9 1.9" {S}/>' + DOT.format(19.3, 19.3, 2.2),
    'c-house': f'<path d="M3.8 11.6 12 5l8.2 6.6M6.2 9.8v10.7h11.6V9.8M10 20.5v-5h4v5" {S}/>' + DOT.format(19.6, 4.6, 2.2),
    'c-rem': f'<rect x="3.5" y="4" width="13" height="5.2" rx="1.6" {S}/><path d="M16.5 6.6h3v5.2h-8.3v2.8M9.8 14.6h2.8v6.2H9.8z" {S}/>' + DOT.format(19.4, 19.3, 2.2),
    'user': f'<circle cx="12" cy="8.5" r="3.7" {S}/><path d="M4.8 20.3c.7-3.7 3.5-5.8 7.2-5.8s6.5 2.1 7.2 5.8" {S}/>',
}
SPRITE = '<svg width="0" height="0" style="position:absolute" aria-hidden="true">' + PA + ''.join(
    f'<symbol id="i-{k}" viewBox="0 0 24 24">{v}</symbol>' for k, v in ICONS.items()) + '</svg>'


def ic(name):
    return f'<svg viewBox="0 0 24 24"><use href="#i-{name}"/></svg>'


MARK = ('<svg viewBox="0 0 76 72"><path d="M0 72V24A24 24 0 0 1 48 24V72H33V26A9 9 0 0 0 15 26V72Z" fill="#0E0E0F"/>'
        '<circle cx="67" cy="63" r="9" fill="#F5553C"/></svg>')
SB_ICONS = ('<svg viewBox="0 0 17 12" fill="currentColor"><rect y="8" width="3" height="4" rx=".8"/><rect x="4.5" y="5.5" width="3" height="6.5" rx=".8"/>'
            '<rect x="9" y="3" width="3" height="9" rx=".8"/><rect x="13.5" width="3" height="12" rx=".8"/></svg>'
            '<svg viewBox="0 0 16 12" fill="currentColor"><path d="M8 11.6 10.3 9a3.4 3.4 0 0 0-4.6 0z"/><path d="M3.5 6.6a6.8 6.8 0 0 1 9 0l-1.4 1.6a4.7 4.7 0 0 0-6.2 0z"/>'
            '<path d="M1 3.9a10.2 10.2 0 0 1 14 0l-1.4 1.6a8.1 8.1 0 0 0-11.2 0z"/></svg>'
            '<svg viewBox="0 0 27 13" style="height:13px"><rect x=".5" y=".5" width="23" height="12" rx="3.6" fill="none" stroke="currentColor" opacity=".45"/>'
            '<rect x="2" y="2" width="18" height="9" rx="2" fill="currentColor"/><path d="M25 4.6v3.8a2 2 0 0 0 0-3.8z" fill="currentColor" opacity=".5"/></svg>')


def sbar(white=False):
    return f'<div class="sb{" w" if white else ""}"><span>9:41</span><i>{SB_ICONS}</i></div>'


def money(v):
    return f'{round(v):,}'.replace(',', NB) + NB + '₽'


def num(v):
    s = f'{v:.1f}'.replace('.', ',')
    return s[:-2] if s.endswith(',0') else s


def ann(p, rate):
    if p <= 0:
        return 0
    r = rate / 1200
    return p * r / (1 - (1 + r) ** -360)


def pay(x):
    loan = x['p'] * .8
    if x['t'] == 'sec':
        return ann(loan, 18.8), 'рыночная 18,8' + NB + '%'
    a = min(loan, 6e6)
    return ann(a, 10) + ann(loan - a, 18.8), 'семейная 10' + NB + '%'


def rooms(x):
    return 'Студия' if x['r'] == 0 else f"{x['r']}-комн."


def short(x):
    return f"{rooms(x)} · {num(x['s'])}{NB}м² · {x['fl']}/{x['fls']}{NB}эт."


IT = {x['id']: x for x in D['items']}
TABS = [('home', 'Главная', 'pa-home'), ('cat', 'Каталог', 'pa-cat'), ('fav', 'Избранное', 'pa-fav'), ('ipo', 'Ипотека', 'pa-pct'), ('in', 'Войти', 'pa-in')]


def tabs(on):
    return '<nav class="tabs">' + ''.join(
        f'<a class="tab{" on" if k == on else ""}"><svg viewBox="0 0 24 24"><use href="#{i}"/></svg><span>{l}</span></a>' for k, l, i in TABS) + '</nav>'


def page(body, title, white=False, hi_white=False):
    return (f'<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=390">'
            f'<title>{title}</title><link rel="stylesheet" href="mock.css"></head><body>{SPRITE}{sbar(white)}{body}'
            f'<div class="hi{" w" if hi_white else ""}"></div></body></html>')


def rail_card(x, fav=False):
    b = ''
    if x.get('disc'):
        b = f'<b class="bd">−{x["disc"]}{NB}%</b>'
    elif x.get('special'):
        b = '<b class="bd k">Спецпредложение</b>'
    return (f'<a class="rc"><div class="ph"><img src="{IMG}{x["img"]}.jpg" alt="">{b}<i class="hf{" on" if fav else ""}">{ic("heart")}</i></div>'
            f'<p class="pr">{money(x["p"])}</p><p class="ps">{short(x)}</p><p class="pz">{x["zk"]} · {x["d"]}</p></a>')


# ---------- 1. Главная приложения (гость)
cnt = lambda f: sum(1 for x in D['items'] if f(x))
chips = [('Студии', cnt(lambda x: x['r'] == 0)), ('1-комн.', cnt(lambda x: x['r'] == 1)), ('2-комн.', cnt(lambda x: x['r'] == 2)),
         ('3-комн.', cnt(lambda x: x['r'] == 3)), ('4+', cnt(lambda x: x['r'] >= 4)), ('С отделкой', cnt(lambda x: x['fin'] != 'Без отделки'))]
best = [IT[i] for i in (1, 7, 3, 2, 9)]
MINPAY = int(min(pay(x)[0] for x in D['items']) // 100 * 100)
ready = [IT[i] for i in (5, 9, 3, 1)]
houses = D['houses']
home = f'''
<header class="bar"><div class="bar-r"><span class="logo">{MARK}<span><b>ПЛАТФОРМА</b><small>НЕДВИЖИМОСТИ</small></span></span>
<span class="acts"><a class="ib f">{ic("user")}</a></span></div></header>
<div class="pad" style="padding-top:6px">
  <div class="search">{ic("search")}<span>ЖК, район или улица</span><i class="sf">{ic("filter")}</i></div>
  <div class="chips">{''.join(f'<span class="chip">{t} <small>{n}</small></span>' for t, n in chips)}</div>
  <div class="cats">
    <a class="cat"><i>{ic("c-new")}</i><span><b>Новостройки</b><small>{cnt(lambda x: x["t"] == "new")} квартир</small></span></a>
    <a class="cat"><i>{ic("c-sec")}</i><span><b>Вторичка</b><small>{cnt(lambda x: x["t"] == "sec")} квартиры</small></span></a>
    <a class="cat"><i>{ic("c-house")}</i><span><b>Дома</b><small>{len(houses)} проектов</small></span></a>
    <a class="cat"><i>{ic("c-rem")}</i><span><b>Ремонт</b><small>под ключ</small></span></a>
  </div>
</div>
<section class="sec"><div class="sh"><h2>Выгодные предложения</h2><a>Все</a></div><div class="rail">{''.join(rail_card(x, i == 1) for i, x in enumerate(best))}</div></section>
<a class="mort"><span class="big">%</span><span class="k"><i></i>Ипотека</span><h3>Платёж от {money(MINPAY)} в{NB}месяц</h3>
<p>Посчитайте платёж и подайте заявку сразу в несколько банков — бесплатно.</p>
<div class="rates"><span>IT <b>6{NB}%</b></span><span>Семейная <b>10{NB}%</b></span></div><span class="go">Посчитать платёж</span></a>
<section class="sec"><div class="sh"><h2>Дом уже сдан</h2><a>Все</a></div><div class="rail">{''.join(rail_card(x) for x in ready)}</div></section>
<section class="sec"><div class="sh"><h2>Проекты домов</h2><a>Все</a></div><div class="rail">{''.join(
    f'<a class="rc hc"><div class="ph"><img src="{IMG}houses/{h["ph"][0]}.jpg" alt=""></div><p class="pr" style="font-size:16px">{h["line"]} {h["n"]}</p>'
    f'<p class="pz">{h["n"]}{NB}м² · {h["fl"]}{NB}этаж{"а" if str(h["fl"]) == "2" else ""} · от 95{NB}000{NB}₽/м²</p></a>' for h in houses[:4])}</div></section>
<div class="inv"><span class="av">{ic("user")}</span><span style="flex:1"><b>Войдите по номеру</b><small>Избранное и записи — на всех устройствах</small></span><a class="go">Войти</a></div>
<div class="spacer"></div>{tabs("home")}'''

# ---------- 2. Каталог (выбраны 2-комнатные)
two = sorted([x for x in D['items'] if x['r'] == 2], key=lambda x: (-(x.get('disc') or 0), -(x.get('special') or 0), x['p']))


def cat_card(x):
    if x.get('disc'):
        b = f'<b class="bd">Ниже рынка на {x["disc"]}{NB}%</b>'
    elif x.get('special'):
        b = '<b class="bd k">Спецпредложение</b>'
    else:
        b = ''
    pm, prog = pay(x)
    tags = ([x['st'].split(' · ')[0]] if x['t'] == 'new' else ['Юрист проверил']) + [x['fin'], 'Новостройка' if x['t'] == 'new' else 'Вторичка']
    return (f'<article class="cc"><div class="ph"><img src="{IMG}{x["img"]}.jpg" alt="">{b}<i class="cmp">{ic("cmp")}</i><i class="hf">{ic("heart")}</i>'
            f'<span class="pg"><i></i><i></i><i></i><i></i></span></div><div class="cb">'
            f'<div class="r1"><b class="pr">{money(x["p"])}</b><span class="pm">{money(x["p"] / x["s"])}/м²</span></div>'
            f'<p class="tt">{short(x)}</p><p class="ad">{x["zk"]} · {x["d"]}</p>'
            f'<div class="tags">{"".join(f"<span>{t}</span>" for t in tags)}</div>'
            f'<p class="mo"><span><i></i>В ипотеку от <b>{money(pm)}/мес</b></span>{ic("chev")}</p></div></article>')


cchips = [('Фильтры', 'ic'), ('2-комн.', 'on'), ('Новостройки', ''), ('Вторичка', ''), ('С отделкой', ''), ('До 10 млн', '')]


def catalog_top():
    return f'''
<header class="bar"><div class="bar-r" style="padding-left:6px"><span></span><span class="acts"><a class="ib">{ic("map")}</a></span></div>
<h1 class="lt">Каталог<i class="o"></i></h1></header>
<div class="stk"><div class="search">{ic("search")}<span>ЖК, район или улица</span></div>
<div class="chips">{''.join(f'<span class="chip {c}">' + (ic("filter") + t + '<b class="n" style="position:static;margin-left:2px">1</b>' if c == "ic" else t) + '</span>' for t, c in cchips)}</div></div>
<div class="res"><b>{len(two)} квартиры</b><span>{ic("sort")}Сначала выгодные</span></div>
{''.join(cat_card(x) for x in two)}<div class="spacer"></div>{tabs("cat")}'''


catalog = catalog_top()

# ---------- 3. Квартира
a = IT[1]
pm, prog = pay(a)
apt = f'''
<div class="gal"><img src="{IMG}{a["img"]}.jpg" alt="">
<div class="gtop"><a class="gb">{ic("back")}</a><span class="acts" style="gap:8px"><a class="gb">{ic("share")}</a><a class="gb">{ic("heart")}</a></span></div>
<div class="gbot"><span class="seg"><span class="on">Фото · 4</span><span>Планировка</span></span><span class="cnt">1 / 4</span></div></div>
<div class="sheet">
  <div class="tags"><span>Новостройка</span><span>Дом сдан</span><span>С отделкой</span></div>
  <div class="prc"><b>{money(a["p"])}</b><span>−{a["disc"]}{NB}%</span></div>
  <p class="pm2">{money(a["p"] / a["s"])} за м² · ниже рынка</p>
  <p class="ttl">2-комн. квартира, {num(a["s"])}{NB}м²</p>
  <p class="adr">{a["zk"]} · {a["d"]}</p>
  <div class="facts"><div><b>{num(a["s"])}{NB}м²</b><small>Общая</small></div><div><b>11,1{NB}м²</b><small>Кухня</small></div>
    <div><b>7 из 12</b><small>Этаж</small></div><div><b>2,8{NB}м</b><small>Потолки</small></div></div>
  <div class="grp">
    <a class="row"><span class="ri">{ic("pct")}</span><div><b>В ипотеку от {money(pm)}/мес</b><small>Семейная 10{NB}% · взнос 20{NB}% · 30 лет</small></div>{ic("chev")}</a>
    <a class="row"><span class="ri">{ic("shield")}</span><div><b>Проверено Платформой</b><small>Разрешение, эскроу, сроки прошлых домов, банкротство</small></div>{ic("chev")}</a>
  </div>
  <p class="gh">О квартире</p>
  <div class="grp" style="margin-top:0">
    <a class="row"><span class="ri">{ic("doc")}</span><div><b>Описание</b><small>Окна на парк, двор без машин, можно заезжать сразу</small></div>{ic("chev")}</a>
    <a class="row"><span class="ri">{ic("plan")}</span><div><b>Планировка</b><small>Жилая 30{NB}м² · санузел раздельный · лоджия</small></div>{ic("chev")}</a>
    <a class="row"><span class="ri">{ic("list")}</span><div><b>Характеристики</b><small>Квартира и дом — 14 параметров</small></div>{ic("chev")}</a>
    <a class="row"><span class="ri">{ic("zk")}</span><div><b>{a["zk"]}</b><small>Ещё 1 квартира в этом ЖК</small></div>{ic("chev")}</a>
    <a class="row"><span class="ri">{ic("map")}</span><div><b>На карте</b><small>{a["d"]} · точный адрес — при записи</small></div>{ic("chev")}</a>
  </div>
  <div style="height:120px"></div>
</div>
<div class="obar"><div class="op"><b>{money(a["p"])}</b><small>от {money(pm)}/мес</small></div><a class="call">{ic("phone")}</a><a class="cta">Записаться</a></div>'''

# ---------- 4. Фильтры (шторка поверх каталога)
filters = catalog_top() + f'''
<div class="dim"></div>
<div class="fs"><div class="hd"><i></i><div class="hr"><h3>Фильтры</h3><a>Сбросить</a></div></div>
<div class="bd2">
  <div class="fl"><p>Тип</p><div class="sg"><span class="on">Все</span><span>Новостройки</span><span>Вторичка</span></div></div>
  <div class="fl"><p>Комнаты</p><div class="cs"><span>Студия</span><span>1</span><span class="on">2</span><span>3</span><span>4+</span></div></div>
  <div class="fl"><p>Цена, млн ₽</p><div class="two"><span>от</span><span>до</span></div></div>
  <div class="fl"><p>Площадь, м²</p><div class="two"><span>от</span><span>до</span></div></div>
  <div class="fl"><p>Отделка</p><div class="cs"><span>С отделкой</span><span>Без отделки</span></div></div>
  <div class="fl"><p>Дом</p><div class="cs"><span>Сдан</span><span>2026</span><span>2027</span><span>2028</span></div></div>
  <div class="fl" style="margin-top:14px"><a class="lr">Район<span>Любой{ic("chev")}</span></a><a class="lr">Жилой комплекс<span>Любой{ic("chev")}</span></a></div>
</div>
<div class="ft"><a>Показать {len(two)} квартиры</a></div></div>'''

for name, body, title, w in [('m1_home', home, 'Главная', False), ('m2_catalog', catalog, 'Каталог', False),
                             ('m3_apartment', apt, 'Квартира', True), ('m4_filters', filters, 'Фильтры', False)]:
    open(os.path.join(HERE, name + '.html'), 'w', encoding='utf-8').write(page(body, title, white=w, hi_white=False))
print('ok', [round(pay(IT[i])[0]) for i in (1, 7, 4)])
