async function size(p,width){
if(![360,1366].includes(width))return;
await p.waitForTimeout(300);
console.log("SIZE",new URL(p.url()).pathname,width,JSON.stringify(await p.evaluate(()=>{let h=document.querySelector('h1'),a=document.querySelector('#ups-v3-directory-promo'),s=document.querySelector('section'),n=document.querySelector('header');return [a?.offsetHeight,n?.getBoundingClientRect().top,getComputedStyle(h).fontSize,getComputedStyle(document.querySelector('h2')||h).fontSize,s.offsetHeight,document.body.scrollHeight,[...document.querySelectorAll('meta[property="og:image"]')].map(e=>e.content),Array.from(document.images).filter(e=>!e.alt&&e.src.includes("v31-")).length]})))}
const {chromium}=require('playwright-core');
const pages=["/kontakt/","/","/marketing-google-ads/","/marketing-meta-ads/","/tworzenie-stron-internetowych/","/realizacje/","/blog/","/miasta/","/definicje/","/polityka-prywatnosci/"];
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
   await p.route('**/*',r=>['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
   const response=await p.goto('https://upsellio.pl'+path,{waitUntil:'domcontentloaded',timeout:35000});
   await p.locator('h1').first().waitFor();
   console.log("HEAD",path,JSON.stringify(await p.evaluate(()=>[document.title,document.querySelectorAll('title').length,document.querySelectorAll('h1').length,document.querySelectorAll('meta[name=description][content]:not([content=""])').length,document.querySelectorAll('link[rel=canonical]').length,document.querySelector('link[rel=canonical]')?.href===location.href,document.querySelector('meta[name=robots]')?.content])));
   await p.evaluate(()=>document.fonts.ready);
   await p.waitForLoadState("load",{timeout:15000}).catch(()=>{});
   await p.waitForTimeout(1000);
   console.log("BAR",path,await p.locator('.m-bar a').last().getAttribute('href',{timeout:200}).catch(()=>'-'),await p.locator('link[as=script]').count());
   console.log('SSR',path,await p.evaluate(html=>{let d=new DOMParser().parseFromString(html,'text/html');return [...d.images].filter(e=>!e.alt&&e.src.includes("v31-")).length},await response.text()));await p.addStyleTag({content:"@media(max-width:767px){\nhtml body #ups-v3-directory-promo,html body #dc-root #ups-v3-directory-promo{display:none!important}\nhtml body :is(#dc-root .sc-host,.ups-v3-directory) h1{font-size:clamp(1.75rem,8vw,2.25rem)!important;line-height:1.09!important;letter-spacing:-.03em!important;overflow-wrap:anywhere}\nhtml body :is(#dc-root .sc-host,.ups-v3-directory) h2{font-size:clamp(1.45rem,6.6vw,1.875rem)!important;line-height:1.16!important;overflow-wrap:anywhere}\nhtml body #dc-root .sc-host section[style]{padding-block:36px!important}\nhtml body #dc-root .sc-host section:has(>.hero){padding-block:30px 38px!important}\nhtml body .sc-host section:not(:has(>.hero)):is([style*=\"padding: 120px\"],[style*=\"padding:120px\"],[style*=\"padding: 96px\"],[style*=\"padding:96px\"],[style*=\"padding: 88px\"],[style*=\"padding:88px\"]){padding-block:36px!important}\nhtml body .sc-host .hero{gap:22px!important}\nhtml body :is(.miasta-hero,.defs-hero){padding-block:26px!important}\nhtml body :is(#dc-root .sc-host,.ups-v3-directory) :is(.miasta-lead,.defs-lead,section p:is([style*=\"font-size: 17px\"],[style*=\"font-size: 18px\"],[style*=\"font-size: 19px\"],[style*=\"font-size: 20px\"],[style*=\"font-size: clamp(17\"],[style*=\"font-size: clamp(18\"])){font-size:1rem!important;line-height:1.5!important}\nhtml body #formularz{gap:18px!important}\nhtml body #formularz .vis3{gap:16px!important}\n}"});for(const width of widths){await p.setViewportSize({width,height:800});await size(p,width);await geometry(p,width,1)}
   await p.setViewportSize({width:360,height:800});
   await c.setOffline(true);
   await p.setViewportSize({width:320,height:800});
   console.log('DEPLOYED',path,await p.evaluate(()=>!!document.querySelector('#ups-nav-layout')&&!!document.querySelector('#ups-nav-contact')));
   if(path==='/'){await p.setViewportSize({width:1366,height:800});await p.waitForTimeout(650);
   console.log('DESKTOP',JSON.stringify(await p.evaluate(()=>Array.from(document.querySelectorAll('a.b3')).filter(a=>a.innerText.includes('Google Ads')).map(e=>{let a=[];for(let i=0;i<5&&e;i++,e=e.parentElement)a.push([e.className,e.offsetWidth,e.getBoundingClientRect().left,e.style.cssText.slice(0,200)]);return a}))));await geometry(p,1366,5)}
   await p.setViewportSize({width:360,height:800});
   if(path==='/kontakt/'){
    await c.setOffline(true);
    const form=p.locator('#formularz');
    await form.getByRole('button',{name:/Google Ads/}).click();
    await form.getByRole('button',{name:/Dalej/}).click();
    await p.locator('#k-name').waitFor();
    await p.waitForTimeout(500);
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,2)}
    await p.setViewportSize({width:360,height:800});await p.locator('#k-name').fill('Test');
    await p.locator('#k-phone').fill('500000000');
    await form.getByRole('button',{name:/Dalej/}).click();
    await p.waitForTimeout(550);
    console.log('STEP3',JSON.stringify(await form.evaluate(f=>[f.innerText.slice(0,750),[...f.querySelectorAll('button,input,textarea,select')].slice(-12).map(e=>[e.id,e.type,e.innerText.slice(0,40)]),[...f.querySelectorAll('div')].filter(e=>e.style.display==='grid').map(e=>[e.style.gridTemplateColumns,e.innerText.slice(0,27)])])));
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,3)}
    await form.getByRole('button',{name:/Wstecz/}).click();
    console.log('BACK',await p.locator('#k-name').inputValue()==='Test');
   }else if(await p.locator('input[type=url],input[id^=cap-]').count()){
    const x=p.locator('input[id^=cap-]').first();
    if(await x.count()){await x.fill(path.includes("meta-ads")?"@example":"example.pl");await x.locator("..").locator("button").first().click(); await p.waitForTimeout(750);
    console.log("EXTRA",path,await p.locator('.ups-web-extra').isVisible(),await p.locator('.ups-web-extra').evaluate(e=>[e.offsetWidth,e.offsetHeight,e.parentElement.offsetHeight,e.parentElement.style.cssText.slice(0,80)]));
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,4)}}
   }
  }catch(e){console.log('TEST_ERROR',path,e.message.slice(0,240));process.exitCode=1}
  await c.close()
 }
 await b.close()
})().catch(e=>{console.error(e);process.exit(1)});
