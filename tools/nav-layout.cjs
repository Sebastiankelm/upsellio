const {chromium}=require('playwright-core');
(async()=>{const b=await chromium.launch({channel:'chrome'});const p=await b.newPage({viewport:{width:360,height:800}});
await p.addInitScript(()=>new PerformanceObserver(list=>{for(let e of list.getEntries())console.log('LCP',e.startTime,e.element?.outerHTML.slice(0,115))}).observe({type:'largest-contentful-paint',buffered:true}));
p.on('console',m=>{if(m.text().startsWith('LCP'))console.log(m.text())});
for(const path of ['/','/kontakt/','/miasta/']){
let r=await p.goto('https://upsellio.pl'+path);let h=await r.text();
console.log('HEAD',path,h.indexOf('</head>'),h.indexOf('<body'),h.indexOf('uc.js'),h.indexOf('shared-chrome.css'),h.indexOf('v31-responsive.css'),h.length, h.match(/<link[^>]+(?:shared-chrome|v31-responsive)[^>]*>/g));
console.log('ANIM',await p.evaluate(()=>[...document.querySelectorAll('h1,h1 *,.hero p,#formularz')].slice(0,6).map(e=>[e.className,e.parentElement.className,getComputedStyle(e).animationName,getComputedStyle(e).transitionDuration])));
await p.waitForTimeout(1100);
console.log('PERF',await p.evaluate(()=>[performance.getEntriesByType('paint').map(e=>e.startTime),performance.getEntriesByType('resource').filter(e=>e.renderBlockingStatus==='blocking').map(e=>[e.name.split('?')[0].split('/').pop(),Math.round(e.startTime),Math.round(e.responseEnd)])]));
}await b.close()})();