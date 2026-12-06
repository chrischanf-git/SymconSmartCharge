from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
h_mobile=subprocess.check_output(['php', str(root/'tests/dump_tile_v125.php')]).decode('utf-8')
h_dashboard=subprocess.check_output(['php', str(root/'tests/dump_dashboard_v126.php')]).decode('utf-8')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
    for width in (320,390,430):
        page=browser.new_page(viewport={'width':width,'height':844},locale='de-DE',device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content(h_mobile,wait_until='load')
        page.locator('[data-tab="details"]').click()
        assert page.locator('#forecast-source-name').is_visible()
        assert 'v1.2.13' in page.locator('.page[data-page="details"]').inner_text()
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),f'mobile overflow: {width}'
        if width==390:
            page.screenshot(path=str(root/'docs/previews/SmartCharge_v1_2_6_Details.png'),full_page=False)
        assert not errors,errors
        page.close()
    for width in (390,1366):
        page=browser.new_page(viewport={'width':width,'height':950},locale='de-DE',device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content(h_dashboard,wait_until='load')
        assert page.locator('#forecast-source').is_visible()
        assert page.locator('#forecast-quality').is_visible()
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),f'dashboard overflow: {width}'
        assert not errors,errors
        page.close()
    browser.close()
print('SEM UI 1.2.13: Smartphone 320/390/430 und Dashboard 390/1366, keine JS-/Scrollfehler')
