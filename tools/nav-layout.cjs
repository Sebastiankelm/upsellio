const {chromium}=require('playwright-core');
const pages=["/kontakt/"];
const widths=[320,360,390,430,768,1366];
async function geometry(p,w,step){
 const result=await p.evaluate(()=>{
 const W=document.documentElement.clientWidth;
 const rect=e=>e.getBoundingClientRect();
 const vis=e=>rect(e).width&&rect(e).height&&getComputedStyle(e).visibility!='hidden';
 const name=e=>e.tagName+'.'+e.className+'#'+e.id+' '+(e.innerText||e.placeholder||'').trim().slice(0,27);
 const problems=[], clips=[];
 for (const e of document.querySelectorAll('h1,h2,h3,p,label,form,input,button,select,textarea,a,#formularz,.fld,.ups-web-extra')){
  if(!vis(e)||e.tabIndex===-1&&e.name==='lead_website'||e.closest('[aria-hidden=true]'))continue;
  const r=rect(e);
  let clip=r.left<-2||r.right>W+2;
  for(let a=e.parentElement;a&&a!==document.body;a=a.parentElement){
   if(['hidden','clip'].includes(getComputedStyle(a).overflowX)&& (rect(a).left>r.left+3||rect(a).right<r.right-3))clip=true;
   if(['auto','scroll'].includes(getComputedStyle(a).overflowX)&&a.scrollWidth>a.clientWidth+1){clip=false;break}
  }
  if(clip)problems.push([name(e),Math.round(r.left),Math.round(r.right),e.parentElement.className]);
  if(e.scrollWidth>e.clientWidth+5&&e.clientWidth&&['A','BUTTON','LABEL','H1','H2','SELECT'].includes(e.tagName))clips.push(name(e))
 }
 const f=document.querySelector('#formularz');
 return [document.documentElement.scrollWidth-W,problems.slice(0,10),clips.slice(0,6),[...document.querySelectorAll('a')].filter(a=>a.textContent.trim()==='Napisz'&&vis(a)).map(a=>a.href),f&&[Math.round(rect(f).top),Math.round(rect(f).width),Math.round(rect(f).height),f.innerText.match(/Krok . z ./)?.[0]]]
 });
 console.log('GEOM',JSON.stringify([new URL(p.url()).pathname,w,step,...result]));
}
(async()=>{
 const b=await chromium.launch({channel:'chrome',headless:true});
 for(const path of pages){
  const c=await b.newContext({viewport:{width:360,height:800},serviceWorkers:'block',hasTouch:true});
  const p=await c.newPage(); p.setDefaultTimeout(4500);
  p.on('dialog',async d=>{console.log('DIALOG',d.message().slice(0,80));await d.dismiss()});
  try {
   let sent=false;
   await p.route('**/*',r=>{
    const q=r.request();
    if(['GET','HEAD'].includes(q.method()))return r.continue();
    if(!sent && process.env.GITHUB_EVENT_NAME==='push' && process.env.GITHUB_RUN_ATTEMPT==='1' && process.env.GITHUB_REPOSITORY==='Sebastiankelm/upsellio' && process.env.GITHUB_REF_NAME==='verify/nav-layout-up1912-two' && q.method()==='POST' && q.url()==='https://upsellio.pl/wp-admin/admin-post.php'){
      const d=new URLSearchParams(q.postData());
      if(d.get('action')==='upsellio_submit_lead' && d.get('lead_form_origin')==='contact-page-form' && d.get('lead_name')==='Test techniczny UP1912 nie dzwonić' && d.get('lead_phone').replace(/\D/g,'')==='447700900123' && !d.get('lead_email') && !d.has('lead_shop_url') && !d.get('lead_website')){
       sent=true;console.log('ONE INTERNAL PROBE');return r.continue()
      }
    }
    return r.abort()
   });
   p.on('response',r=>{if(r.url().includes('admin-post.php')||r.url().includes('ups_lead_status'))console.log('PROBE_RESPONSE',r.status(),new URL(r.url()).searchParams.get('ups_lead_status'),new URL(r.url()).searchParams.get('ups_lead_reason'))});
   const navigation=await p.goto('https://upsellio.pl'+path,{waitUntil:'domcontentloaded',timeout:35000});
   const source=await navigation.text();
   console.log('SOURCE',path,await p.evaluate(html=>{const doc=new DOMParser().parseFromString(html,'text/html');return [...doc.querySelectorAll('.m-bar a')].filter(e=>e.textContent.trim()==='Napisz').map(e=>e.getAttribute('href'))},source));
   await p.locator('h1').first().waitFor();
   console.log("HEAD",path,JSON.stringify(await p.evaluate(()=>[document.title,document.querySelectorAll('title').length,document.querySelectorAll('h1').length,document.querySelectorAll('meta[name=description][content]:not([content=""])').length,document.querySelectorAll('link[rel=canonical]').length,document.querySelector('link[rel=canonical]')?.href===location.href,document.querySelector('meta[name=robots]')?.content])));
   await p.evaluate(()=>document.fonts.ready);
   await p.waitForLoadState("load",{timeout:15000}).catch(()=>{});
   await p.waitForTimeout(1000);
   console.log("BAR",path,await p.locator('.m-bar a').last().getAttribute('href',{timeout:200}).catch(()=>'-'),await p.locator('link[as=script]').count());
   for(const width of widths){await p.setViewportSize({width,height:800});await p.waitForTimeout(170);await geometry(p,width,1)}
   await p.setViewportSize({width:360,height:800});
   console.log('HOURS',await p.evaluate(()=>[document.body.innerText.match(/Pon.{0,30}/)?.[0],document.body.innerText.includes('uzupełnij'),document.querySelector('script[src*="production.js"]')?.defer]));
   
   await p.setViewportSize({width:320,height:800});
   console.log('DEPLOYED',path,await p.evaluate(()=>!!document.querySelector('#ups-nav-layout')&&!!document.querySelector('#ups-nav-contact')));
   if(path==='/'){await p.setViewportSize({width:1366,height:800});await p.waitForTimeout(650);
   console.log('DESKTOP',JSON.stringify(await p.evaluate(()=>Array.from(document.querySelectorAll('a.b3')).filter(a=>a.innerText.includes('Google Ads')).map(e=>{let a=[];for(let i=0;i<5&&e;i++,e=e.parentElement)a.push([e.className,e.offsetWidth,e.getBoundingClientRect().left,e.style.cssText.slice(0,200)]);return a}))));await geometry(p,1366,5)}
   await p.setViewportSize({width:360,height:800});
   if(await p.locator('.m-bar a').count()){
    console.log("TAP",path,await p.evaluate(()=>{const a=document.querySelector('.m-bar a:last-child');const r=a.getBoundingClientRect();return [a.contains(document.elementFromPoint(r.left+r.width/2,r.top+r.height/2)),a.href]}));
   }
   if(path==='/kontakt/'){
    
    const form=p.locator('#formularz');
    await form.getByRole('button',{name:/Google Ads/}).click();
    await form.getByRole('button',{name:/Dalej/}).click();
    await p.locator('#k-name').waitFor();
    await p.waitForTimeout(500);
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,2)}
    await p.setViewportSize({width:360,height:800});await p.locator('#k-name').fill('Test techniczny UP1912 nie dzwonić');
    await p.locator('#k-phone').fill('+447700900123');
    await form.getByRole('button',{name:/Dalej/}).click();
    await p.waitForTimeout(550);
    console.log('STEP3',JSON.stringify(await form.evaluate(f=>[f.innerText.slice(0,750),[...f.querySelectorAll('button,input,textarea,select')].slice(-12).map(e=>[e.id,e.type,e.innerText.slice(0,40)]),[...f.querySelectorAll('div')].filter(e=>e.style.display==='grid').map(e=>[e.style.gridTemplateColumns,e.innerText.slice(0,27)])])));
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,3)}
    await form.locator('input[type=checkbox]').first().check({force:true});
    p.on('request',req=>{if(req.method()==='POST')console.log('SUBMIT',req.url().split('?')[0],[...new URLSearchParams(req.postData()).keys()])});
    p.on('response',async r=>{if(r.url().includes('admin-ajax'))console.log("NONCE",r.status(),await r.json().then(x=>[x.success,Object.keys(x.data||{})]).catch(()=>'non-json'))});p.on('requestfailed',r=>console.log("FAILED",r.url().split('?')[0],r.failure()?.errorText));
    await p.evaluate(()=>{let f=window.fetch;window.fetch=async(...args)=>{console.log('FETCH',String(args[0]).split('?')[0],args[1]?.method||'GET');return f(...args)}});
    p.on('console',m=>{if(m.text().startsWith("FETCH"))console.log(m.text())});
    await form.getByRole('button',{name:/Wyślij/}).click();await p.waitForTimeout(20000);console.log("AFTER",await form.innerText().then(x=>x.slice(-220)).catch(()=>"navigated"));if(!sent)throw Error('No matching contact request')
   }else if(await p.locator('input[type=url],input[id^=cap-]').count()){
    const x=p.locator('input[id^=cap-]').first();
    if(await x.count()){await x.fill(path.includes("meta-ads")?"@example":"example.pl");await x.locator("..").locator("button").first().click({timeout:8000}); await p.waitForTimeout(750);
    console.log("EXTRA",path,await p.locator('.ups-web-extra').isVisible(),await p.locator('.ups-web-extra').evaluate(e=>[e.offsetWidth,e.offsetHeight,e.parentElement.offsetHeight,e.parentElement.style.cssText.slice(0,80)]));
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,4)}}
   }
  }catch(e){console.log('TEST_ERROR',path,e.message.slice(0,240));process.exitCode=1}
  await c.close()
 }
 await b.close()
})().catch(e=>{console.error(e);process.exit(1)});
