from pathlib import Path
from lxml import html
import json,re,sys
p=Path(sys.argv[1]); n=0
def check(v,label):
 global n
 assert v,label
 n+=1; print('PASS '+label)
f=html.parse(str(p/'fleet.html'));d=html.parse(str(p/'detail.html'));rev=html.parse(str(p/'fleet-revoked.html'));down=html.parse(str(p/'detail-down.html'))
check(len(f.xpath('//*[@data-fleet-row]'))==5,'fixture fleet rows')
check(len(f.xpath('//*[@data-fleet-row="1"]//a[@data-inspect]'))==1,'node drill-down link')
check(len(rev.xpath('//*[@data-fleet-row="1"]'))==0,'revoked row not present in replacement fixture')
check(len(f.xpath('//dialog[@aria-labelledby="inspector-heading"]'))==1,'labelled native dialog')
check(len(f.xpath('//*[@data-monitor-status][@role="status"]'))==1,'live status region')
check(len(f.xpath('//*[@data-compare-status][@role="status"]'))==1,'comparison status region')
check(len(f.xpath('//input[@name="compare[]"][@checked]'))==2,'retained comparison selections')
check(len(f.xpath('//input[@name="compare[]"][@aria-label]'))==5,'labelled checkbox controls')
check(len(f.xpath('//table//th[@scope="col"]'))>=9,'column header semantics')
check(len(f.xpath('//a[contains(@href,"health=unreachable")]'))==1,'filterable health state')
check(len(f.xpath('//a[contains(@href,"location=1")]'))>=1,'linked topology')
check(len(d.xpath('//figure[@data-chart]'))==5,'five chart figures')
for fig in d.xpath('//figure[@data-chart]'):
 points=json.loads(fig.get('data-points'));check(len(points)<=180 and any(x['v'] is None for x in points),'chart bounded and null gaps '+fig.xpath('string(figcaption)'))
 check(bool(fig.xpath('.//details//table')),'table alternative '+fig.xpath('string(figcaption)'))
check(not down.xpath('//*[contains(concat(" ",normalize-space(@class)," ")," gauge-value ")]'),'offline gauge not rendered')
check('No recent host measurements.' in down.xpath('string(//article)'),'offline status explicit')
check('Game availability is unknown.' in down.xpath('string(//article)'),'no false game outage claim')
check(bool(d.xpath('//nav/a[contains(@href,"sort=name")]')),'fleet filter preserved in detail breadcrumb')
for tree in [f,d,rev,down]:
 ids=tree.xpath('//@id');check(len(ids)==len(set(ids)),'unique IDs in rendered fixture')
 check(not tree.xpath('//script[not(@src)]'),'no inline executable fixture payload')
# Compute contrast using actual shared theme tokens (not a browser accessibility certification).
css=(Path(__file__).resolve().parents[2]/'public/nodeaevor/branding/tokens.css').read_text();blocks=re.findall(r'\{([^}]+)\}',css)[:2]
def luminance(s):
 rgb=[int(s[i:i+2],16)/255 for i in (1,3,5)];v=[x/12.92 if x<=.04045 else ((x+.055)/1.055)**2.4 for x in rgb];return sum(a*b for a,b in zip(v,[.2126,.7152,.0722]))
for mode,block in zip(['dark','light'],blocks):
 tokens=dict(re.findall(r'--([\w-]+):\s*(#[\da-fA-F]{6})',block))
 for a,b in [('text','canvas'),('muted','surface'),('info','surface'),('text','elevated')]:
  x,y=sorted([luminance(tokens[a]),luminance(tokens[b])]);ratio=(y+.05)/(x+.05);check(ratio>=4.5,f'{mode} {a}/{b} token contrast {ratio:.2f}:1')
print(f'{n} rendered-fixture/contrast checks passed (no browser or Laravel runtime).')
