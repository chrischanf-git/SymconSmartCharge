"""Smartphone-Symcon tile: completed while plugged, exactly once in My Charges."""
from pathlib import Path
import subprocess,re,json,copy
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
html=subprocess.check_output(['php',str(root/'tests/dump_tile_v125.php')],cwd=root).decode()
match=re.search(r'\blet state = (\{.*?\});\s*let editId',html,re.S)
assert match,'Tile state not injected'
base=json.loads(match.group(1))
now=1796004000
full={'id':'logical-session-1','plugTs':now-4000,'apiSessionId':'tx-full','apiSessionIds':['tx-full'],
      'energyAcKwh':9.2,'meterValid':True,'meterIssue':'','odoKm':23450,'socAnchorPct':69,
      'socAnchorMoment':'plug','entrySkipped':False,'actualEndSocPct':100.0,'endSocSource':'automatic_full',
      'chargeCompleteTs':now-120,'fullCandidateSince':0,'unplugTs':None,'externallyCharged':False}
base.update({'active':full,'history':[],'estimate':{'valid':True,'soc':100,'rangeKm':180,'gainKm':60,'quality':'Automatisch 100 % abgeleitet'},
             'connected':True,'chargerFresh':True,'chargerOffline':False,'chargerFault':False,
             'connectorStatus':'finishing','wallboxW':0,'sessionSync':'ok','targetSoc':100,'now':now})
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
 for w in [320,390,430]:
  page=browser.new_page(viewport={'width':w,'height':920},locale='de-DE')
  errors=[]
  page.on('pageerror',lambda e: errors.append(str(e)))
  page.set_content(html,wait_until='load')
  page.evaluate('(x)=>window.handleMessage(x)',copy.deepcopy(base))
  assert 'abgeschlossen' in page.locator('#connection-text').inner_text().lower()
  page.locator('[data-tab="charges"]').click()
  assert page.locator('#charge-list .charge-row').count()==1
  rowtxt=page.locator('#charge-list .charge-row').inner_text().lower()
  assert 'noch angesteckt' in rowtxt,(w,rowtxt)
  assert '100 % nach dem laden' in rowtxt,(w,rowtxt)
  assert 'automatisch abgeleitet' in rowtxt,(w,rowtxt)
  assert '9,2 kwh' in page.locator('#total-kwh').inner_text().lower()
  if w==390:
   page.screenshot(path=str(root/'docs/previews/SmartCharge_1215_Voll_390.png'))
  page.locator('#charge-list .charge-row').click()
  assert page.locator('#f-end-soc').input_value()=='100'
  assert page.locator('#f-end-soc').is_enabled()
  page.locator('#dialog-close').click()
  final=copy.deepcopy(base)
  final['active']=None
  archived=copy.deepcopy(full);archived['id']='logical-session-1';archived['unplugTs']=now+180
  final['history']=[archived];final['connected']=False;final['connectorStatus']='available'
  page.evaluate('(x)=>window.handleMessage(x)',final)
  assert page.locator('#charge-list .charge-row').count()==1
  assert 'noch angesteckt' not in page.locator('#charge-list .charge-row').inner_text().lower()
  assert '100 % nach dem laden' in page.locator('#charge-list .charge-row').inner_text().lower()
  assert '9,2 kwh' in page.locator('#total-kwh').inner_text().lower()
  assert page.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth+1'),(w,'horizontal overflow')
  assert not errors,(w,errors)
  page.close()
 browser.close()
print('FULL CHARGE BROWSER: UI 320/390/430, auto 100% incl live history, no duplicates, edit, no JS errors')
