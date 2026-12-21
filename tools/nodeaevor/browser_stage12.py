"""Local synthetic browser test: actual view source rendered by stage12_fixture.php, real JS/CSS.
No external network, real credentials, production DB, or daemon. Laravel acceptance remains separate.
"""
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
import sys, shutil, mimetypes, re, json
from urllib.parse import urlparse
ROOT=Path(__file__).resolve().parents[2]
FIX=Path(sys.argv[1]); OUT=Path(sys.argv[2]); OUT.mkdir(parents=True,exist_ok=True)
BASE='http://127.0.0.1:8765'; chrome=shutil.which('chromium') or shutil.which('google-chrome'); assert chrome
n=0
def check(x,label):
    global n
    assert x,label; n+=1; print('PASS '+label,flush=True)
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=chrome,args=['--no-sandbox','--disable-dev-shm-usage'])
    ctx=browser.new_context(viewport={'width':1440,'height':1000},color_scheme='dark',reduced_motion='reduce')
    state={'fleet':'fleet.html','detail':'detail.html','deny':False,'fetches':0,'detail_fetches':0}
    def intercept(route):
        u=urlparse(route.request.url)
        if u.netloc!='127.0.0.1:8765':return route.abort()
        p=u.path
        if p=='/staff/monitoring':
            state['fetches']+=1
            return route.fulfill(status=403,body='Forbidden') if state['deny'] else route.fulfill(path=FIX/state['fleet'],content_type='text/html')
        if re.fullmatch(r'/staff/monitoring/\d+',p):
            state['detail_fetches']+=1
            return route.fulfill(status=403,body='Forbidden') if state['detail']=='deny' else route.fulfill(path=FIX/state['detail'],content_type='text/html')
        asset=(ROOT/'public'/p.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT/'public') and asset.is_file():return route.fulfill(path=asset,content_type=mimetypes.guess_type(asset)[0] or 'application/octet-stream')
        return route.fulfill(status=404,body='Not found')
    ctx.route('**/*',intercept)
    page=ctx.new_page(); errors=[];page.on('pageerror',lambda e: errors.append(str(e)))
    page.goto(BASE+'/staff/monitoring');expect(page.get_by_role('heading',name='Fleet overview')).to_be_visible()
    check(page.locator('[data-fleet-row]').count()==5,'five authorized fixture nodes');check(page.get_by_text('Unreachable',exact=True).count()>0,'offline explicit');check(page.get_by_text('Maintenance',exact=True).count()>0,'maintenance explicit');check(page.get_by_text('Unknown',exact=True).count()>0,'unknown metrics explicit');check(page.get_by_role('region',name='Node inventory table').count()==1,'accessible inventory region')
    page.screenshot(path=str(OUT/'fleet-dark.png'),full_page=True,animations='disabled')
    check(page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),'desktop layout width')
    page.locator('[data-fleet-row="3"] input').check();page.locator('[data-fleet-row="4"] input').check();check(page.locator('input[name="compare[]"]:checked').count()==3,'selection capped at three');check('at most three' in page.locator('[data-compare-status]').inner_text(),'comparison limit announced')
    link=page.locator('[data-fleet-row="1"] a[data-inspect]');link.focus();page.keyboard.press('Enter');expect(page.get_by_role('dialog')).to_be_visible();expect(page.locator('[data-inspector-content]')).to_be_visible(timeout=5000)
    check(page.locator('[data-inspector-body] svg[role="img"]').count()==5,'five real-data SVG charts in inspector');check(page.locator('[data-inspector-body] .chart-point').count()>0,'missing windows split chart segments');check(page.locator('[data-inspector-body] [data-chart] details').count()==5,'text and table alternative for each chart');check(page.locator('[data-inspector-body]').get_by_text('Fixture game server',exact=True).count()==1,'assigned server drilldown');check(page.evaluate('document.querySelector("dialog").getAnimations().length===0'),'reduced-motion drawer');
    page.screenshot(path=str(OUT/'inspector-dark.png'),animations='disabled');page.keyboard.press('Escape');expect(page.get_by_role('dialog')).not_to_be_visible();expect(link).to_be_focused();check(True,'Escape closes and focus returns')
    page.locator('[data-na-theme]').click();page.locator('[data-na-theme]').click();check(page.locator('html').get_attribute('data-theme')=='light','shared theme preferences');page.screenshot(path=str(OUT/'fleet-light.png'),full_page=True,animations='disabled')
    def contrast():return page.evaluate('''() => {const root=getComputedStyle(document.documentElement);function rgb(s){s=s.trim();if(s[0]==='#')return [1,3,5].map(i=>parseInt(s.slice(i,i+2),16)/255);throw Error(s)}function lum(s){return rgb(s).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((a,v,i)=>a+v*[.2126,.7152,.0722][i],0)}function cr(a,b){let x=lum(root.getPropertyValue(a)),y=lum(root.getPropertyValue(b));return (Math.max(x,y)+.05)/(Math.min(x,y)+.05)}return [cr('--text','--canvas'),cr('--muted','--surface'),cr('--info','--surface')]}''')
    check(min(contrast())>=4.5,'light theme text token contrast ≥4.5:1');page.locator('[data-na-theme]').click();check(min(contrast())>=4.5,'dark/system theme text token contrast ≥4.5:1')
    page.set_viewport_size({'width':390,'height':844});check(page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),'mobile page width');page.screenshot(path=str(OUT/'fleet-mobile.png'),full_page=True,animations='disabled');link.click();expect(page.locator('[data-inspector-content]')).to_be_visible(timeout=5000);check(page.evaluate('document.querySelector("dialog").getBoundingClientRect().width <= innerWidth+1'),'mobile inspector fits viewport');page.screenshot(path=str(OUT/'inspector-mobile.png'),animations='disabled');page.keyboard.press('Escape')
    # Verify live updates through actual browser timers, preserving edited filter and rechecking authorization.
    page.set_viewport_size({'width':1440,'height':1000});page.clock.install();page.locator('input[name=search]').fill('user edit');page.locator('[data-monitor-refresh]').check();expect(page.locator('[data-monitor-status]')).to_contain_text('Live updates enabled',timeout=5000);before=state['fetches'];page.clock.fast_forward(31000);page.wait_for_timeout(200);expect(page.locator('input[name=search]')).to_have_value('user edit');check(state['fetches']>before,'automatic authorized refresh while editing');check(True,'unsaved filter retained')
    page.locator('[data-fleet-row="1"] a[data-inspect]').click();expect(page.locator('[data-inspector-content]')).to_be_visible(timeout=5000);state['fleet']='fleet-revoked.html';state['detail']='deny';page.clock.fast_forward(31000);expect(page.locator('[data-inspector-status]')).to_contain_text('permission revoked',timeout=5000);check(page.locator('[data-inspector-content]').count()==0,'drawer private content removed after revocation');check(page.locator('[data-fleet-row="1"]').count()==0,'revoked node removed from fleet');page.keyboard.press('Escape')
    state['deny']=True;page.clock.fast_forward(31000);expect(page.locator('[data-monitor-status]')).to_contain_text('Previous private data cleared',timeout=5000);check(page.locator('[data-monitor-data]').inner_text()=='','403 clears stale private snapshot');check(not errors,'no browser JS errors')
    ctx.close()
    # Direct offline detail and no-script fallback (separate synthetic context).
    state.update({'deny':False,'fleet':'fleet.html','detail':'detail-down.html'});ctx=browser.new_context(viewport={'width':390,'height':844},java_script_enabled=False);ctx.route('**/*',intercept);p=ctx.new_page();p.goto(BASE+'/staff/monitoring/1');check(p.get_by_text('No fresh OS telemetry.',exact=False).count()>0,'offline inspector explicit without JS');check(p.locator('figure[data-chart] details table').count()==5,'historical data tables available without JS');check(p.get_by_role('link',name='Fleet overview').count()==1,'direct navigation fallback');p.screenshot(path=str(OUT/'offline-detail.png'),full_page=True,animations='disabled');ctx.close();browser.close()
print(f'{n} Chromium fixture checks passed. Not Laravel/daemon integration.')
