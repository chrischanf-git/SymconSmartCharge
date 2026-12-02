from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
html = subprocess.check_output(['php', str(root / 'tests/dump_tile_v125.php')]).decode('utf-8')
with sync_playwright() as w:
  browser=w.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
  for width in (320,390,430):
    page=browser.new_page(viewport={'width':width,'height':844},device_scale_factor=1,locale='de-DE')
    errs=[]
    page.on('pageerror',lambda e: errs.append(str(e)))
    page.set_content(html,wait_until='load')
    assert page.locator('#hero-card').is_visible()
    assert '1.2.12' in page.content()
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), f'horizontal overflow at {width}'
    page.locator('[data-tab="charges"]').click()
    assert page.locator('.model-trigger').is_visible()
    page.locator('.model-trigger').click()
    assert page.locator('#model-content').is_visible()
    assert 'Letzte verwertete Fahrt' in page.locator('#model-last-drive').inner_text()
    assert '80 %' in page.locator('#model-last-drive').inner_text()
    assert not errs,errs
    if width == 390:
      page.screenshot(path=str(root / 'docs/previews/SmartCharge_v1_2_6_Lernmodell.png'),full_page=False)
    page.close()
  browser.close()
print('UI v1.2.12: 320/390/430 px, Lernmodell-Belege, keine JS-Fehler, kein Horizontal-Overflow: OK')
