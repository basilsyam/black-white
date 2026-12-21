import { readFileSync, writeFileSync } from 'node:fs';
import { performance } from 'node:perf_hooks';
import { randomUUID } from 'node:crypto';
const [origin, fixtureFile, resultsFile, mode = 'browse'] = process.argv.slice(2);
if (origin !== 'http://127.0.0.1:33318') throw Error('Use the guarded loopback load-test origin');
const fixture = JSON.parse(readFileSync(fixtureFile));
const sleep = ms => new Promise(r => setTimeout(r,ms));
let next=0;
const outcomes = [];
const issue = [];
function agent() {
    const id = ++next;
    return { ip: '198.'+(18+Math.floor(id/65536))+'.'+Math.floor(id/256)%256+'.'+id%256, cookies: new Map(), csrf: null };
}
function summary(entries) {
    const metric=(field,p)=>{const values=entries.map(e=>e[field]).filter(Number.isFinite).sort((a,b)=>a-b);return values.length?Math.round(values[Math.max(0,Math.ceil(values.length*p)-1)]*100)/100:null;};
    const status={}; for(const e of entries) status[e.status]=(status[e.status]||0)+1;
    const successful = entries.filter(e => Number.isInteger(e.status) && e.status >= 200 && e.status < 300).length;
    const rateLimited = entries.filter(e => e.status === 429).length;
    const transportErrors = entries.filter(e => e.status === 'transport_error').length;
    const applicationErrors = entries.filter(e => Number.isInteger(e.status) && e.status >= 400 && e.status !== 429).length;
    return {
        n: entries.length,
        status,
        successful,
        rateLimited,
        transportErrors,
        applicationErrors,
        p50: metric('ms', .5),
        p95: metric('ms', .95),
        p99: metric('ms', .99),
        appP95: metric('app', .95),
        sqlP95: metric('sql', .95),
        queriesP50: metric('queries', .5),
    };
}
async function req(user,path,name,entries,body) {
    const t=performance.now();
    try {
        const response=await fetch(origin+path,{
            method:body?'POST':'GET',headers:{Accept:body||name==='search'?'application/json':'text/html',
                ...(user?{'X-Bench-IP':user.ip,Cookie:[...user.cookies].map(([k,v])=>k+'='+v).join('; ')}:{}),
                ...(body?{'Content-Type':'application/json','X-CSRF-TOKEN':user.csrf}:{}),
            },body:body?JSON.stringify(body):undefined,signal:AbortSignal.timeout(12000),redirect:'manual'});
        for(const c of response.headers.getSetCookie()) {
            const pair=c.split(';')[0], at=pair.indexOf('=');
            if(user&&at>0) user.cookies.set(pair.slice(0,at),pair.slice(at+1));
        }
        const timing=Object.fromEntries([...((response.headers.get('Server-Timing')||'').matchAll(/(\w+);dur=([\d.]+)/g))].map(x=>[x[1],Number(x[2])]));
        const result=await response.text();
        if(entries) {
            entries.push({name,status:response.status,ms:performance.now()-t,...timing});
            if(response.status>=400&&issue.length<12) issue.push({name,status:response.status,body:result.slice(0,240)});
        }
        return {status:response.status, body:result};
    } catch(e) { if(entries) entries.push({name,status:'transport_error',ms:performance.now()-t}); if(issue.length<12) issue.push({name,error:String(e)+': '+String(e.cause)}); return {status:0,body:''}; }
}
async function browse(count, secs) {
    const entries = [];
    const t=performance.now(), stop=t+secs*1000;
    await Promise.all(Array.from({length:count},async (_,i)=>{
        const user=agent();let turn=i;
        while(performance.now()<stop) {
            const pick=turn++%10, at=(i*17+turn)%fixture.products.length;
            if(pick<5) await req(user,'/catalog?lang=en&page='+(1+turn%12),'catalog',entries);
            else if(pick<8) await req(user,'/catalog/products/'+fixture.products[at]+'?lang=en','product',entries);
            else if(pick<9) await req(user,'/search/autocomplete?q=oud','search',entries);
            else await req(user,'/?lang=en','home',entries);
            await sleep(220);
        }
    }));
    return save('browse',count,entries,performance.now()-t);
}
async function checkout(count, burst) {
    const entries=[], users=Array.from({length:count},()=>agent());
    const t0=performance.now();
    await Promise.all(users.map(async u=>{
        const r=await req(u,'/checkout','checkout_page',entries);
        u.csrf=r.body.match(/data-csrf="([^"]+)"/)?.[1];
    }));
    const t=performance.now();
    for(let round=0;round<burst;round++){
        await Promise.all(users.map(async (u,i)=>{
            if(!u.csrf)return;
            const cart={lines:[{variant_id:fixture.variants[i%fixture.variants.length],quantity:1}],codes:[],delivery_region_id:'west_bank'};
            const quote=await req(u,'/cart/quote','quote',entries,cart);
            if(quote.status!==200)return;
            const {fingerprint}=JSON.parse(quote.body);
            const payload={cart:JSON.stringify(cart),delivery_region_id:'west_bank',
                full_name:'Synthetic load test',country_calling_code:'+970',phone:'599000123',
                governorate:'Ramallah',street:'Bench street',building_identifier:'1',
                quote_fingerprint:fingerprint,idempotency_key:randomUUID()};
            await req(u,'/checkout','submit',entries,payload);
        }));
    }
    return save('checkout',count,entries,performance.now()-t,{setupMs:Math.round(t-t0), rounds:burst});
}
async function mixed(count, secs) {
    const entries = [];
    const users = Array.from({length: count}, () => agent());
    const setupStart = performance.now();
    await Promise.all(users.map(async user => {
        const response = await req(user, '/checkout', 'checkout_page', entries);
        user.csrf = response.body.match(/data-csrf="([^"]+)"/)?.[1];
    }));
    const setupMs = Math.round(performance.now() - setupStart);
    entries.length = 0;

    const start = performance.now();
    const stop = start + secs * 1000;
    await Promise.all(users.map(async (user, index) => {
        let turn = index;
        while (performance.now() < stop) {
            const pick = turn++ % 20;
            const at = (index * 17 + turn) % fixture.products.length;
            if (pick < 8) {
                await req(user, '/catalog?lang=en&page=' + (1 + turn % 12), 'catalog', entries);
            } else if (pick < 11) {
                await req(user, '/catalog/products/' + fixture.products[at] + '?lang=en', 'product', entries);
            } else if (pick < 13) {
                await req(user, '/search/autocomplete?q=oud', 'search', entries);
            } else if (pick === 13) {
                await req(user, '/?lang=en', 'home', entries);
            } else if (pick === 14) {
                await req(user, '/cart', 'cart_page', entries);
            } else if (pick === 15) {
                const cart = {
                    lines: [{variant_id: fixture.variants[(index + turn) % fixture.variants.length], quantity: 1}],
                    codes: [],
                    delivery_region_id: 'west_bank',
                };
                await req(user, '/cart/quote', 'quote', entries, cart);
            } else if (user.csrf) {
                const cart = {
                    lines: [{variant_id: fixture.variants[(index + turn) % fixture.variants.length], quantity: 1}],
                    codes: [],
                    delivery_region_id: 'west_bank',
                };
                const quote = await req(user, '/cart/quote', 'quote', entries, cart);
                if (quote.status === 200) {
                    const fingerprint = JSON.parse(quote.body).fingerprint;
                    await req(user, '/checkout', 'submit', entries, {
                        cart: JSON.stringify(cart),
                        delivery_region_id: 'west_bank',
                        full_name: 'Synthetic mixed load',
                        country_calling_code: '+970',
                        phone: '599000123',
                        governorate: 'Ramallah',
                        street: 'Bench street',
                        building_identifier: '1',
                        quote_fingerprint: fingerprint,
                        idempotency_key: randomUUID(),
                    });
                }
            }
            await sleep(220);
        }
    }));
    return save('mixed', count, entries, performance.now() - start, {setupMs});
}
function save(kind,count,entries,elapsed,extra={}) {
    const by={}; for(const name of new Set(entries.map(e=>e.name))) by[name]=summary(entries.filter(e=>e.name===name));
    const result={kind,users:count,seconds:Math.round(elapsed)/1000,requestsPerSec:Math.round(entries.length/(elapsed/1000)*10)/10,all:summary(entries),by,...extra};
    outcomes.push(result);console.log(JSON.stringify(result));
    writeFileSync(resultsFile,JSON.stringify({outcomes,issue},null,2));return result;
}
const counters=async()=>{
    try {
        const response=await req(null,'/__bench_metrics','metrics',null);
        return response.status===200?JSON.parse(response.body):null;
    } catch {
        return null;
    }
};
let warm;
for (let attempt = 0; attempt < 8; attempt++) {
    warm = await req(agent(), '/catalog?lang=en', 'warmup', null);
    if (warm.status === 200) break;
    await sleep(1500);
}
if (warm.status !== 200) throw Error('Warm-up failed: ' + warm.status + ' ' + warm.body.slice(0, 200));
for (let i = 0; i < 3; i++) {
    const warmUser = agent();
    await req(warmUser, i % 3 === 0 ? '/?lang=en' : i % 3 === 1 ? '/catalog?lang=en' : '/catalog/products/' + fixture.products[i], 'warm', null);
}
const before = await counters();
if (mode === 'checkout') {
    for (const count of [1, 4, 8, 16, 32, 64]) {
        await checkout(count, 3);
    }
} else if (mode === 'mixed') {
    for (const count of [1, 5, 10, 20, 40]) {
        const stage = await mixed(count, 30);
        const errorRate = (stage.all.applicationErrors + stage.all.transportErrors) / stage.all.n;
        if (errorRate > 0.05) break;
    }
} else {
    for (const count of [1, 5, 10, 20, 40, 64, 96]) {
        await browse(count, 10);
    }
}
const after = await counters();
writeFileSync(resultsFile, JSON.stringify({outcomes, issue, before, after}, null, 2));
