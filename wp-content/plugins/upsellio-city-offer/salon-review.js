(()=>{
 const base=document.currentScript.src;
 const pictures={
   Zimni:['salon-reels.jpg','Pierwszy kontakt z reklamą zabiegu w Reels'],
   Ciepli:['salon-opinie.svg','Przykładowa karta opinii klientki']
 };
 let attempts=0;
 function update(){
   let count=0;
   for(const label of document.querySelectorAll('strong')){
     const key=label.textContent.trim();
     if(!Object.prototype.hasOwnProperty.call(pictures,key))continue;
     const card=label.parentElement?.parentElement?.parentElement;
     if(!card?.textContent.includes(key==='Zimni'?'Wideo z zabiegu':'Opinie klientek')||card.querySelectorAll('img').length!==1)continue;
     const img=card.querySelector('img'), [file,alt]=pictures[key];
     count++;
     if(!img.src.endsWith(file)){
       img.removeAttribute('srcset');img.loading='eager';img.alt=alt;img.src=new URL(file,base).href;
     }
   }
   if(count<2&&++attempts<60)setTimeout(update,150);
 }
 update();
})();