(() => {
 'use strict';
 const key='ups_visit_1', now=()=>Date.now(), allowed=()=>window.Cookiebot?.consent?.statistics===true;
 const path=location.pathname;
 if(!/^\/[a-z0-9/-]*$/.test(path)||/wp-|reset|konto|preview|password/.test(path)||document.body.classList.contains('error404'))return;
 let rows=[], active=false, last=now(), touch=last, start=last, current='', lastWrite=0;
 const clean=s=>(s||'').replace(/\s+/g,' ').trim().slice(0,68);
 const section=()=>{
   const at=document.elementFromPoint(innerWidth/2,innerHeight*.45);
   if(at?.closest('footer'))return 'Stopka';
   if(at?.closest('#formularz,.ups-mini'))return 'Formularz';
   const box=at?.closest('section,article');
   if(box?.id==='cennik')return 'Cennik';
   if(box?.id==='o-mnie')return 'O mnie';
   const heading=box?.querySelector('h2,h1')||Array.from(document.querySelectorAll('main h2,main h1')).filter(h=>h.getBoundingClientRect().top<=innerHeight*.45).pop();
   return clean(heading?.textContent)||box?.id||'Początek strony';
 };
 function save(){
   if(!active||!allowed())return;
   try{sessionStorage.setItem(key,JSON.stringify({rows,start,touch}));lastWrite=now()}catch{}
 }
 function erase(){
   rows=[];active=false;current='';
   try{sessionStorage.removeItem(key)}catch{}
   document.querySelectorAll('.ups-share').forEach(x=>x.remove());
 }
 function add(kind,title){
   if(!active||!allowed())return;
   rows.push([Math.round((now()-start)/1000),path.slice(0,115),kind,clean(title),0]);
   if(rows.length>100)rows.shift();
 }
 function begin(){
   if(!allowed()||active)return;
   start=touch=last=now();active=true;
   try{
     const old=JSON.parse(sessionStorage.getItem(key));
     if(old&&Array.isArray(old.rows)&&now()-old.touch<1800000){rows=old.rows.slice(-99);start=old.start}
   }catch{}
   add('page','Wejście');save();forms();
 }
 function tick(){
   if(!allowed()){if(active || window.Cookiebot?.hasResponse) {if(active)erase();else try{sessionStorage.removeItem(key)}catch{}}return}
   begin();
   const t=now(), delta=t-last;last=t;
   if(document.hidden||!document.hasFocus()||t-touch>30000||delta>2200||delta<=0)return;
   const title=section();
   if(title!==current||rows.at(-1)?.[2]!=='view'){current=title;add('view',title)}
   rows.at(-1)[4]+=delta;
   if(t-lastWrite>=4000)save();
 }
 function activity(){
   if(!allowed())return;
   if(now()-touch>=1800000){erase();begin()}
   if(now()-touch>30000)last=now();
   touch=now();
 }
 for(const ev of ['pointerdown','keydown','scroll','touchstart','focus'])window.addEventListener(ev,activity,{capture:true,passive:true});
 document.addEventListener('visibilitychange',()=>{last=now();save()});
 window.addEventListener('pagehide',save);
 window.addEventListener('pageshow',e=>{if(e.persisted){active=false;rows=[];begin()}});
 window.addEventListener('CookiebotOnDecline',erase);
 window.addEventListener('CookiebotOnAccept',()=>allowed()?begin():erase());
 document.addEventListener('click',e=>{
   if(!allowed()||!e.isTrusted)return;
   const el=e.target.closest('button,a,summary,[role=button]');
   if(!el||el.closest('.ups-share,#wpadminbar,[id^=Cybot],#CookiebotWidget'))return;
   let label=el.protocol==='tel:'?'Telefon':el.protocol==='mailto:'?'E-mail':clean(el.getAttribute('aria-label')||el.innerText);
   if(!label||/@|\d[\d ()+-]{7,}|https?:/.test(label))return;
   tick();add('click',label);save();
 },true);
 document.addEventListener('change',e=>{
   if(allowed()&&e.target.matches('input[type=range]'))add('click','Zmiana suwaka · '+section());
 },true);
 function forms(){
   if(!active||!allowed())return;
   for(const root of document.querySelectorAll('form.ups-mini,#formularz')){
     if(root.querySelector('.ups-share')||root.closest('.ups-mini')!==null&&!root.matches('.ups-mini'))continue;
     const anchor=root.matches('.ups-mini')?root.querySelector('button[type=submit]'):root.querySelector('input[type=checkbox]')?.closest('label') || (root.innerText.includes('Krok 3 z 3') ? root.querySelector('button:last-child')?.parentElement : null);
     if(!anchor||anchor===root||!root.contains(anchor))continue;
     const label=document.createElement('label');
     label.className='ups-share ups-ok';
     label.style.cssText='grid-column:1/-1;display:flex;align-items:flex-start;gap:8px;font-size:13px;line-height:1.45;text-align:left;font-weight:400';
     label.innerHTML='<input type="checkbox" style="width:18px;height:18px;flex:none;appearance:auto;margin:0"><span>Dołącz do zgłoszenia odwiedzone strony, czas w sekcjach i kliknięcia z tej wizyty, aby ułatwić przygotowanie rozmowy (opcjonalnie, 30 dni).</span>';
     anchor.before(label);
   }
 }
 const original=window.fetch;
 window.fetch=function(resource,options){
   try{
     if(active&&allowed()&&options?.method?.toUpperCase()==='POST'&&now()-touch<1800000){
       const url=new URL(resource.url||resource,location.href);
       const action=options.body?.get?.('action');
       const inline=action==='ups_inline_submit';
       const root=inline?document.getElementById('contact-'+options.body.get('kind')):document.querySelector('#formularz');
       if(url.origin===location.origin&&(/^\/wp-admin\/admin-ajax\.php$/.test(url.pathname)||url.pathname.startsWith('/wp-json/'))&&
         root?.querySelector('.ups-share input:checked')&&(inline||location.pathname==='/kontakt/')&&!/nonce|track|insight/i.test(action||'')){
         tick();
         const pack=rows.slice(-75);
         const encode=()=>btoa(unescape(encodeURIComponent(JSON.stringify(pack))));
         while(pack.length&&encode().length>5800)pack.shift();
         const headers=new Headers(options.headers);
         headers.set('X-Ups-Visit',encode());
         options={...options,headers,redirect:'error'};
       }
     }
   }catch{}
   return original.call(this,resource,options);
 };
 setInterval(tick,1000);
 let scheduled=false;
 new MutationObserver(()=>{if(active&&!scheduled){scheduled=true;requestAnimationFrame(()=>{scheduled=false;forms()})}}).observe(document.body,{subtree:true,childList:true});
 begin();
})();