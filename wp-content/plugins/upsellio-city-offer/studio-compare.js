(()=>{
const src=document.currentScript.src, photo=new URL('kuchnie.jpg',src).href;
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
 add(old,'u-then',`<div class="u-brand"><b>Stolarnia Dębowa</b><small>MEBLE NA ZAMÓWIENIE • TRÓJMIASTO</small></div>
 <div class="u-links">Strona główna　 |　 O firmie　 |　 Oferta　 |　 Galeria　 |　 Kontakt</div>
 <div class="u-catalog"><div class="u-aside"><b>Nasza oferta</b><div>»　Meble kuchenne</div><div>»　Szafy wnękowe</div><div>»　Garderoby</div><div>»　Meble biurowe</div><b>Kontakt</b><p>pon. – pt. 8.00 – 16.00<br>Gdańsk, woj. pomorskie</p></div><div class="u-pic"><span>Galeria realizacji　 /　 Kuchnie　 /　 Zdjęcie 1 z 8</span></div><div class="u-about"><b>Witamy na naszej stronie!</b><p>Nasza firma od wielu lat zajmuje się wykonywaniem mebli na indywidualne zamówienie.</p><p>Zapraszamy do zapoznania się z naszą ofertą oraz galerią realizacji.</p><u>czytaj więcej »</u></div></div>`);
 add(modern,'u-now',`<div class="u-top"><b>Dębowa<span>.</span></b><small>Kuchnie　　 Zabudowy　　 Nasze realizacje</small><strong>Gdańsk • Gdynia • Sopot</strong></div>
 <div class="u-main"><div class="u-space"><div>01　 /　 06　　 <b>Dąb naturalny, Gdańsk</b></div></div>
 <div class="u-copy"><small>STOLARNIA DĘBOWA　 /　 TRÓJMIASTO</small><div class="u-title">Kuchnie na wymiar<br><i>w 6 tygodni.</i></div><div class="u-cost">Od 18 000 zł z montażem</div><div class="u-cta">Umów bezpłatną wycenę　 ↗</div><div class="u-stars"><span>★★★★★</span>　4,9 / 5　 ·　 86 opinii</div></div></div>`);
 box.style.setProperty('--u-photo','url("'+photo+'")');
 box.classList.add('u-studio');
 for(const el of [old,modern]){el.classList.add('u-layer');for(const c of el.children)if(!c.classList.contains('u-view'))c.setAttribute('aria-hidden','true')}
 prev.classList.add('u-prev');next.classList.add('u-next');
 const label=section;
 if(label){const p=[...section.querySelectorAll('p,div,span')].find(x=>!x.childElementCount&&x.innerText.includes('Po lewej'));if(p)p.textContent='Ta sama stolarnia, dwa projekty. Przesuń suwak i sprawdź, jak szybko znajdziesz cenę, termin i sposób zamówienia wyceny.'}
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
   [main,...cards,phone].forEach((el,i)=>{
     if(el.querySelector('.up-photo'))return;
     const img=document.createElement('img');
     img.className='up-photo';
     img.alt=i===4?'Sklep z kosmetykami na ekranie telefonu':'';
     img.decoding='async';
     img.onload=()=>el.classList.add('up-ready');
     el.classList.add('up-slot',i===0?'up-banner':i===4?'up-phone':'up-room');
     img.src=new URL(['stolarnia','kuchnia','salon','szafa','telefon'][i]+'.jpg',root).href;
     el.appendChild(img);
   });
   return true;
 }
 let count=0;function run(){if(!refresh()&&++count<60)setTimeout(run,150)}run();
})();
