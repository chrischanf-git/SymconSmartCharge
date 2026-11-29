"""Test that the separate read-only Symcon Dashboard reflects Faulted, too."""
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
html=subprocess.check_output(['php',str(root/'tests/dump_dashboard_v126.php')],cwd=root).decode('utf-8')
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
    page=browser.new_page(viewport={'width':1200,'height':840},device_scale_factor=1,locale='de-DE')
    errors=[]
    page.on('pageerror',lambda exc:errors.append(str(exc)))
    page.set_content(html,wait_until='load')
    payload={'connected':False,'chargerFresh':True,'chargerFaultFresh':True,
        'chargerFault':True,'chargerOffline':False,'connectorStatus':'faulted','targetCurrent':0,'wallboxW':0,
        'now':1764410000,'sensorsFresh':False,'history':[],'estimate':{'valid':False},
        'learned':{'consumption':14.5,'efficiency':.92}}
    page.evaluate('(p)=>window.handleMessage(p)',payload)
    assert page.locator('#connector').inner_text()=='Wallbox-Störung'
    assert 'Luna meldet faulted' in page.locator('#vehicle-state').inner_text()
    assert page.locator('#connector').evaluate('(el)=>el.classList.contains("fault")')
    assert page.locator('#decision-title').inner_text()=='Wallbox-Störung'
    payload['chargerFresh']=False;payload['chargerFaultFresh']=False
    page.evaluate('(p)=>window.handleMessage(p)',payload)
    assert page.locator('#connector').inner_text()=='Luna offline'
    assert not page.locator('#connector').evaluate('(el)=>el.classList.contains("fault")')
    assert not errors,errors
    print('DASHBOARD: Faulted-Status, Entscheidung, veralteter Status, keine JS-Fehler: OK')
    browser.close()
