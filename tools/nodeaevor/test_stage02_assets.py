from pathlib import Path
import json, re, struct, xml.etree.ElementTree as ET
root=Path(__file__).resolve().parents[2]
b=root/'public/nodeaevor/branding'; d=root/'docs/nodeaevor/branding'
tokens=json.loads((b/'tokens.json').read_text()); css=(b/'tokens.css').read_text()
def luminance(s):
 c=[int(s[i:i+2],16)/255 for i in (1,3,5)]; return sum(w*(x/12.92 if x<=.04045 else ((x+.055)/1.055)**2.4) for x,w in zip(c,[.2126,.7152,.0722]))
def ratio(a,b):
 a,b=sorted([luminance(a),luminance(b)]); return (b+.05)/(a+.05)
count=0
for theme in ['dark','light']:
 t=tokens[theme]; block=css.split('html[data-theme="'+theme+'"]',1)[1].split('}',1)[0]
 for name,value in t.items(): assert f'--{name}: {value};' in block,(theme,name)
 for fg in ['text','muted','success','warning','critical','info']:
  for bg in ['canvas','surface','elevated']:
   assert ratio(t[fg],t[bg])>=4.5,(theme,fg,bg,ratio(t[fg],t[bg]));count+=1
 assert ratio(t['onAccent'],t['accent'])>=4.5;count+=1
for f in list(b.glob('*.svg'))+list(d.glob('*.svg')):
 e=ET.parse(f).getroot()
 for element in e.iter():
  assert element.tag.split('}')[-1] in ['svg','path','g','rect','text'],f
  assert not any(key.lower().startswith('on') or 'href' in key.lower() or 'url(' in value.lower() for key,value in element.attrib.items()),f
 targets=[(b/f'{f.stem}-{size}.png',size,size) for size in (32,128,512)] if f.parent==b else [(f.with_suffix('.png'),int(e.attrib['width']),int(e.attrib['height']))]
 for png,w,h in targets:
  raw=png.read_bytes();assert raw[:8]==b'\x89PNG\r\n\x1a\n';assert struct.unpack('>II',raw[16:24])==(w,h),png
  assert len(raw)<2*1024*1024;count+=1
print(f'PASS: {count} contrast and raster size checks, token parity and restricted SVG structure')
