"""Read public Upsellio pages only. Keep scores and failed audit IDs, not browser logs."""
import json, os, re, sys, subprocess, tempfile, time
from pathlib import Path
from urllib.request import urlopen
from xml.etree import ElementTree as ET

BASE = 'https://upsellio.pl/'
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
from html.parser import HTMLParser
from concurrent.futures import ThreadPoolExecutor
from collections import Counter
import hashlib

class Meta(HTMLParser):
    def __init__(self):
        super().__init__()
        self.titles, self.desc, self.canon, self.robots, self.h1, self.lang, self.alt = [],[],[],[],0,'',0
        self.skip, self.text, self.title = 0,[],False
    def handle_starttag(self, tag, attrs):
        a=dict(attrs)
        if tag in ('script','style','noscript','template'): self.skip+=1
        if tag=='title' and not self.skip: self.title=True
        if tag=='html': self.lang=a.get('lang')
        if tag=='h1': self.h1+=1
        if tag=='img' and 'alt' not in a: self.alt+=1
        if tag=='link' and a.get('rel')=='canonical': self.canon.append(a.get('href'))
        if tag=='meta':
            if a.get('name')=='description': self.desc.append(a.get('content',''))
            if a.get('name')=='robots': self.robots.append(a.get('content',''))
    def handle_endtag(self, tag):
        if tag in ('script','style','noscript','template'): self.skip=max(0,self.skip-1)
        if tag=='title': self.title=False
    def handle_data(self,data):
        if self.skip or not data.strip(): return
        if self.title: self.titles.append(data.strip())
        else: self.text.append(data.strip())

def check(url):
    for attempt in range(2):
        try:
            dest,html=read(url)
            m=Meta()
            m.feed(html)
            flags=[k for k,bad in {'redirect':url!=dest,'title':not m.titles,'description':len(m.desc)!=1 or not m.desc[0].strip(),
                'canonical':m.canon!=[url],'noindex':'noindex' in ''.join(m.robots).lower(),'lang':not m.lang,
                'h1':m.h1!=1,'alt':m.alt>0}.items() if bad]
            h=lambda t:hashlib.sha256(t.encode()).hexdigest()[:16]
            return [url,flags,h(' '.join(m.text)),h(' '.join(m.titles)),h(' '.join(m.desc)),len(html),m.h1]
        except Exception as e:
            if attempt: return [url,['fetch'],str(e)[:80]]
            time.sleep(2)

rows=[]
with ThreadPoolExecutor(max_workers=2) as pool:
    for row in pool.map(check,urls):
        rows.append(row)
        record('page',row)
print('TOTALS',dict(Counter(x for r in rows for x in r[1])),len(rows))
if any('fetch' in r[1] for r in rows): raise SystemExit('Incomplete crawl')
