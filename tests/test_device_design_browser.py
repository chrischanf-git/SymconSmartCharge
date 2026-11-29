"""Browser-Pruefung ohne Netzwerk: HTML via set_content, Browser-localStorage als Shim
nur im Test ersetzt (ueber file:// und localhost ist Browsernavigation hier gesperrt)."""
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
html=(root/'docs/previews/SmartCharge_129_LiveDemo.html').read_text()
shim='''() => {
  window.__local = {};
  Object.defineProperty(window, 'localStorage', {configurable:true,value:{
    getItem(k){return Object.prototype.hasOwnProperty.call(window.__local,k)?window.__local[k]:null},
    setItem(k,v){window.__local[k]=String(v)},
    removeItem(k){delete window.__local[k]}
  }});
}'''

def startup(page):
 page.evaluate(shim)
 page.set_content(html,wait_until='load')

def reload(page):
 page.set_content(html,wait_until='load')

with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
 ctx=browser.new_context(viewport={'width':390,'height':844},device_scale_factor=1)
 page=ctx.new_page()
 errors=[]
 page.on('pageerror',lambda err:errors.append(str(err)))
 startup(page)
 page.locator('button[data-tab="details"]').click()
 page.locator('#settings-entry').click()
 assert page.locator('section[data-page="settings"]').evaluate('(el)=>el.classList.contains("active")')
 assert page.locator('#design-scope-global').is_checked()
 assert 'Standarddesign' in page.locator('#design-status').inner_text()
 page.screenshot(path=str(root/'docs/previews/SmartCharge_129_Standard_390.png'))
 page.locator('#design-scope-local').check()
 assert page.locator('#design-editor').is_visible()
 assert page.locator('#design-save').is_enabled(), page.locator('#design-status').inner_text()
 page.locator('#design-mode').select_option('light')
 assert page.locator('html').get_attribute('data-theme')=='light'
 assert page.locator('html').evaluate('(el)=>getComputedStyle(el).getPropertyValue("--bg").trim()')=='#F5F8F5'
 page.locator('#design-accent').fill('#d14c29')
 assert page.locator('html').evaluate('(el)=>getComputedStyle(el).getPropertyValue("--accent").trim()')=='#D14C29'
 page.locator('#design-tile').fill('#eaeaea')
 page.locator('#design-radius').fill('23');page.locator('#design-radius').dispatch_event('change')
 assert page.locator('html').evaluate('(el)=>getComputedStyle(el).getPropertyValue("--radius").trim()')=='23px'
 page.locator('#design-photo-file').set_input_files(str(root/'imgs/renault-twingo-2026.webp'))
 page.wait_for_timeout(900)
 assert page.locator('#car-hero').get_attribute('src').startswith('data:image/')
 assert page.locator('#design-photo-reset').is_enabled()
 page.screenshot(path=str(root/'docs/previews/SmartCharge_129_Design_Light_390.png'))
 page.locator('#design-save').click()
 assert 'gespeichert' in page.locator('#design-status').inner_text()
 key='LunaSmartCharge:deviceDesign:v1:instance:10001'
 saved=page.evaluate('(k)=>localStorage.getItem(k)',key)
 assert saved and 'D14C29' in saved and 'photoData' in saved
 reload(page)
 assert page.locator('html').get_attribute('data-theme')=='light'
 assert page.locator('html').evaluate('(el)=>getComputedStyle(el).getPropertyValue("--accent").trim()')=='#D14C29'
 page.locator('button[data-tab="details"]').click();page.locator('#settings-entry').click()
 assert page.locator('#design-scope-local').is_checked()
 assert page.locator('#design-accent').input_value()=='#d14c29'
 # A separate browser profile has its own empty storage, same Symcon controller instance.
 ctx2=browser.new_context(viewport={'width':390,'height':844})
 p2=ctx2.new_page();startup(p2)
 p2.locator('button[data-tab="details"]').click();p2.locator('#settings-entry').click()
 assert p2.locator('#design-scope-global').is_checked()
 assert p2.locator('html').get_attribute('data-theme')=='dark'
 assert p2.evaluate('(k)=>localStorage.getItem(k)',key) is None
 p2.screenshot(path=str(root/'docs/previews/SmartCharge_129_Standard_Anderes_Geraet_390.png'))
 page.locator('#design-reset').click()
 assert page.locator('#design-scope-global').is_checked()
 assert page.evaluate('(k)=>localStorage.getItem(k)',key) is None
 assert page.locator('html').get_attribute('data-theme')=='dark'
 reload(page)
 assert page.locator('html').get_attribute('data-theme')=='dark'
 # Test a blocked storage environment to ensure a visible warning/fallback.
 bpage=browser.new_page(viewport={'width':390,'height':844})
 bpage.set_content(html,wait_until='load')
 bpage.locator('button[data-tab="details"]').click();bpage.locator('#settings-entry').click()
 bpage.locator('#design-scope-local').check()
 assert bpage.locator('#design-save').is_disabled()
 assert bpage.locator('#design-storage-warning').is_visible()
 bpage.close()
 # All narrow viewports should remain free of horizontal overflow.
 for width in (320,390,430):
  phone=ctx.new_page();phone.set_viewport_size({'width':width,'height':800})
  startup(phone)
  phone.locator('button[data-tab="details"]').click();phone.locator('#settings-entry').click()
  phone.locator('#design-scope-local').check()
  phone.screenshot(path=str(root/f'docs/previews/SmartCharge_129_Settings_{width}.png'))
  m=phone.evaluate('''() => ({scroll:document.documentElement.scrollWidth,width:document.documentElement.clientWidth,settings:document.querySelector('[data-page="settings"]').getBoundingClientRect().width})''')
  assert m['scroll'] <= m['width']+1, (width,m)
  phone.close()
 assert not errors,errors
 print('BROWSER OK: globale/lokale Gestaltung, Live-Preview, Speichern, Wiederherstellung, getrennte Browserprofile, Bild, Reset, Speicherfallback, 320/390/430 ohne Overflow')
 ctx2.close();ctx.close();browser.close()
