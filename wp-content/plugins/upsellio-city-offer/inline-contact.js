(() => {
  const ajax = document.currentScript.dataset.ajax;
  const selector = 'input:is(#cap-hero,#cap-www,#cap-instagram,#cap-fraza,#cm-mail)';
  const post = async data => {
    const res = await fetch(ajax,{method:'POST',credentials:'same-origin',body:new URLSearchParams(data)});
    const json = await res.json();
    if (!res.ok || !json.success) throw new Error(json?.data?.message || 'Nie udało się wysłać zgłoszenia.');
    return json.data;
  };
  function mount(input) {
    if (input.dataset.inlineReady) return;
    const row = input.parentElement;
    const button = row.querySelector('button');
    if (!button) return;
    if (input.dataset.upsWebEnhanced && row.nextElementSibling?.classList.contains('ups-web-extra')) row.nextElementSibling.remove();
    input.dataset.upsWebEnhanced = '1';
    input.dataset.inlineReady = '1';
    const calc = input.id === 'cm-mail';
    const form = document.createElement('form');
    form.className = 'ups-mini';
    form.hidden = true;
    form.id = 'contact-'+input.id;
    input.setAttribute('aria-controls',form.id);
    form.innerHTML = '<strong>Jak się z Tobą skontaktować?</strong>'+
      '<label>Imię (opcjonalnie)<input name="person" autocomplete="given-name" maxlength="60"></label>'+
      (calc?'':'<label>E-mail *<input name="mail" type="email" autocomplete="email" maxlength="254" required></label>')+
      '<label>Telefon (opcjonalnie)<input type="tel" name="phone" autocomplete="tel" maxlength="25"></label>'+
      '<input type="text" name="website" tabindex="-1" aria-hidden="true" autocomplete="off" style="display:none">'+
      '<label class="ups-ok"><input type="checkbox" required name="permission"><span>Zgadzam się na kontakt w sprawie zgłoszenia. <a target="_blank" rel="noopener" href="/polityka-prywatnosci/">Polityka prywatności</a></span></label>'+
      '<button type="submit">Wyślij zgłoszenie →</button><div role="status" aria-live="polite"></div>';
    row.after(form);
    const f=form.elements, email=calc?input:f.mail, status=form.lastElementChild;
    const send=form.querySelector('button');
    let busy=false,done=false;
    const show=()=>{
      if (done || busy) return;
      form.hidden = !input.value.trim();
      input.setAttribute('aria-expanded',String(!form.hidden));
      status.textContent='';
    };
    input.addEventListener('input',show);
    input.addEventListener('change',show);
    show();
    const proceed=e=>{
      e.preventDefault();e.stopImmediatePropagation();
      show();
      if (done || busy) return;
      if (form.hidden || !input.reportValidity()) return input.focus();
      if (!email.value.trim()) return email.focus();
      if (!f.permission.checked) return f.permission.focus();
      form.requestSubmit();
    };
    document.addEventListener('click',e=>{
      if (button.contains(e.target)) proceed(e);
    },true);
    document.addEventListener('keydown',e=>{if(e.target===input && e.key==='Enter'&&!e.isComposing)proceed(e)},true);
    form.addEventListener('submit',async e=>{
      e.preventDefault();e.stopPropagation();
      if (busy || done || form.hidden || !input.value.trim() || !email.reportValidity()) return;
      const subject=calc?Array.from(row.parentElement.parentElement.children).filter(el=>el!==row.parentElement).map(el=>el.innerText).join('\n').trim().slice(0,900):input.value.trim();
      const payload={action:'ups_inline_submit',kind:input.id,subject,page:location.pathname,
        email:email.value.trim(),phone:f.phone.value.trim(),name:f.person.value.trim(),website:f.website.value,consent:f.permission.checked?'1':'0'};
      busy=true;send.disabled=true;button.disabled=true;status.textContent='Wysyłanie…';
      try {
        const {nonce}=await post({action:'upsellio_refresh_lead_form_nonce'});
        if(!nonce)throw new Error('Odśwież stronę i spróbuj ponownie.');
        const result=await post({...payload,nonce});
        if (!result.saved) throw new Error('Brak potwierdzenia zapisu.');
        done=true;input.disabled=true;
        if (window.Cookiebot?.consent?.statistics || window.upsellioCookie?.statistics) {
          window.dataLayer?.push?.({event:'generate_lead',event_id:result.event_id,form_id:input.id});
        }
        status.textContent='Dziękuję! Zgłoszenie zostało zapisane. Skontaktuję się z Tobą.';
        form.replaceChildren(status);
      } catch(err) {
        status.textContent=err.message || 'Nie udało się wysłać. Spróbuj ponownie.';
        button.disabled=false;send.disabled=false;
      } finally {busy=false;}
    });
  }
  const scan=()=>document.querySelectorAll(selector).forEach(mount);
  scan();
  new MutationObserver(records=>{
    for(const r of records)for(const n of r.addedNodes)if(n.nodeType===1){
      if(n.matches(selector)) mount(n);
      n.querySelectorAll(selector).forEach(mount);
    }
  }).observe(document.body,{subtree:true,childList:true});
})();