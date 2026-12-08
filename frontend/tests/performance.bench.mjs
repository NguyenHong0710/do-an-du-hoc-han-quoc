import fs from 'node:fs/promises'
import path from 'node:path'
import { spawn } from 'node:child_process'
import { createHash } from 'node:crypto'
import { createServer, build, preview } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'
const root=process.cwd(),out=path.resolve(root,'../work/performance-20261204'),phase=process.argv[2]||'before'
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
const d=meta.dossier,targets=[
 ['Trang chủ','PUBLIC','/'],['Giới thiệu','PUBLIC','/gioi-thieu'],['Trường học','PUBLIC','/truong-hoc'],['Chi tiết trường','PUBLIC',`/truong-hoc/${meta.school}`],['Dịch vụ','PUBLIC','/dich-vu'],['Tin tức','PUBLIC','/tin-tuc'],
 ['Admin Tổng quan','ADMIN','/admin'],['Admin Học viên','ADMIN','/admin/hoc-sinh'],['Admin Nhân viên','ADMIN','/admin/nhan-vien'],['Admin Hồ sơ','ADMIN','/admin/ho-so'],['Admin Chi tiết hồ sơ','ADMIN',`/admin/ho-so/${d}`],['Admin Giấy tờ','ADMIN',`/admin/ho-so/${d}#giay-to-ho-so`],['Admin Hợp đồng và thanh toán','ADMIN',`/admin/ho-so/${d}#hop-dong-thanh-toan`],['Admin Công nợ','ADMIN','/admin/cong-no'],
 ['Staff Tổng quan / phân công','STAFF','/staff'],['Staff Hồ sơ học viên','STAFF',`/staff/ho-so/${d}/hoc-sinh`],['Staff Giấy tờ','STAFF',`/staff/ho-so/${d}/giay-to`],['Staff Tiến độ','STAFF',`/staff/ho-so/${d}/tien-do`],
 ['Student Không gian / hồ sơ','STUDENT','/hoc-sinh'],['Student Giấy tờ','STUDENT',`/hoc-sinh/ho-so/${d}/giay-to`],['Student Tiến độ','STUDENT',`/hoc-sinh/ho-so/${d}/tien-do`],['Student Hợp đồng và thanh toán','STUDENT',`/hoc-sinh/ho-so/${d}/tien-do#hop-dong-thanh-toan`],
 ['Thông báo','ADMIN','/admin/thong-bao'],['Hội thoại tư vấn','ADMIN','/admin/hoi-thoai'],['Yêu cầu tư vấn','STAFF','/staff/yeu-cau-tu-van']]
const only=process.env.HP_PERF_ONLY, onlyMode=process.env.HP_PERF_MODE
const overrides = new Map()
if (phase === 'before') for (const file of ['main.jsx','routes/AppRoutes.jsx','api/client.js','components/DocumentNotifications.jsx','pages/admin/CongNoThanhToan.jsx','pages/admin/DebtPresentation.jsx','pages/contracts/ThanhToanPanel.jsx']) {
 overrides.set(path.resolve(root,'src',file).replaceAll('\\','/'),await fs.readFile(path.join(out,'source-before/frontend/src',file),'utf8'))
}
const originalSources={name:'saved-baseline-sources',enforce:'pre',load(id){return overrides.get(id.split('?')[0].replaceAll('\\','/'))??null}}

