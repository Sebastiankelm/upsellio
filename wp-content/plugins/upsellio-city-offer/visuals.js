(() => {
  const base = document.currentScript.src;
  const page = location.pathname.split('/')[1];
  function photo(el) {
    const copy = el.parentElement.parentElement.textContent.toLowerCase();
    if (page === 'marketing-google-ads') {
      if (/kuchnie|stolarniadebowa/.test(copy)) return ['kuchnia-ads','Kuchnia na wymiar'];
      if (/pompy|twojaenergia/.test(copy)) return ['pompa','Pompa ciepła'];
    }
    if (page === 'blog') {
      const url = el.closest('a')?.pathname;
      if (url === '/wycena-google-ads-brief/') return ['budzet','Planowanie budżetu reklamowego'];
      if (url === '/obsluga-meta-ads-kreacje-w-cenie/') return ['nagranie','Nagranie reklamy produktu'];
    }
    if (page === 'realizacje' && el.closest('.chip-dec')) return ['termin',''];
    if (page === 'tworzenie-stron-internetowych') {
      const item = el.parentElement.textContent.toLowerCase();
      if (item.includes('nadrukiem logo')) return ['logo-tasma','Przykładowa taśma z logo'];
      if (item.includes('przezroczysta')) return ['klar','Przykładowa taśma przezroczysta'];
      if (item.includes('szkło')) return ['szklo','Przykładowa taśma ostrzegawcza'];
    }
  }
  function refresh() {
    const selector = page === 'tworzenie-stron-internetowych' ? 'svg[viewBox="0 0 80 80"]' : 'svg.ill';
    for (const svg of document.querySelectorAll(selector)) {
      const el = svg.parentElement;
      const data = photo(el);
      if (!data || el.dataset.upPhoto === data[0]) continue;
      el.dataset.upPhoto = data[0];
      const img = new Image();
      img.className = 'up-context-photo';
      img.alt = data[1];
      img.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:1';
      img.onload = () => {
        if (el.dataset.upPhoto !== data[0]) return;
        if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
        el.style.overflow = 'hidden';
        el.querySelector('.up-context-photo')?.remove();
        el.append(img);
        svg.style.visibility = 'hidden';
      };
      img.src = new URL(data[0]+'.jpg',base).href;
    }
  }
  let frame;
  const observer = new MutationObserver(() => {
    if (!frame) frame = requestAnimationFrame(() => { frame = 0; refresh(); });
  });
  observer.observe(document.body,{childList:true,subtree:true});
  refresh();
  if (page !== 'blog') setTimeout(() => observer.disconnect(),15000);
})();