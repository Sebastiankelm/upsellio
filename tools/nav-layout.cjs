const {chromium}=require('playwright-core');
(async()=>{const b=await chromium.launch({channel:'chrome'});const p=await b.newPage();
p.on('response',async r=>{if(r.url().includes('/assets/production.js')){let t=await r.text();console.log("JS",t.slice(0,600),t.match(/.{0,30}c\.[A-Za-z]+.{0,30}/g)?.slice(0,35));}});
const r=await p.goto('https://upsellio.pl/kontakt/');let html=await r.text(); console.log("CFG",html.match(/.{0,60}(?:production\.js|admin-ajax\.php|admin-post\.php|window\.Upsellio|window\.upsellioV3).{0,85}/gi)?.map(x=>x.replace(/nonce.*/i,'' )).slice(0,18));
console.log('WIN',await p.evaluate(()=>Object.keys(window).filter(k=>k.toLowerCase().includes("ups")).map(k=>[k,Object.keys(window[k]||{}).slice(0,12)])));await b.close()})();