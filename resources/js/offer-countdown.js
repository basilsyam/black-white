const clock = { server: 0, origin: performance.now() };
const home = document.querySelector('[data-home-offers]');
let refreshing = false;
if(home) {clock.server=Number(home.dataset.serverNow);clock.origin=performance.now();}
async function refreshHome() {
    if(!home || refreshing)return;
    refreshing=true;
    try {
        const response=await fetch(home.dataset.url,{headers:{Accept:'application/json'},cache:'no-store'});
        if(!response.ok)throw new Error();
        const data=await response.json();
        home.innerHTML=data.html; home.dataset.next=data.next_boundary||'';
        document.dispatchEvent(new Event('storefront:updated'));
        clock.server=data.server_now;clock.origin=performance.now();
    } catch {home.dataset.next='';}
    finally {refreshing=false;}
}
function update() {
    if (document.hidden) return;
    if(home && Date.parse(home.dataset.next) <= clock.server+performance.now()-clock.origin) refreshHome();
    for (const label of document.querySelectorAll('[data-offer-countdown]')) {
        if (!clock.server) {clock.server=Number(label.dataset.serverNow);clock.origin=performance.now();}
        const end=Date.parse(label.dataset.end);
        if (!Number.isFinite(end)) {label.hidden=true;continue;}
        label.hidden=false;
        const minutes=Math.ceil((end-(clock.server+performance.now()-clock.origin))/60000);
        if(minutes<=0) {
            label.hidden=true;
            label.textContent='';
            const card=label.closest('[data-product-card]');
            card.querySelector('[data-card-add]').disabled=true;
            card.querySelector('[data-card-price]').textContent='—';
            card.querySelector('[data-card-old]').hidden=true;
            card.querySelector('[data-card-discount]').hidden=true;
            const sav=card.querySelector('[data-card-savings]'); if(sav) sav.hidden=true;
            if (!label.dataset.refreshed) {
                label.dataset.refreshed='1';
                if(home?.contains(card))refreshHome();
                else card.closest('.f05')?.dispatchEvent(new Event('catalog:refresh'));
            }
            continue;
        }
        const days=Math.floor(minutes/1440), hours=Math.floor(minutes%1440/60), mins=minutes%60;
        const number=new Intl.NumberFormat(document.documentElement.lang);
        label.textContent=label.dataset.prefix+' '+[[days,label.dataset.day],[hours,label.dataset.hour],[mins,label.dataset.minute]].filter(([value])=>value>0).map(([value,unit])=>`${number.format(value)} ${unit}`).join(' ');
    }
}
setInterval(update, 1000);
document.addEventListener('visibilitychange',update);
window.addEventListener('online',()=>{if(home)refreshHome();update();});
document.addEventListener('click',event=>{if(event.target.closest('[data-card-size]'))update();});
update();
