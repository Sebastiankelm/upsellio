const {chromium}=require('playwright-core');
const pages=["/kontakt/","/","/marketing-google-ads/","/marketing-meta-ads/","/tworzenie-stron-internetowych/","/realizacje/","/blog/","/miasta/","/definicje/","/polityka-prywatnosci/"];
const widths=[320,360,390,430,768,1366];
(async()=>{
const b=await chromium.launch({channel:'chrome',headless:true});
for (const path of ['/', '/kontakt/', '/marketing-google-ads/']){
const p=await b.newPage({viewport:{width:360,height:800},javaScriptEnabled:false});
const r=await p.goto('https://upsellio.pl'+path,{waitUntil:'domcontentloaded'});
console.log('SSR',path,await p.locator('.m-bar a').last().evaluateAll(a=>a.map(e=>e.outerHTML.slice(0,1200))),await p.locator('#ups-nav-layout').count());
console.log('SYNC',path,await p.evaluate(()=>Array.from(document.querySelectorAll('script[src]:not([async]):not([defer]),link[rel=stylesheet]')).map(e=>[e.media,e.src||e.href].join(' ').split('?')[0])));
await p.close();
}
await b.close()})();