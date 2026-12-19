"""Read public Upsellio pages only. Keep scores and failed audit IDs, not browser logs."""
import json, os, re, sys, subprocess, tempfile, time
from pathlib import Path
from urllib.request import urlopen
from xml.etree import ElementTree as ET

BASE = 'https://upsellio.pl/'
profile, mode, shard = sys.argv[1:]
assert profile in ('mobile', 'desktop') and mode in ('all','sample')
out = Path('reports')
out.mkdir(exist_ok=True)
def record(name, row):
    line = json.dumps(row, ensure_ascii=True)
    with (out / (name + '.jsonl')).open('a') as f:
        f.write(line + '\n')
    print(name, line, flush=True)

def read(url):
    with urlopen(url, timeout=30) as resp:
        return resp.url, resp.read(5000000).decode('utf-8','replace')

xml = ET.fromstring(read(BASE + 'sitemap.xml')[1])
urls = list(dict.fromkeys(n.text for n in xml.findall('.//{*}loc') if re.fullmatch(r'https://upsellio\.pl/[a-zA-Z0-9_/%.-]*',n.text or '') and '/crm-app' not in n.text))
if not urls: raise RuntimeError('No public URLs')
print('URL count',len(urls),flush=True)
sample = [BASE, BASE+'kontakt/', BASE+'marketing-google-ads/',BASE+'blog/',urls[0],BASE+'marketing-meta-ads/',BASE+'tworzenie-stron-internetowych/']
for prefix in ['miasto/','definicje/']:
    sample.extend([u for u in urls if u.startswith(BASE+prefix) and u!=BASE+prefix][:1])
cli=Path(os.environ['RUNNER_TEMP'])/'lab/node_modules/.bin/lighthouse'
priority = list(dict.fromkeys(sample+[BASE+i+'/' for i in ['miasta','oferta','realizacje','portfolio','audyt-google-ads','lead-magnety','polityka-prywatnosci']]))
rest = [url for url in sorted(urls) if url not in priority]
targets = [u for u in priority if u in urls] if int(shard)==0 else rest[int(shard)-1::15]
print('Shard',shard,len(targets))
for url in targets:
    with tempfile.TemporaryDirectory() as work:
        report = Path(work)/'lab.json'
        try:
            cmd=[str(cli),url,'--only-categories=performance,accessibility,best-practices,seo',
                '--output=json','--output-path='+str(report),'--quiet','--chrome-flags=--headless --disable-dev-shm-usage']
            if profile=='desktop': cmd.append('--preset=desktop')
            subprocess.run(cmd,timeout=100,check=True,capture_output=True)
            data=json.loads(report.read_text())
            audits=data['audits']
            scores={k:round(v['score']*100) for k,v in data['categories'].items()}
            fail={a['id']:a.get('displayValue','') for a in audits.values() if a.get('score') is not None and a['score']<1 and a['scoreDisplayMode']=='binary'}
            nodes={k:[i.get('node',{}).get('selector','')[:130] for i in audits[k].get('details',{}).get('items',[])[:5]] for k in fail}
            metrics={k:round(audits[k].get('numericValue',0),3) for k in ['largest-contentful-paint','first-contentful-paint','total-blocking-time','cumulative-layout-shift','server-response-time','total-byte-weight']}
            for k in ['color-contrast','errors-in-console','render-blocking-resources','bootup-time','largest-contentful-paint-element','unused-javascript','unused-css-rules','network-requests']:
                items=audits.get(k,{}).get('details',{}).get('items',[])
                if k=='network-requests': items=[a for a in items if a.get('resourceType') in ['Font','Stylesheet','Script']]
                if k not in ('color-contrast','errors-in-console') and url!=BASE: continue
                if items:
                    info=[]
                    for i in items[:25]:
                        node=i.get('node',{})
                        info.append([node.get('selector',''),node.get('snippet','')[:160],node.get('explanation','')[:185],i.get('description','')[:200],i.get('url','').split('?')[0],i.get('wastedMs',i.get('total',i.get('transferSize',0)))])
                    record('detail',[url,k,info])
            record('lab',[url,data['finalDisplayedUrl'],scores,metrics,fail,nodes])
        except Exception as e:
            record('error',[url,type(e).__name__,(getattr(e,'stderr',b'') or b'')[:180].decode(errors='replace')])
        time.sleep(1)

if (out/'error.jsonl').exists(): raise SystemExit('Incomplete Lighthouse run')