const previous=(only||onlyMode)?JSON.parse(await fs.readFile(path.join(out,phase+'.json'),'utf8')).results:[]
const plugin={name:'readonly-perf',configureServer:s=>{s.middlewares.use(bridge)},configurePreviewServer:s=>{s.middlewares.use(bridge)}},results=previous.filter(r=>!((!only||r.name===only)&&(!onlyMode||r.mode===onlyMode))),browser=await chromium.launch({headless:true,channel:'msedge'})
const delay=ms=>new Promise(r=>setTimeout(r,ms))
try{for(const mode of ['development','production']){
 if(onlyMode&&mode!==onlyMode)continue
 process.env.NODE_ENV=mode==='production'?'production':'development'
 const dist=path.join(out,phase+'-production-dist')
 if(mode==='production')await build({root,configFile:false,logLevel:'error',plugins:[originalSources,react()],define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},build:{outDir:dist,emptyOutDir:false,manifest:true}})
 const server=mode==='development'?await createServer({root,configFile:false,logLevel:'error',cacheDir:path.join(out,phase+'-vite'),plugins:[plugin,originalSources,react()],define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},server:{host:'127.0.0.1',port:0,hmr:false}}):await preview({root,configFile:false,logLevel:'error',plugins:[plugin],build:{outDir:dist},preview:{host:'127.0.0.1',port:0}})
 if(mode==='development')await server.listen()
 const origin='http://127.0.0.1:'+server.httpServer.address().port
 try{for(const [name,role,url]of targets){
  if(only&&name!==only)continue
  const context=await browser.newContext({viewport:{width:1366,height:950}}),page=await context.newPage(),errors=[]
  if(role!=='PUBLIC')await page.addInitScript(role=>sessionStorage.setItem('hp_token','perf-'+role),role)
  page.on('pageerror',e=>errors.push(e.message));const cdp=await context.newCDPSession(page);await cdp.send('Network.enable')
  let bytes=0,requests=0,apiRequests=0,failed=0,inFlight=new Set(),last=0,loaded=null
  cdp.on('Network.loadingFinished',e=>bytes+=e.encodedDataLength)
  page.on('request',r=>{requests++;inFlight.add(r);last=performance.now();if(new URL(r.url()).pathname.startsWith('/api/'))apiRequests++})
  page.on('requestfinished',r=>{inFlight.delete(r);last=performance.now()});page.on('requestfailed',r=>{inFlight.delete(r);failed++;last=performance.now()});page.on('load',()=>loaded=performance.now())
  async function settled(){const at=performance.now();while(performance.now()-at<20000){if(performance.now()-at>500&&inFlight.size===0&&performance.now()-last>400)break;await delay(60)}await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))))}
  for(const visit of ['first','reload','internal']){
   if(visit==='internal'){await page.evaluate(p=>{history.pushState({},'',p);dispatchEvent(new PopStateEvent('popstate'))},role==='ADMIN'?'/admin/__perf-empty':'/__perf-empty');await settled()}
   bytes=0;requests=0;apiRequests=0;failed=0;loaded=null;last=performance.now();const start=performance.now(),recordStart=records.length
   if(visit==='first')await page.goto(origin+url,{waitUntil:'domcontentloaded'})
   else if(visit==='reload')await page.reload({waitUntil:'domcontentloaded'})
   else await page.evaluate(p=>{history.pushState({},'',p);dispatchEvent(new PopStateEvent('popstate'))},url)
   await settled();const apis=records.slice(recordStart);while(apis.some(a=>!a.hash&&!a.error))await delay(40)
   const row={name,role,url,mode,node_env:process.env.NODE_ENV,visit,ready_ms:Math.round(performance.now()-start-400),load_ms:loaded?Math.round(loaded-start):null,bytes,requests,api_requests:apiRequests,api_completed:apis.length,sql_count:apis.reduce((n,a)=>n+(a.sql_count||0),0),sql_ms:apis.reduce((n,a)=>n+(a.sql_ms||0),0),api_bytes:apis.reduce((n,a)=>n+(a.bytes||0),0),api_max_ms:Math.max(0,...apis.map(a=>a.ms||0)),api_wall_max_ms:Math.max(0,...apis.map(a=>a.wall_ms||0)),failed_requests:failed,errors:[...errors],pending_requests:[...inFlight].map(r=>new URL(r.url()).pathname),api_errors:apis.filter(a=>a.status>=400||a.error).map(a=>({url:a.url,status:a.status,error:a.error})),apis}
   results.push(row);await fs.writeFile(path.join(out,phase+'.json'),JSON.stringify({phase,meta:{...meta,tables:undefined,users:undefined},results,writeAttempts},null,2));console.log(JSON.stringify({mode,name,visit,ms:row.ready_ms,requests,api:apiRequests,sql:row.sql_count,errors:row.api_errors}))
  }
  await context.close()
 }}finally{if(mode==='development')await server.close();else await new Promise(r=>server.httpServer.close(r))}
}}finally{await browser.close()}
