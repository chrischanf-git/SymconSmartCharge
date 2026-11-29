"""UI simulations: kWh/SoC retained during cloud outage, reconciled after return."""
from pathlib import Path
import re,json,subprocess,copy
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
h=subprocess.check_output(['php',str(root/'tests/dump_tile_v125.php')],cwd=root).decode('utf-8')
m=re.search(r'\blet state = (\{.*?\});\s*let editId',h,re.S)
assert m,'expected initial JSON payload'
base=json.loads(m.group(1))
base.update({'active':{'id':'20261129-1400-xxxxxx','apiSessionId':'tx-1100','apiSessionIds':['tx-1100'],
                       'plugTs':1795950000,'energyAcKwh':4.25,'meterValid':True,'meterIssue':'',
                       'odoKm':12345,'socAnchorPct':35,'socAnchorMoment':'plug','entrySkipped':False},
             'estimate':{'valid':True,'soc':48.6,'rangeKm':93,'gainKm':24,'quality':'Nur Schaetzung'},
             'targetSoc':80.0,'wallboxW':5000,'connectorStatus':'charging','chargerFresh':True,
             'chargerOffline':False,'connected':True,'chargerFault':False,'chargerFaultFresh':False,
             'sessionSync':'ok','sessionLastRecoveredKwh':0.0})
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
 for width in (320,390,430):
  page=browser.new_page(viewport={'width':width,'height':900},device_scale_factor=1,locale='de-DE')
  errs=[];page.on('pageerror',lambda x:errs.append(str(x)))
  page.set_content(h,wait_until='load')
  data=copy.deepcopy(base);page.evaluate('(x)=>window.handleMessage(x)',data)
  assert page.locator('#connection-text').inner_text()=='Fahrzeug lädt'
  assert page.locator('[data-out="energy"]').first.inner_text()=='4,25'
  data.update({'chargerOffline':True,'chargerFresh':False,'sessionSync':'offline','connected':False,
               'wallboxW':5000,'sessionOfflineSince':1795950800})
  page.evaluate('(x)=>window.handleMessage(x)',data)
  assert page.locator('#connection-text').inner_text()=='Luna offline'
  assert page.locator('#session-cloud-alert').is_visible()
  assert page.locator('[data-out="energy"]').first.inner_text()=='4,25'
  assert page.locator('[data-out="soc"]').first.inner_text()=='49'
  assert page.locator('[data-out="power"]').first.inner_text()=='—','stale power cannot show'
  if width==390:
   page.screenshot(path=str(root/'docs/previews/SmartCharge_1211_Offline_390.png'))
  data.update({'chargerOffline':False,'chargerFresh':True,'sessionSync':'waiting','connected':True,
               'connectorStatus':'charging','wallboxW':4500})
  page.evaluate('(x)=>window.handleMessage(x)',data)
  assert page.locator('#session-cloud-alert').is_visible()
  assert 'warte' in page.locator('#session-sync-note').inner_text()
  data['active']['energyAcKwh']=7.85
  data['estimate']['soc']=60.5
  data['sessionSync']='recovered'
  data['sessionLastRecoveredKwh']=3.6
  page.evaluate('(x)=>window.handleMessage(x)',data)
  assert page.locator('[data-out="energy"]').first.inner_text()=='7,85'
  assert page.locator('[data-out="soc"]').first.inner_text()=='61'
  assert not page.locator('#session-cloud-alert').is_visible()
  assert '3,60 kWh' in page.locator('#session-snapshot').inner_text()
  page.locator('button[data-tab="details"]').click()
  assert 'tx-1100' in page.locator('#session-api-id').inner_text()
  assert '3,60 kWh' in page.locator('#session-sync-note').inner_text()
  if width==390:
   page.screenshot(path=str(root/'docs/previews/SmartCharge_1211_Recovered_Details_390.png'))
  assert page.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth+1'),(width,'overflow')
  assert not errs,(width,errs)
  page.close()
 browser.close()
print('SESSION OFFLINE BROWSER: energy/SoC persist, stale kW hidden, wait/reconcile and ID shown, 320/390/430, no JS errors')
