(() => {
  const base = document.currentScript.src;
  function show() {
    const original = document.querySelector('.wt2-cfg')?.parentElement;
    if (!original || original.dataset.wtDemo) return;
    original.dataset.wtDemo = 'loading';
    const panel = document.createElement('div');
    panel.className = 'wt-product';
    panel.innerHTML = `<div class="wt-shot"><img alt=""><small>Wizualizacja produktu</small></div>
      <div class="wt-options"><strong>Taśma z nadrukiem</strong>
      <div role="group" aria-label="Kolor taśmy"><span>Kolor taśmy</span>
      <button type="button" data-tone="white">Biała</button><button type="button" data-tone="kraft">Brązowa</button></div>
      <div role="group" aria-label="Szerokość"><span>Szerokość</span>
      <button type="button" data-size="48">48 mm</button><button type="button" data-size="72">72 mm</button></div>
      <a href="https://wtapes.pl/" target="_blank" rel="noopener">Przejdź do WTapes ↗</a></div>`;
    let tone='white', size='48';
    const image=panel.querySelector('img');
    function update(){
      panel.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.tone===tone || b.dataset.size===size)));
      image.alt=(tone==='white'?'Biała':'Brązowa')+' taśma z nadrukiem, '+size+' mm';
      image.src=new URL('wt-'+tone+'-'+size+'.jpg',base).href;
    }
    panel.addEventListener('click',e=>{
      const btn=e.target.closest('button');
      if(!btn)return;
      tone=btn.dataset.tone||tone;
      size=btn.dataset.size||size;
      update();
    });
    image.addEventListener('load',()=>{
      if (original.isConnected) {
        original.style.setProperty('display','none','important');
        original.after(panel);
      }
    },{once:true});
    update();
  }
  show();
  const observer=new MutationObserver(show);
  observer.observe(document.body,{subtree:true,childList:true});
  setTimeout(()=>observer.disconnect(),12000);
})();