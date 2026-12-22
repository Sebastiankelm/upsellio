(()=>{
const src=document.currentScript.src, photo=new URL('studio.jpg',src).href;
function draw(){
 const section=document.querySelector('#przed-po');
 if(!section)return false;
 const range=section.querySelector('input[type=range]');
 if(!range)return false;
 const box=range.parentElement,[old,modern,divider,prev,next]=box.children;
 if(!old||!modern||!divider||prev?.innerText.trim()!=='Przed'||next?.innerText.trim()!=='Po')return false;
 if(box.classList.contains('u-studio'))return true;
 const add=(parent,cls,html)=>{
  const el=document.createElement('div');el.className=cls+' u-view';el.innerHTML=html;el.setAttribute('aria-hidden','true');parent.appendChild(el);
 };
 add(old,'u-then',`<div class="u-menu"><b>Stolarnia Dębowa</b><span>Start　　 O firmie　　 Oferta　　 Galeria　　 Kontakt</span></div><div class="u-former"><div class="u-snapshot"></div><div class="u-desc"><b>Witamy na naszej stronie</b><p>Wykonujemy meble kuchenne na zamówienie na terenie Trójmiasta. Ceny z montażem zaczynają się od 18 000 zł. Czas realizacji wynosi 6 tygodni.</p><u>Kontakt w sprawie wyceny</u></div></div>`);
 add(modern,'u-now',`<div class="u-cover"></div><div class="u-menu"><b>DĘBOWA<span>✳</span></b><span>Kuchnie　　 Realizacje　　 O nas</span><strong>Trójmiasto　 ↗</strong></div><div class="u-pitch"><div class="u-rating">★★★★★　4,9　 ·　 86 opinii</div><div class="u-headline">Kuchnie na wymiar<br>w 6 tygodni.</div><div class="u-quote">Od 18 000 zł z montażem</div><div class="u-action">Umów bezpłatną wycenę　 ↗</div></div><div class="u-count">01　 ━━━━━　 04　　 Gdańsk, Oliwa</div>`);
 box.style.setProperty('--u-photo','url("'+photo+'")');
 box.classList.add('u-studio');
 for(const el of [old,modern]){el.classList.add('u-layer');for(const c of el.children)if(!c.classList.contains('u-view'))c.setAttribute('aria-hidden','true')}
 prev.classList.add('u-prev');next.classList.add('u-next');
 const label=section;
 if(label){const p=[...section.querySelectorAll('p,div,span')].find(x=>!x.childElementCount&&x.innerText.includes('Po lewej'));if(p)p.textContent='Ta sama kuchnia, to samo zdjęcie i ta sama oferta. Przesuń suwak i sprawdź, na której stronie szybciej znajdziesz cenę, termin i kontakt.'}
 for(const el of section.querySelectorAll('span,p,div'))if(el.childElementCount===0&&el.innerText.includes('przykładowy projekt'))el.textContent='Przesuń suwak w lewo lub w prawo · przykładowe projekty, ceny i opinie';
 return true;
}
let tries=0;function start(){if(draw()||++tries>60)return;setTimeout(start,150)}start();
})();
(()=>{
 const root=document.currentScript.src;
 function refresh(){
   const texts=[...document.querySelectorAll('section :is(div,span,h3)')].filter(e=>!e.childElementCount&&!e.closest('#przed-po'));
   const find=t=>texts.find(e=>e.textContent.trim()===t);
   const main=find('Kuchnie na wymiar w 6 tygodni')?.parentElement?.parentElement;
   const phone=find('Projekt pod telefon')?.closest('article')?.firstElementChild;
   const cards=['Kuchnia dębowa','Zabudowa salonu','Szafa wnękowa'].map(t=>find(t)?.previousElementSibling);
   if(!main?.querySelector('svg.ill')||!phone||cards.some(e=>!e?.matches('.ph')))return false;
   [main,...cards].forEach((el,i)=>{
     if(el.querySelector('.up-photo'))return;
     const img=document.createElement('img');
     img.className='up-photo';
     img.alt='';
     img.decoding='async';
     img.onload=()=>el.classList.add('up-ready');
     el.classList.add('up-slot',i===0?'up-banner':'up-room');
     img.src=new URL(['stolarnia','kuchnia','salon','szafa'][i]+'.jpg',root).href;
     el.appendChild(img);
   });
   if(!phone.querySelector('.run-demo')){
     const demo=document.createElement('div');
     demo.className='run-demo';
     demo.innerHTML=`<div class="run-top"><b>PACE / 01</b><span>SKLEP DEMO</span></div><div class="run-product"><img alt="Srebrno-niebieski but do biegania"><div><strong>Velocity One</strong><small>Silver / Cobalt</small><b>429 zł</b></div></div><div class="run-sizes" role="group" aria-label="Wybierz rozmiar w sklepie demonstracyjnym">${[38,39,40,41,42].map(n=>'<button type="button" aria-pressed="'+(n===40)+'">'+n+'</button>').join('')}</div><button type="button" class="run-buy" aria-live="polite">Dodaj do koszyka　＋</button>`;
     demo.querySelector('img').src=new URL('pace.jpg',root).href;
     const buy=demo.querySelector('.run-buy'),sizes=demo.querySelectorAll('.run-sizes button');
     const reset=()=>{buy.textContent='Dodaj do koszyka　＋';buy.classList.remove('run-ok')};
     sizes.forEach(b=>b.onclick=()=>{sizes.forEach(x=>x.setAttribute('aria-pressed',String(x===b)));reset()});
     buy.onclick=()=>{if(buy.classList.contains('run-ok'))return reset();buy.textContent='✓ W koszyku · rozmiar '+demo.querySelector('[aria-pressed=true]').textContent;buy.classList.add('run-ok')};
     phone.classList.add('run-slot');phone.appendChild(demo);
     const desc=phone.parentElement.querySelector('h3')?.nextElementSibling;
     if(desc)desc.textContent='Wybierz rozmiar i dodaj buty do koszyka. Tak działa zakup jednym kciukiem.';
   }
   return true;
 }
 let count=0;function run(){if(!refresh()&&++count<60)setTimeout(run,150)}run();
})();
