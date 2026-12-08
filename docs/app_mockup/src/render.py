"""Снимки макета: первый экран 390×844 @2x и весь экран целиком. py -3 -X utf8 render.py <порт>"""
import os, sys, json, shutil, time, base64
sys.path.insert(0, r'C:/Users/MSI/Desktop/ПЛАТФОРМА -приложение/tools')
from cdp import Browser
P = sys.argv[1]
HERE = os.path.dirname(os.path.abspath(__file__)); OUT = os.path.join(HERE, 'shots'); os.makedirs(OUT, exist_ok=True)
prof = os.path.join(os.environ['TEMP'], 'pnmock'); shutil.rmtree(prof, ignore_errors=True)
b = Browser(profile=prof); E = b.ev


def cap(path, h=None):
    p = dict(format='png')
    if h:
        p.update(captureBeyondViewport=True, clip=dict(x=0, y=0, width=390, height=h, scale=1))
    r = b.call('Page.captureScreenshot', **p)
    open(path, 'wb').write(base64.b64decode(r['data']))


try:
    for n in ['m1_home', 'm2_catalog', 'm3_apartment', 'm4_filters']:
        b.call('Emulation.setDeviceMetricsOverride', width=390, height=844, deviceScaleFactor=2, mobile=True)
        b.open(f'http://127.0.0.1:{P}/{n}.html', wait=1)
        for _ in range(40):
            if E("document.readyState==='complete' && [...document.images].every(i=>i.complete) && document.fonts.status==='loaded'"):
                break
            time.sleep(.25)
        time.sleep(.6)
        info = E("JSON.stringify({h:document.documentElement.scrollHeight, sw:document.documentElement.scrollWidth, bad:[...document.images].filter(i=>!i.naturalWidth).map(i=>i.src), font:document.fonts.check('16px M')})")
        print(n, info, flush=True)
        cap(os.path.join(OUT, n + '.png'))
        if n in ('m1_home', 'm3_apartment', 'm2_catalog'):
            h = json.loads(info)['h']
            b.call('Emulation.setDeviceMetricsOverride', width=390, height=h, deviceScaleFactor=2, mobile=True); time.sleep(.6)
            cap(os.path.join(OUT, n + '_full.png'))
finally:
    b.close()
