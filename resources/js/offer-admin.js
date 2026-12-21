const pending = new WeakSet();
const initialized = new WeakSet();
document.querySelectorAll('[data-offer-statistics]').forEach(panel=>{
    const form=panel.querySelector('form'),output=panel.querySelector('[data-offer-statistics-result]');let loaded=false,controller,sequence=0;
    const load=async()=>{controller?.abort();controller=new AbortController();const token=++sequence;const url=new URL(panel.dataset.url);url.search=new URLSearchParams(new FormData(form));try{const response=await fetch(url,{headers:{Accept:'application/json'},signal:controller.signal});const data=await response.json();if(!response.ok)throw data;if(token!==sequence)return;const labels=JSON.parse(output.dataset.labels);output.replaceChildren();for(const [key,label] of Object.entries(labels)){const row=document.createElement('p');const value=Number(data.statistics[key]||0);row.textContent=label+': '+(key.endsWith('_agorot')?new Intl.NumberFormat(document.documentElement.lang,{style:'currency',currency:'ILS'}).format(value/100):new Intl.NumberFormat(document.documentElement.lang).format(value));output.append(row);}loaded=true;}catch(error){if(error.name!=='AbortError')output.textContent=error.errors?Object.values(error.errors).flat().join(' / '):panel.dataset.error;}};
    panel.addEventListener('toggle',()=>{if(panel.open&&!loaded)load();});form.addEventListener('submit',event=>{event.preventDefault();load();});
});
const filters=document.querySelector('[data-offer-filter]');
if(filters) {
    const results=document.querySelector('[data-offer-results]');let controller,sequence=0,timer;
    const refresh=async url=>{controller?.abort();controller=new AbortController();const token=++sequence;results.setAttribute('aria-busy','true');try{const response=await fetch(url,{headers:{'X-Offer-List':'1'},signal:controller.signal,redirect:'error'});if(!response.ok)throw new Error();const html=await response.text();if(token===sequence){results.innerHTML=html;history.replaceState({},'',url);}}catch(error){if(error.name!=='AbortError'){const message=results.querySelector('[data-offer-command-feedback]');if(message)message.textContent=message.dataset.error;}}finally{if(token===sequence)results.removeAttribute('aria-busy');}};
    document.addEventListener('offer:changed',()=>refresh(location.href));
    filters.addEventListener('submit',event=>{event.preventDefault();const url=new URL(filters.action);url.search=new URLSearchParams(new FormData(filters));refresh(url);});
    filters.addEventListener('change',()=>filters.requestSubmit());
    filters.querySelector('[type=search]')?.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(()=>filters.requestSubmit(),250);});
    results.addEventListener('click',event=>{const link=event.target.closest('a[href*="page="]');if(link){event.preventDefault();refresh(link.href);}});
}
function initialize(form) {
    if (initialized.has(form)) return;
    initialized.add(form);
    form.dataset.overlap = form.querySelector('[data-offer-overlap]').textContent;
    for(const audience of ['retail','wholesale']) form.dataset[audience]=form.querySelector(`[name="${audience}_method"]`).closest('fieldset').querySelector('legend').textContent;
    const scope = form.querySelector('[data-offer-scope]');
    const search = form.querySelector('[data-offer-search]');
    const options = form.querySelector('[data-offer-options]');
    const selected = form.querySelector('[data-offer-selected]');
    const feedback = form.querySelector('[data-offer-feedback]');
    const more = form.querySelector('[data-offer-more]');
    const fields = {products:'product_ids[]',variants:'variant_ids[]',brands:'brand_ids[]',categories:'category_ids[]'};
    let page = 1, timer, controller, sequence = 0;
    async function load(append = false) {
        form.querySelector('[data-offer-types]').hidden = scope.value !== 'product_types';
        form.querySelector('[data-offer-targets]').hidden = !fields[scope.value];
        const fixed=form.querySelector('[name=quick_product_id]');
        const fixedWholeProduct=Boolean(fixed && scope.value==='products');
        options.hidden=fixedWholeProduct;search.closest('label').hidden=fixedWholeProduct;
        if(fixedWholeProduct){options.replaceChildren();more.hidden=true;return;}
        if (!fields[scope.value]) return;
        controller?.abort(); controller = new AbortController(); const token = ++sequence;
        const url = new URL(form.dataset.targetUrl, location.href);
        url.search = new URLSearchParams({kind:scope.value,q:search.value,page:String(page)});
        const fixedProduct=form.querySelector('[name=quick_product_id]');
        if(fixedProduct)url.searchParams.set('product_id',fixedProduct.value);
        try {
            const response = await fetch(url, {headers:{Accept:'application/json'},signal:controller.signal});
            if (!response.ok) throw new Error();
            const data = await response.json(); if (token !== sequence) return;
            if (!append) options.replaceChildren();
            for (const item of data.items) {
                if ([...selected.querySelectorAll('input')].some(input => input.name === fields[scope.value] && input.value === String(item.id))) continue;
                const label = document.createElement('label');
                const input = document.createElement('input'); input.type = 'checkbox'; input.name = fields[scope.value]; input.value = item.id;
                const text = document.createElement('bdi'); text.textContent = item.label;
                label.append(input,text); options.append(label);
            }
            more.hidden = !data.next;
        } catch(error) { if (error.name !== 'AbortError') feedback.textContent = form.dataset.error; }
    }
    scope.addEventListener('change', () => { selected.replaceChildren(); page=1; load(); });
    search.addEventListener('input', () => { clearTimeout(timer); timer=setTimeout(() => {page=1;load();},250); });
    more.addEventListener('click', () => {page++;load(true);});
    options.addEventListener('change', event => {if(event.target.checked) selected.append(event.target.closest('label'));});
    selected.addEventListener('change', event => {if(!event.target.checked) event.target.closest('label').remove();});
    let previewController, previewSequence=0, previewTimer, hasPreview=false;
    form.addEventListener('input',()=>{if(hasPreview){clearTimeout(previewTimer);previewTimer=setTimeout(()=>form.querySelector('[data-offer-preview]').click(),300);}});
    form.querySelector('[data-offer-preview]').addEventListener('click', async () => {
        const output=form.querySelector('[data-offer-preview-result]'); const body=new FormData(form); body.delete('_method');
        previewController?.abort();previewController=new AbortController();const token=++previewSequence;output.setAttribute('aria-busy','true');
        try {
            const response=await fetch(form.dataset.previewUrl,{method:'POST',headers:{Accept:'application/json'},body,signal:previewController.signal});
            const data=await response.json(); if(!response.ok) throw data;
            if(token!==previewSequence)return;hasPreview=true;
            output.replaceChildren();
            const count=document.createElement('p'); count.textContent=String(data.variant_count); output.append(count);
            for(const variant of data.variants) {
                const row=document.createElement('p');
                row.textContent=[variant.product,variant.label,variant.sku,...Object.entries(variant.prices).map(([aud,price]) => `${form.dataset[aud]}: ${(price.base_agorot/100).toFixed(2)} → ${(price.final_agorot/100).toFixed(2)} ₪`)].join(' · '); output.append(row);
            }
            if(data.conflicts.retail.length || data.conflicts.wholesale.length) {const warning=document.createElement('p');warning.textContent=form.dataset.overlap;output.append(warning);}
        } catch(error) {if(error.name!=='AbortError' && token===previewSequence)output.textContent=error.errors ? Object.values(error.errors).flat().join(' / ') : form.dataset.error;}
        finally {if(token===previewSequence)output.removeAttribute('aria-busy');}
    });
    form.addEventListener('submit', async event => {
        event.preventDefault(); if(pending.has(form)) return; pending.add(form);
        const submit=form.querySelector('[type=submit]');submit.disabled=true;feedback.textContent='';
        try {
            const response=await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
            const data=response.status===204 ? null : await response.json();
            if(!response.ok) throw data;
            if(data?.offer) {
                form.action=data.update_url;
                for(const [name,value] of Object.entries({_method:'PATCH',version:data.offer.version,exclude_offer_id:data.offer.id})) {let input=form.querySelector(`[name="${name}"]`);if(!input){input=document.createElement('input');input.type='hidden';input.name=name;form.append(input);} input.value=value;}
            } else {const version=form.querySelector('[name=version]');if(version)version.value=Number(version.value)+1;}
            feedback.textContent=form.dataset.saved;
            document.dispatchEvent(new Event('offer:changed'));
        } catch(error) {feedback.textContent=error?.errors ? Object.values(error.errors).flat().join(' / ') : error?.message || form.dataset.error;}
        finally {pending.delete(form);submit.disabled=false;}
    });
    load();
}
document.querySelectorAll('[data-offer-form]').forEach(initialize);
document.addEventListener('submit', async event=>{
    const form=event.target.closest('[data-offer-command]');if(!form)return;
    event.preventDefault();if(pending.has(form))return;pending.add(form);
    const button=form.querySelector('button');button.disabled=true;
    const output=document.querySelector('[data-offer-command-feedback]');
    try {
        const response=await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
        const data=response.status===204?null:await response.json();if(!response.ok)throw data;
        output.textContent=output.dataset.saved;
        if(data?.edit_url){const link=document.createElement('a');link.href=data.edit_url;link.textContent=' #'+data.id;output.append(link);}
        document.dispatchEvent(new Event('offer:changed'));
        // A confirmed lifecycle write requires a fresh record before another write.
    }catch(error){output.textContent=error?.errors?Object.values(error.errors).flat().join(' / '):error?.message||output.dataset.error;button.disabled=false;}
    finally{pending.delete(form);}
});
document.querySelectorAll('[data-new-product-offer]').forEach(toggle => {
    const form=toggle.closest('form'), fields=form.querySelector('[data-initial-offer]');
    const variantSelection=fields.querySelector('[data-draft-variant-selection]'), variantChoices=fields.querySelector('[data-draft-variants]');
    const draftChoices=()=>{
        const saved=new Set([...variantChoices.querySelectorAll('input:checked')].map(input=>input.value));variantChoices.replaceChildren();variantChoices.hidden=variantSelection.value!=='selected';
        for(const sku of form.querySelectorAll('input[name^="variants["][name$="[sku]"]')){
            const index=sku.name.match(/^variants\[(\d+)\]/)?.[1];if(index===undefined)continue;
            const label=document.createElement('label'),input=document.createElement('input');input.type='checkbox';input.name='initial_offer[variant_indexes][]';input.value=index;input.checked=saved.has(index);input.disabled=variantChoices.hidden;
            const title=form.querySelector(`[name="variants[${index}][label_${document.documentElement.lang}]"]`);
            label.append(input,document.createTextNode((title?.value||'')+' · '+sku.value));variantChoices.append(label);
        }
    };
    variantSelection.addEventListener('change',draftChoices);
    form.addEventListener('input',event=>{if(event.target.name?.startsWith('variants['))draftChoices();});
    toggle.addEventListener('change',()=>{fields.hidden=fields.disabled=!toggle.checked;});
    let saved=false;
    const preview=form.querySelector('[data-initial-offer-preview]');let previewController,previewVersion=0;
    preview?.addEventListener('click',async()=>{
        previewController?.abort();previewController=new AbortController();const version=++previewVersion;const output=form.querySelector('[data-initial-offer-preview-result]');
        try{const response=await fetch(preview.dataset.url,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form),signal:previewController.signal});const data=await response.json();if(!response.ok)throw data;if(version!==previewVersion)return;output.replaceChildren();for(const item of data.variants){const row=document.createElement('p');row.textContent=[item.sku,item.label,item.audience,`${item.base} → ${item.final} ₪`].join(' · ');output.append(row);}}catch(error){if(error.name!=='AbortError'&&version===previewVersion)output.textContent=error.errors?Object.values(error.errors).flat().join(' / '):preview.dataset.error;}
    });
    form.addEventListener('submit',async event=>{
        if(!toggle.checked)return;
        event.preventDefault();if(saved||pending.has(form))return;
        pending.add(form);const submit=form.querySelector('[type=submit]');submit.disabled=true;
        let feedback=form.querySelector('[data-initial-feedback]');if(!feedback){feedback=document.createElement('p');feedback.dataset.initialFeedback='';feedback.setAttribute('role','status');form.append(feedback);}
        try {
            const response=await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
            const data=await response.json();if(!response.ok)throw data;
            saved=true;feedback.replaceChildren();const link=document.createElement('a');link.href=data.show_url;link.textContent=data.product.internal_code;feedback.append(link);
        } catch(error) {feedback.textContent=error?.errors?Object.values(error.errors).flat().join(' / '):error?.message||'—';}
        finally {pending.delete(form);submit.disabled=saved;}
    });
});
document.addEventListener('click',async event => {
    const link=event.target.closest('[data-quick-offer]'); if(!link) return;
    event.preventDefault();
    const dialog=document.createElement('dialog');dialog.className='offer-editor-dialog';dialog.setAttribute('aria-label',link.textContent.trim());
    const close=document.createElement('button');close.type='button';close.textContent='×';close.setAttribute('aria-label',link.dataset.close);close.className='offer-editor-close';
    dialog.append(close);document.body.append(dialog);dialog.showModal();close.addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>{dialog.remove();link.focus();});
    try {const response=await fetch(link.href,{headers:{'X-Offer-Partial':'1'},redirect:'error'});if(!response.ok)throw new Error();const content=document.createElement('div');content.innerHTML=await response.text();dialog.append(content);initialize(content.querySelector('[data-offer-form]'));}catch{dialog.append(document.createTextNode(link.dataset.error));}
});

