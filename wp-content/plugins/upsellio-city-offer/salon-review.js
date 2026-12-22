(()=>{
 const url=new URL('salon-review.jpg',document.currentScript.src).href;
 const preview=new Image();
 preview.onload=()=>{
   let attempts=0;
   function show(){
     let found=false;
     for(const label of document.querySelectorAll('strong')){
       if(label.textContent.trim()!=='Ciepli')continue;
       const card=label.parentElement?.parentElement?.parentElement;
       if(!card?.textContent.includes('Opinie klientek')||card.querySelectorAll('img').length!==1)continue;
       const img=card.querySelector('img'), frame=img.parentElement;
       found=true;
       if(frame.querySelector('.ups-review-stars'))continue;
       img.removeAttribute('srcset');
       img.src=url;
       img.alt='Przykładowa opinia klientki po zabiegu';
       frame.style.position='relative';
       const rating=document.createElement('span');
       rating.className='ups-review-stars';
       rating.setAttribute('aria-hidden','true');
       rating.textContent='★★★★★';
       rating.style.cssText='position:absolute;bottom:4px;left:50%;transform:translateX(-50%);background:rgba(38,23,20,.84);color:#ffdc81;border-radius:20px;padding:2px 6px;font:10px/1.1 Arial,sans-serif;letter-spacing:.5px;white-space:nowrap;pointer-events:none';
       frame.appendChild(rating);
     }
     if(!found&&++attempts<60)setTimeout(show,150);
   }
   show();
 };
 preview.src=url;
})();