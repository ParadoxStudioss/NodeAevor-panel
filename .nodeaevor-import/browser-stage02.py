"""Run only on the local, disposable GitHub Actions fixture. No real accounts or nodes."""
import os, re, sys, shutil
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

assert os.environ.get('GITHUB_ACTIONS') == 'true'
assert os.environ.get('NODEAEVOR_DISPOSABLE_DB') == '1'
BASE = 'http://127.0.0.1:8765'
OUT = Path(os.environ['RUNNER_TEMP']) / 'nodeaevor-stage02-browser'
OUT.mkdir(exist_ok=True)
brand = os.environ.get('NODEAEVOR_BRAND_NAME', 'Aether Hosting')
chrome = shutil.which('google-chrome') or shutil.which('chromium')
if not chrome: raise RuntimeError('No browser on disposable runner')
with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=chrome)
    def context(width=1440, height=920):
        c=browser.new_context(viewport={'width':width,'height':height},color_scheme='dark',reduced_motion='reduce')
        # Synthetic, isolated service only. Do not fetch Gravatar, analytics or remote nodes.
        c.route('**/*', lambda route: route.continue_() if route.request.url.startswith(BASE+'/') else route.abort())
        return c
    def login(page, email):
        page.goto(BASE+'/auth/login',wait_until='domcontentloaded')
        expect(page.get_by_role('heading',name='Login to Continue')).to_be_visible(timeout=20000)
        expect(page.locator('.na-auth-card .na-brand strong')).to_have_text(brand)
        page.locator('input[name=username]').fill(email)
        page.locator('input[name=password]').fill('Synthetic-Stage02-Fixture!')
        page.get_by_role('button',name='Login',exact=True).click()
        expect(page.locator('.na-shell')).to_be_visible(timeout=25000)
    normal=context(); page=normal.new_page(); errors=[]
    page.on('pageerror',lambda error: errors.append(str(error)))
    page.on('console', lambda message: errors.append(message.text[:1600]) if message.type == 'error' else None)
    page.on('requestfailed', lambda req: errors.append('request failed: '+req.url.split('?')[0]) if req.url.startswith(BASE+'/') else None)
    response=page.goto(BASE+'/auth/login',wait_until='domcontentloaded')
    try:
        expect(page.get_by_role('heading',name='Login to Continue')).to_be_visible(timeout=20000)
    except AssertionError:
        print('Fixture login HTTP:', response.status if response else 'none')
        print('Page title:', page.title())
        print('Page text:', page.locator('body').inner_text()[:1000])
        print('Browser errors:', errors[:10])
        print('App root:', page.locator('#app').count())
        page.screenshot(path=str(OUT/'login-failure.png'),animations='disabled')
        raise
    page.screenshot(path=str(OUT/'login-dark.png'),animations='disabled')
    login(page,'stage02-user@example.test')
    expect(page.locator('.na-page-heading h1')).to_have_text('Your servers')
    expect(page.get_by_text('No servers',exact=True)).to_be_visible(timeout=20000)
    expect(page.locator('.na-sidebar a[href="/admin"]')).to_have_count(0)
    expect(page.locator('footer').filter(has_text='Pterodactyl Panel')).to_be_visible()
    page.screenshot(path=str(OUT/'customer-dark.png'),animations='disabled')
    search=page.get_by_role('button',name=re.compile('Search pages and servers'))
    search.click(); expect(page.get_by_role('dialog')).to_be_visible(); expect(page.get_by_role('textbox',name='Search pages and servers')).to_be_focused()
    page.get_by_role('textbox',name='Search pages and servers').fill('administration')
    expect(page.get_by_role('dialog').get_by_role('link',name=re.compile('Administration'))).to_have_count(0)
    page.keyboard.press('Escape'); expect(page.get_by_role('dialog')).to_have_count(0); expect(search).to_be_focused()
    page.keyboard.press('Control+k'); expect(page.get_by_role('dialog')).to_be_visible()
    page.get_by_role('textbox',name='Search pages and servers').fill('SSH'); page.get_by_role('dialog').get_by_role('link',name=re.compile('SSH keys')).click()
    expect(page).to_have_url(re.compile('/account/ssh$')); page.go_back(); expect(page.locator('.na-page-heading h1')).to_have_text('Your servers')
    page.get_by_role('button',name='Workspace preferences').click(); expect(page.get_by_role('dialog')).to_be_visible()
    expect(page.locator('html')).to_have_attribute('data-na-motion','off')
    page.locator('[data-na-theme]').click(); page.locator('[data-na-theme]').click(); expect(page.locator('html')).to_have_attribute('data-theme','light')
    page.get_by_role('slider',name='Panel width').fill('560')
    page.screenshot(path=str(OUT/'preferences-light.png'),animations='disabled'); page.keyboard.press('Escape')
    page.reload(wait_until='domcontentloaded'); expect(page.locator('html')).to_have_attribute('data-theme','light')
    page.set_viewport_size({'width':390,'height':844}); page.get_by_role('button',name='Open navigation').click(); expect(page.get_by_role('dialog')).to_be_visible(); page.keyboard.press('Escape'); expect(page.get_by_role('dialog')).to_have_count(0)
    expect(page.locator('.na-page-heading h1')).to_be_visible(); assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
    page.screenshot(path=str(OUT/'customer-mobile.png'),animations='disabled')
    response=page.goto(BASE+'/admin',wait_until='domcontentloaded'); assert response and (response.status in [401,403] or '/admin' not in page.url or not page.locator('.na-admin').count()),'non-admin obtained administration shell'
    assert not errors,errors
    normal.close()
    admin=context(); page=admin.new_page(); login(page,'stage02-admin@example.test')
    expect(page.locator('.na-sidebar a[href="/admin"]')).to_be_visible(); page.locator('.na-sidebar a[href="/admin"]').click()
    expect(page.locator('body.na-admin')).to_be_visible(timeout=20000)
    expect(page.locator('.main-header .logo span')).to_have_text(brand)
    expect(page.locator('.main-footer')).to_contain_text('Pterodactyl Panel')
    page.get_by_role('button',name=re.compile('Search administration pages')).click(); expect(page.get_by_role('dialog')).to_be_visible(); page.get_by_role('searchbox').fill('Nodes'); expect(page.get_by_role('dialog').get_by_role('link',name='Nodes')).to_be_visible(); page.keyboard.press('Escape')
    page.screenshot(path=str(OUT/'admin-desktop.png'),animations='disabled')
    admin.close(); browser.close()
print('PASS: compiled Panel login, non-admin/admin routing, palette focus restoration, deep links, mobile navigation, persisted theme, inspector and attribution')
