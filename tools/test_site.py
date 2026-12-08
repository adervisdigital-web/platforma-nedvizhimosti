"""Автотест интерактива сайта в headless Chrome: клики по поиску, фильтрам, сортировке, сравнению, телефону.
Run из корня репо: py -3 tools/test_site.py"""
import os, re, subprocess

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
import sys
src = os.path.abspath(sys.argv[1]) if len(sys.argv) > 1 else os.path.join(ROOT, '08_Сайт_пример', 'index.html')   # путь к странице (по умолчанию прототип)
out = os.path.join(os.path.dirname(src), '_test.html')
s = open(src, encoding='utf8').read()
pre = '<script>try{localStorage.clear()}catch(e){};window.__e=[];addEventListener("error",e=>__e.push(e.message+" @"+e.lineno));</script>'
test = r'''<script>setTimeout(()=>{const $=q=>document.querySelector(q),$$=q=>[...document.querySelectorAll(q)];let R=[];try{
$$('.ib.cmp')[0].click();$$('.ib.cmp')[2].click();$$('.ib.fav')[1].click();
$$('.tabs button')[1].click();R.push('go(sec,1-2)='+$('#goN').textContent);$('#sf').requestSubmit();
R.push('cnt='+$('#cnt').textContent+' flt='+$('#fltT').textContent+' cards='+$$('.card').length);
$('#fltX').click();R.push('reset cards='+$$('.card').length+' more='+$('#moreBtn').textContent);
$$('.seg.sort button')[1].click();R.push('cheapest='+$('.card .price').textContent);
$$('.seg.view button')[1].click();R.push('sortStill='+$('.seg.sort [aria-pressed=true]').textContent);
$('#cmpBtn').click();R.push('dlg='+$('#dlg').open+' tr='+$$('.ctab tr').length);$('#dlg').close();
if($('#qNext')){$('#qNext').click();R.push('quiz2 flat: '+$('#qMatch').textContent);$$('#leadForm .ch button')[1].click();R.push('house: '+$('#qMatch').textContent);
$$('#leadForm .ch button')[3].click();R.push('mort: '+$('#qMatch').textContent);$('#qNext').click();R.push('step='+$('#qStep').textContent+' send='+!$('#qSend').hidden);
$('#leadForm').requestSubmit();R.push('badPhone='+$('#lp').closest('.f').classList.contains('bad'));}
const lp=$('#lp');lp.value='89655002918';lp.dispatchEvent(new Event('input'));R.push('tel='+lp.value);
if($('#qSend')){if($('#lc'))$('#lc').checked=true;$('#leadForm').requestSubmit();R.push('sent='+$('#leadForm').classList.contains('sent'));}
R.push('prog='+getComputedStyle($('#prog')).getPropertyValue('--s')+' labels='+$$('.br b').map(b=>b.textContent).join(''));
R.push('cat done='+$$('.cat')[1].getAttribute('href'));
$$('button.mort')[0].click();R.push('calc='+$('#cpv').textContent);
if($('#qvFav')===null){$$('.card .qv')[0].click();R.push('quick='+$('#dlg').open+' '+$('#dlgT').textContent+' checks='+$$('.qvc span').length);$('#qvFav').click();$('#dlg').close();R.push('range--p='+$('#cp').style.getPropertyValue('--p'));}
if($('#hx')){R.push('houses='+$$('.hc').length);$$('#hfl button')[5].click();R.push('2fl='+$$('.hc:not([hidden])').length);$$('#hfl button')[0].click();
([...$$('[data-open]')].find(b=>(byId(b.dataset.open)||{plans:[]}).plans.length>1)||$$('[data-open]')[0]).click();R.push('hdlg='+$('#dlg').open+' '+$('#dlgT').textContent+' thumbs='+$$('.hth button').length);$$('#plTabs button')[1].click();R.push('plan='+$('#plImg').getAttribute('src'));
$('#hvCalc').click();R.push('calc='+$('#hname').textContent+' area='+$('#ha').value+' pay='+$('#hpay').textContent);}
if(typeof booking==='function'){const nf=ITEMS.find(i=>i.fin==='Без отделки');quick(nf);$$('#qvR button')[2].click();R.push('reno: '+$('#qvRk').textContent+' = '+$('#qvT').textContent);
$('#qvLead').click();R.push('book: '+$('#dlgT').textContent+' days='+$$('#dlgB [data-d]').length+' free='+$$('#dlgB [data-t]:not(:disabled)').length);
$('#dlgB [data-t]:not(:disabled)').click();$('#bkP').value='';$('#bkGo').click();R.push('bkBad='+$('#bkF').classList.contains('bad'));
$('#bkP').value='9001234567';$('#bkP').dispatchEvent(new Event('input'));if($('#bkC'))$('#bkC').checked=true;$('#bkGo').click();R.push('booked: '+$('#dlgT').textContent+' | '+$('.bkok h4').textContent+' ics='+!!$('.bkok a[download]'));$('#dlg').close();
R.push('seen='+$$('#seenL button').length+' hidden='+$('#seen').hidden);}
if($('#baBox')){const bx=$('#baBox'),br=bx.getBoundingClientRect(),pe=(t,x)=>bx.dispatchEvent(new PointerEvent(t,{clientX:br.left+br.width*x,clientY:br.top+50,pointerId:1,bubbles:true}));
pe('pointerdown',.2);pe('pointermove',.8);pe('pointerup',.8);R.push('baDrag='+Math.round($('#baR').value)+' clip='+$('#baBox .after').style.clipPath+' step='+(($('#bSteps li.cur b')||{}).textContent));}
{const ids=[...document.querySelectorAll('[id]')].map(e=>e.id),d=ids.filter((x,i)=>ids.indexOf(x)!==i);R.push('dupIds='+(d.join(',')||'нет'));}
R.push('cmpCnt='+$('#cmpCnt').textContent+' fav='+$('#favCnt').textContent+' cats='+$$('[data-c]').map(e=>e.textContent).join('/'));
}catch(x){R.push('ERR '+x.message)}R.push('errors='+__e.join(';'));document.body.setAttribute('data-r',R.join(' || '))},600)</script>'''
open(out, 'w', encoding='utf8').write(s.replace('<head>', '<head>' + pre).replace('</body>', test + '</body>'))
C = next((p for p in (r'C:\Program Files\Google\Chrome\Application\chrome.exe', r'C:\Users\MSI\AppData\Local\Google\Chrome\Application\chrome.exe') if __import__('os').path.exists(p)), r'C:\Program Files\Google\Chrome\Application\chrome.exe')   # Chrome — в Program Files или в профиле пользователя
d = subprocess.run([C, '--headless=new', '--disable-gpu', '--user-data-dir=' + os.environ['TEMP'] + r'\pn_chrome_test', '--allow-file-access-from-files',
                    '--virtual-time-budget=5000', '--dump-dom', 'file:///' + out.replace('\\', '/')], capture_output=True, encoding='utf8').stdout
os.remove(out)
m = re.search(r'data-r="([^"]*)"', d or '')
print((m.group(1) if m else 'NO RESULT').replace('&quot;', '"').replace(' || ', '\n'))
