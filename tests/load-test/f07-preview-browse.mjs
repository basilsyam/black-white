import {writeFileSync} from 'node:fs';
import {performance} from 'node:perf_hooks';
const origin='http://127.0.0.1:8002';
const guard=await fetch(origin+'/__demo-health');
if(!guard.ok || !(await guard.json()).isolated_preview)throw Error('Isolated preview guard failed');
const results=[];
for(const clients of [1,5,10,20,40]){
    const samples=[];const start=performance.now();
    await Promise.all(Array.from({length:clients},async(_,client)=>{
        for(let round=0;round<3;round++){
            const path=['/?lang=en','/catalog/offers?lang=en','/catalog/offers?brands[]=1&sort=price_asc&lang=en'][(client+round)%3];
            const begin=performance.now();
            try{const response=await fetch(origin+path,{signal:AbortSignal.timeout(12000),headers:{'X-Catalog-Partial':round===2?'1':'0'}});const bytes=(await response.arrayBuffer()).byteLength;samples.push({status:response.status,ms:performance.now()-begin,bytes});}
            catch(error){samples.push({status:'transport_error',ms:performance.now()-begin,error:error.name});}
            await new Promise(resolve=>setTimeout(resolve,200));
        }
    }));
    const elapsed=(performance.now()-start)/1000;const times=samples.map(row=>row.ms).sort((a,b)=>a-b);
    const errors=samples.filter(row=>row.status!==200).length;
    const percentile=p=>Math.round(times[Math.min(times.length-1,Math.ceil(times.length*p)-1)]*100)/100;
    const row={clients,requests:samples.length,errors,rps:Math.round(samples.length/elapsed*100)/100,p50:percentile(.5),p95:percentile(.95),p99:percentile(.99),samples};
    results.push(row);console.log(JSON.stringify({...row,samples:undefined}));
    if(errors/samples.length>.05)break;
}
writeFileSync('docs/load-test-evidence/f07-preview-browse.json',JSON.stringify({environment:'Isolated SQLite preview with PHP built-in development server, 27 products; not a MariaDB or Hostinger capacity benchmark',results},null,2));
