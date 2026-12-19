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
   await p.goto('https://upsellio.pl'+path,{waitUntil:'domcontentloaded',timeout:35000});
   await p.locator('h1').first().waitFor();await p.evaluate(()=>document.fonts.ready);
   await p.addStyleTag({content:"#formularz :is(input,textarea,select,button),.ups-web-extra input{scroll-margin-block:96px}\n#formularz :is(h2,h3)[tabindex=\"-1\"]:focus{outline-offset:4px}\n@media(max-width:840px){\n.sc-host .hero:has(:is(#formularz,.u3-search)){grid-template-columns:minmax(0,1fr)!important;box-sizing:border-box;width:100%;padding-inline:clamp(14px,4vw,24px)!important;gap:28px!important}\n.sc-host .hero:has(:is(#formularz,.u3-search)) :is(div,.card,form,select,input,textarea,button){min-width:0;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere}\n.sc-host .hero:has(#formularz) h1{font-size:clamp(29px,8.5vw,48px)!important;overflow-wrap:anywhere}\n#formularz :is(input:not([type=checkbox]),textarea,select),.sc-host .u3-search input,.sc-host input[id^=cap-],.ups-web-extra input:not([type=checkbox]){font-size:16px!important}\n#formularz :is(button,select){min-height:44px;white-space:normal!important}\n#formularz .vis3 div:has(>button+button){flex-wrap:wrap}\n.sc-host .m-bar{bottom:calc(12px + env(safe-area-inset-bottom))!important}\nbody:has(.m-bar) {padding-bottom:calc(84px + env(safe-area-inset-bottom))}\nbody:has(:is(input,textarea,select):focus) .m-bar{visibility:hidden!important}\n.ups-web-extra{flex-basis:auto!important;overflow-wrap:anywhere}\n}\n@media(max-width:520px){\n#formularz{padding:16px!important}\n#formularz .vis3 [style*=\"repeat(2\"]{grid-template-columns:minmax(0,1fr)!important}\n#formularz .vis3 [style*=\"repeat(2\"]>*{grid-column:auto!important}\n#formularz .vis3 [style*=\"repeat(4\"]{grid-template-columns:repeat(2,minmax(0,1fr))!important}\n#formularz .vis3 div:has(>button+button)[style*=\"flex\"]>button{flex:1 1 auto!important}\n}\n@media(max-width:840px){\n.sc-host:has(.u3-search) :is(div,section,article,.card,form,input,button){min-width:0!important;box-sizing:border-box;overflow-wrap:anywhere}\n.sc-host:has(.u3-search) [style*=\"grid-template-columns: repeat(auto-fit\"],.sc-host:has(.u3-search) [style*=\"grid-template-columns:repeat(auto-fit\"]{grid-template-columns:minmax(0,1fr)!important}\n.sc-host .dots-bg:has(>div>.tlink){padding-inline:16px!important}\n.sc-host .dots-bg>div:has(>.tlink){min-width:0!important;width:100%;max-width:100%}\n.sc-host :is(.lnk3,.b3),.sc-host div:has(>input[id^=cap-])>button{max-width:100%;min-width:0!important;box-sizing:border-box;white-space:normal!important;overflow-wrap:anywhere}\n.sc-host div:has(>input[id^=cap-]){border-radius:24px!important;height:auto!important;max-height:none!important}\n.sc-host div:has(>input[id^=cap-])>:is(button,input[id^=cap-]){flex:1 1 100%!important;width:100%}\n.sc-host .ups-real-track{transform:scale(.85)!important;transform-origin:center}\n.sc-host .ups-web-extra{grid-template-columns:minmax(0,1fr);color:#151a17}\n}"});await p.addScriptTag({content:"(()=>{\n const mail='mailto:kontakt@upsellio.pl';\n let step='', queued=false;\n function sync(){\n  queued=false;\n  for(const a of document.querySelectorAll('.m-bar a')){\n   if(a.textContent.trim()==='Napisz' && a.pathname==='/kontakt/' && a.origin===location.origin){\n    a.href=mail;\n    a.dataset.ev='email_click';\n    a.removeAttribute('data-dc-tpl');\n   }\n  }\n  const f=document.getElementById('formularz');\n  if(!f)return;\n  const current=f.querySelector('#k-name')?'details':f.querySelector('input[type=checkbox]')?'schedule':f.querySelector('.vis3 button')?'service':'';\n  if(!current||step===current)return;\n  const changed=!!step;\n  step=current;\n  for(const [id,value] of [['k-name','name'],['k-phone','tel'],['k-www','url']]){\n   const field=document.getElementById(id);\n   if(field)field.autocomplete=value;\n  }\n  if(!changed)return;\n  const heading=f.querySelector('.vis3 h2,.vis3 h3');\n  if(heading){heading.tabIndex=-1;heading.focus({preventScroll:true})}\n  const top=f.getBoundingClientRect().top;\n  if(top<80||top>innerHeight/3)window.scrollBy({top:top-88,behavior:'instant'});\n }\n new MutationObserver(()=>{if(!queued){queued=true;requestAnimationFrame(sync)}}).observe(document.body,{childList:true,subtree:true});\n sync();\n})();"});for(const width of widths){await p.setViewportSize({width,height:800});await geometry(p,width,1)}
   await p.setViewportSize({width:360,height:800});
   await c.setOffline(true);
   await p.setViewportSize({width:320,height:800});
   console.log('TREE',path,JSON.stringify(await p.evaluate(()=>Array.from(document.querySelectorAll('.res-card,.ups-web-extra,.u3-search, #b-q, input[type=email]')).slice(0,5).map(e=>{let a=[];for(let i=0;i<5&&e;i++,e=e.parentElement)a.push([e.className,e.offsetWidth,e.style.cssText.slice(0,220),Array.from(e.children).slice(0,5).map(x=>x.tagName+'.'+x.className)]);return a}))));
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
    if(await x.count()){await x.fill("example.pl");await x.evaluate(e=>e.parentElement.querySelector("button")?.click()); await p.waitForTimeout(350);
    console.log("EXTRA",path,await p.locator('.ups-web-extra').count(),await x.evaluate(e=>e.parentElement.outerHTML.slice(0,350)));
    for(const width of widths.slice(0,4)){await p.setViewportSize({width,height:800});await geometry(p,width,4)}}
   }
  }catch(e){console.log('TEST_ERROR',path,e.message.slice(0,240));process.exitCode=1}
  await c.close()
 }
 await b.close()
})().catch(e=>{console.error(e);process.exit(1)});
