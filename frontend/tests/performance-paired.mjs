import fs from 'node:fs/promises'
import path from 'node:path'
import { spawn } from 'node:child_process'
import { createHash } from 'node:crypto'
import { preview } from 'vite'
import { chromium } from 'playwright'
const root=process.cwd(),out=path.resolve(root,'../work/performance-20261204'),initialPhase=process.argv[2]||'before'
let phase=initialPhase
if(!['before','after'].includes(phase))throw Error('Unknown phase')
const meta=JSON.parse((await fs.readFile(path.join(out,'meta.json'),'utf8')).replace(/^\uFEFF/,'')),records=[],writeAttempts=[]
async function rpc(input){return new Promise((resolve,reject)=>{
 const child=spawn('php',[path.join(out,'read-only-api.php')],{cwd:root,windowsHide:true,env:{...process.env,HP_PERF_READONLY:'1',HP_PERF_BASELINE:phase==='before'?'1':'0'},stdio:['pipe','pipe','pipe']});let output='',error=''
 child.stdout.on('data',v=>output+=v);child.stderr.on('data',v=>error+=v);child.on('error',reject);child.on('exit',code=>{if(code)reject(Error(error.slice(0,500)));else try{resolve(JSON.parse(output.replace(/^\uFEFF/,'')))}catch{reject(Error('Invalid probe JSON '+output.slice(0,200)))}});child.stdin.end(JSON.stringify(input))
})}
function hash(body,url){try{const v=JSON.parse(body);if(url.startsWith('/api/admin/dashboard'))delete v.data.updated_at;return createHash('sha256').update(JSON.stringify(v)).digest('hex')}catch{return createHash('sha256').update(body).digest('hex')}}
function bridge(req,res,next){
 if(req.url.startsWith('/api/')){
  if(req.method!=='GET'){writeAttempts.push(req.url);res.statusCode=405;res.end('{"message":"Read-only probe"}');return}
  const role=String(req.headers.authorization||'').replace('Bearer perf-',''),a={url:req.url,role:meta.users[role]?role:'PUBLIC'};records.push(a);const start=performance.now()
  rpc({url:req.url,user:meta.users[role]||null}).then(r=>{Object.assign(a,{...r,body:undefined,hash:hash(r.body,req.url),wall_ms:performance.now()-start});res.statusCode=r.status;res.setHeader('Content-Type','application/json');res.setHeader('Cache-Control','no-store');res.end(r.body)}).catch(e=>{a.error=String(e);res.statusCode=500;res.end('{"message":"Probe failed"}')});return
 }
 if(req.url.startsWith('/storage/')){
  const storage=path.resolve(root,'../backend/storage/app/public'),target=path.resolve(storage,decodeURIComponent(req.url.split('?')[0].slice(9)))
  if(!target.startsWith(storage+path.sep)){res.statusCode=403;res.end();return}
  fs.readFile(target).then(body=>{res.setHeader('Content-Type',({png:'image/png',jpg:'image/jpeg',jpeg:'image/jpeg',webp:'image/webp',svg:'image/svg+xml'})[path.extname(target).slice(1)]||'application/octet-stream');res.setHeader('Cache-Control','public, max-age=3600');res.end(body)}).catch(()=>{res.statusCode=404;res.end()});return
 }
 next()
}


const servers={};for(const p of ['before','after'])servers[p]=await preview({root,configFile:false,logLevel:'error',plugins:[{name:'paired-readonly',configurePreviewServer:s=>{s.middlewares.use(bridge)}}],build:{outDir:path.join(out,p+'-production-dist')},preview:{host:'127.0.0.1',port:0}})
const browser=await chromium.launch({headless:true,channel:'msedge'}),results=[],delay=ms=>new Promise(r=>setTimeout(r,ms))
const targets=[['Trang chủ','PUBLIC','/'],['Giới thiệu','PUBLIC','/gioi-thieu'],['Trường học','PUBLIC','/truong-hoc'],['Chi tiết trường','PUBLIC','/truong-hoc/'+meta.school],['Dịch vụ','PUBLIC','/dich-vu'],['Tin tức','PUBLIC','/tin-tuc'],['Admin Hợp đồng và thanh toán','ADMIN','/admin/ho-so/'+meta.dossier+'#hop-dong-thanh-toan'],['Student Hợp đồng và thanh toán','STUDENT','/hoc-sinh/ho-so/'+meta.dossier+'/tien-do#hop-dong-thanh-toan'],['Admin Công nợ','ADMIN','/admin/cong-no']]
try {for(let sample=0;sample<3;sample++)for(const [name,role,url] of targets)for(const p of sample%2?['after','before']:['before','after']) {
 phase=p;const context=await browser.newContext({viewport:{width:1366,height:950}}),page=await context.newPage(),errors=[],inFlight=new Set();let last=0,apiCount=0
 page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{inFlight.add(r);last=performance.now();if(new URL(r.url()).pathname.startsWith('/api/'))apiCount++});for(const e of ['requestfinished','requestfailed'])page.on(e,r=>{inFlight.delete(r);last=performance.now()})
 if(role!=='PUBLIC')await page.addInitScript(r=>sessionStorage.setItem('hp_token','perf-'+r),role)
 const at=performance.now(),recordStart=records.length;await page.goto('http://127.0.0.1:'+servers[p].httpServer.address().port+url,{waitUntil:'domcontentloaded'});
 while(performance.now()-at<20000){if(performance.now()-at>500&&!inFlight.size&&performance.now()-last>400)break;await delay(60)}await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))))
 const apis=records.slice(recordStart),row={name,phase:p,sample,ready_ms:Math.round(performance.now()-at-400),api:apiCount,sql:apis.reduce((n,a)=>n+(a.sql_count||0),0),api_max_ms:Math.max(...apis.map(a=>a.ms||0)),wall_max_ms:Math.max(...apis.map(a=>a.wall_ms||0)),errors,api_errors:apis.filter(a=>a.error||a.status>=400).map(({url,status,error})=>({url,status,error}))};results.push(row);console.log(JSON.stringify(row));await context.close()
 await fs.writeFile(path.join(out,'paired-final.json'),JSON.stringify({results,writeAttempts},null,2))
}}finally{await browser.close();for(const s of Object.values(servers))await new Promise(r=>s.httpServer.close(r))}
