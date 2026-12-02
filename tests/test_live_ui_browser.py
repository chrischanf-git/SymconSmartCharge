"""SmartCharge 1.2.12 UI: real requestAction wiring and live feedback, no hardware."""
from pathlib import Path
import json, re, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
html=subprocess.check_output(['php',str(root/'tests/dump_tile_v125.php')],cwd=root).decode('utf-8')
m=re.search(r'\blet state = (\{.*?\});\s*let editId',html,re.S)
assert m, 'Controller payload is missing'
state=json.loads(m.group(1))
with sync_playwright() as p:
  browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
  for width in (320,390,430):
    page=browser.new_page(viewport={'width':width,'height':870},locale='de-DE')
    errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    page.set_content(html,wait_until='load')
    page.evaluate('''() => {window.commands=[];window.requestAction=(ident,value)=>{window.commands.push({ident,value:JSON.parse(value)});return true;};}''')
    updated=dict(state)
    updated.update({'isLive':True,'liveStatus':'LIVE: Regler aktiv, Luna auf 9 A',
       'livePending':None,'liveGateIssues':[],'lastCommandError':'','connected':True,
       'chargerFresh':True,'chargerOffline':False,'chargerFault':False,'chargerFaultFresh':False,
       'connectorStatus':'charging','wallboxW':4200,'targetCurrent':9,'mode':'smart',
       'paused':False})
    page.evaluate('(s)=>window.handleMessage(s)',updated)
    page.locator('#mode-now').click()
    commands=page.evaluate('window.commands')
    assert commands[-1]['ident']=='UI' and commands[-1]['value']['action']=='mode' and commands[-1]['value']['data']['value']=='now',commands
    page.locator('[data-tab="details"]').click()
    assert 'LIVE: Regler aktiv' in page.locator('#controller-status').inner_text()
    page.locator('#pause-live').click()
    commands=page.evaluate('window.commands')
    assert commands[-1]['value']['action']=='pause' and commands[-1]['value']['data']['value'] is True,commands
    updated.update({'paused':True,'liveStatus':'LIVE: Laden stoppen an Luna gesendet; Bestaetigung ausstehend',
                    'livePending':{'kind':'stop','text':'Laden stoppen'}})
    page.evaluate('(s)=>window.handleMessage(s)',updated)
    assert 'Bestaetigung' in page.locator('#controller-status').inner_text()
    assert 'Laden stoppen' in page.locator('#controller-pending').inner_text()
    updated.update({'chargerOffline':True,'chargerFresh':False,'liveStatus':'LIVE: Luna offline/gestoert; kein Cloudbefehl moeglich (Laden kann weiterlaufen)'})
    page.evaluate('(s)=>window.handleMessage(s)',updated)
    assert 'kann weiterladen' in page.locator('#live-control-note').inner_text()
    assert page.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth+1')
    assert not errors, (width,errors)
    page.close()
  browser.close()
print('LIVE UI: Real requestAction mode/pause, live command status, pending ack, offline warning, 320/390/430, no JS errors OK')
