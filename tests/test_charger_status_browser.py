"""Browser regression against the actual SmartCharge Symcon HTML tile, no real controller."""
from pathlib import Path
import re, json, subprocess, copy
from playwright.sync_api import sync_playwright

root=Path(__file__).resolve().parents[1]
html=subprocess.check_output(['php',str(root/'tests/dump_tile_v125.php')],cwd=root).decode('utf-8')
match=re.search(r'\blet state = (\{.*?\});\s*let editId',html,re.S)
assert match, 'Controller is not producing the expected UI payload'
base=json.loads(match.group(1))

cases=[
    ('faulted',{'connectorStatus':'faulted','chargerFault':True,'chargerFresh':True,'connected':False,'wallboxW':0},'fault','Wallbox-Störung','STÖRUNG',True),
    ('faultet',{'connectorStatus':'Faultet','chargerFault':False,'chargerFresh':True,'connected':False},'fault','Wallbox-Störung','STÖRUNG',True),
    ('fault-has-priority',{'connectorStatus':'Faulted','chargerFault':True,'chargerFresh':True,'connected':False,'wallboxW':4000,'paused':True},'fault','Wallbox-Störung','STÖRUNG',True),
    ('charging',{'connectorStatus':'charging','chargerFault':False,'chargerFresh':True,'connected':True,'wallboxW':3200,'paused':False},'charging','Fahrzeug lädt','LÄDT',False),
    ('paused',{'connectorStatus':'suspendedev','chargerFault':False,'chargerFresh':True,'connected':True,'wallboxW':0,'paused':True},'paused','Laden pausiert','PAUSIERT',False),
    ('finished',{'connectorStatus':'finishing','chargerFault':False,'chargerFresh':True,'connected':True,'wallboxW':0,'paused':False},'finished','Laden abgeschlossen','FERTIG',False),
    ('available',{'connectorStatus':'available','chargerFault':False,'chargerFresh':True,'connected':False,'wallboxW':0},'','Wallbox bereit','NICHT ANGESTECKT',False),
    ('unavailable',{'connectorStatus':'unavailable','chargerFault':False,'chargerFresh':True,'connected':False,'wallboxW':0},'','Wallbox nicht verfügbar','NICHT VERFÜGBAR',False),
    ('raw-stale-status-fresh',{'connectorStatus':'faulted','chargerFault':True,'chargerFaultFresh':True,'chargerFresh':False,'connected':False},'fault','Wallbox-Störung','STÖRUNG',True),
    ('stale-fault',{'connectorStatus':'faulted','chargerFault':True,'chargerFresh':False,'connected':False},'','Luna offline','LETZTER STAND',False),
]

with sync_playwright() as p:
    browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
    for width in (320,390,430):
        page=browser.new_page(viewport={'width':width,'height':844},device_scale_factor=1,locale='de-DE')
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content(html,wait_until='load')
        for name,delta,expected_class,text,tag,expect_alert in cases:
            data=copy.deepcopy(base)
            data.update({'chargerFaultFresh':False,'chargerOffline':False})
            data.update(delta)
            page.evaluate('(next)=>window.handleMessage(next)',data)
            got_class=page.locator('#hero-card').get_attribute('data-charge-state')
            got_status=page.locator('#connection-text').inner_text()
            got_tag=page.locator('#hero-connect').inner_text()
            has_alert=page.locator('#charger-alert').is_visible()
            assert got_class==expected_class, (width,name,got_class,expected_class)
            assert got_status==text and got_tag==tag, (width,name,got_status,got_tag)
            assert has_alert is expect_alert,(width,name,'alert',has_alert)
            if name=='faulted':
                assert 'Luna-Status: faulted' in page.locator('#decision-hint').inner_text()
                assert 'Wallbox-Störung' in page.locator('#decision-title').inner_text()
                page.wait_for_timeout(300)  # CSS border/glow transition (220 ms)
                css=page.locator('#hero-card').evaluate('(el)=>getComputedStyle(el).boxShadow')
                assert '20px 3px' in css and '34px 6px' in css, (name,css)
                assert '255, 111, 105' in css,css
                if width==390:
                    page.screenshot(path=str(root/'docs/previews/SmartCharge_1210_Stoerung_390.png'))
            if name=='charging':
                page.wait_for_timeout(300)  # CSS border/glow transition (220 ms)
                css=page.locator('#hero-card').evaluate('(el)=>getComputedStyle(el).boxShadow')
                assert '20px 3px' in css and '34px 6px' in css,css
                if width==390:
                    page.screenshot(path=str(root/'docs/previews/SmartCharge_1210_Laden_Glow_390.png'))
            layout=page.evaluate('''() => ({doc:document.documentElement.scrollWidth,view:document.documentElement.clientWidth,
                top:document.querySelector('#top-status').getBoundingClientRect().right})''')
            assert layout['doc']<=layout['view']+1,(width,name,layout)
        assert not errors,(width,errors)
        page.close()
    browser.close()
print('BROWSER: Faulted/Faultet, Anzeige, Warnbanner, Stopp-Hinweis, 3 Glow-Layer, 10 Status x 3 Breiten, keine JS-Fehler/Overflow: OK')
