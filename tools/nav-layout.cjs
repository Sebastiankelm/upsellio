const {chromium}=require('playwright-core');
(async()=>{const b=await chromium.launch({channel:'chrome',headless:true});const p=await b.newPage({viewport:{width:360,height:800},serviceWorkers:'block'});let reports=[];
await p.route('**/*',r=>{const req=r.request();if(req.method()==='GET'&&!req.url().includes('cookiebot.com'))return r.continue();
const form=new URLSearchParams(req.postData()||'');if(form.get('action')==='ups_ads_stats'){reports.push([form.get('events'),form.get('source'),form.get('campaign'),form.get('device'),form.has('email')]);return r.fulfill({status:200,json:{success:true}})}
return r.abort()});
await p.goto('https://upsellio.pl/kontakt/?utm_source=google&utm_campaign=TEST-ROUTING',{waitUntil:'load'});
await p.waitForTimeout(1800);console.log("before",reports.length);if(reports.length)throw Error('No consent');
await p.evaluate(()=>{window.Cookiebot={consent:{statistics:true}};window.dispatchEvent(new Event('CookiebotOnAccept'))});
const f=p.locator('#formularz');await f.getByRole('button',{name:/Google Ads/}).click();await f.getByRole('button',{name:/Dalej/}).click();
await p.waitForTimeout(2000);console.log("local intercepted",JSON.stringify(reports));
if(!reports.some(r=>r[0].includes('entry')&&r[1]==='google'&&r[2]==='TEST-ROUTING')||!reports.some(r=>r[0].includes('details')))throw Error('missing');
const n=reports.length;await p.evaluate(()=>{window.Cookiebot.consent.statistics=false;window.dispatchEvent(new Event('CookiebotOnDecline'));document.dispatchEvent(new CustomEvent("ups-insight",{detail:"attempt"}))});
await p.waitForTimeout(1800);console.log('after withdraw',reports.length===n);await b.close()})().catch(e=>{console.error(e);process.exit(1)})