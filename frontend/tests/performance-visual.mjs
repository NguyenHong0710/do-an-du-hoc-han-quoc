import fs from 'node:fs/promises'
import path from 'node:path'
import { spawn } from 'node:child_process'
import { createHash } from 'node:crypto'
import { preview } from 'vite'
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

const only=process.env.HP_VISUAL_ONLY?.split(',');
const server=await preview({root,configFile:false,logLevel:'error',plugins:[{name:'visual-readonly',configurePreviewServer:s=>{s.middlewares.use(bridge)}}],build:{outDir:path.join(out,phase+'-production-dist')},preview:{host:'127.0.0.1',port:0}})
const origin='http://127.0.0.1:'+server.httpServer.address().port,browser=await chromium.launch({headless:true,channel:'msedge'}),results=only?JSON.parse(await fs.readFile(path.join(out,phase+'-visual.json'),'utf8')).filter(r=>!only.includes(r.name+':'+r.width)):[]
try {
 for(const [name,role,url] of [['home','PUBLIC','/'],['finance','ADMIN','/admin/ho-so/'+meta.dossier+'#hop-dong-thanh-toan'],['debt','ADMIN','/admin/cong-no'],['student','STUDENT','/hoc-sinh/ho-so/'+meta.dossier+'/tien-do']]) {
  for(const width of [1366,390]) {
   if(only&&!only.includes(name+':'+width))continue
   const context=await browser.newContext({viewport:{width,height:950}}),page=await context.newPage(),errors=[]
   page.on('pageerror',e=>errors.push(e.message))
   if(role!=='PUBLIC')await page.addInitScript(r=>sessionStorage.setItem('hp_token','perf-'+r),role)
   await page.goto(origin+url);await page.waitForLoadState('networkidle');await page.evaluate(()=>document.fonts.ready)
   const apiErrors=records.filter(r=>r.error||r.status>=400).map(({url,status,error})=>({url,status,error})); if(apiErrors.length)throw Error(JSON.stringify(apiErrors));
   await page.locator('main').first().waitFor({state:'visible'});
   const layout=await page.evaluate(()=>[...document.querySelectorAll('main,main h1,main h2,main section,.hp-contract-workspace,.hp-debt-metrics,.hp-payment-stage,.dossier-header,.dossier-tabs,header,footer')].filter(el=>el.getBoundingClientRect().height>0).map(el=>{const b=el.getBoundingClientRect(),s=getComputedStyle(el);return {tag:el.tagName,class:el.className,x:b.x,y:b.y,w:b.width,h:b.height,color:s.color,background:s.backgroundColor,font:s.fontSize,display:s.display}}))
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)
   await page.screenshot({path:path.join(out,phase+'-'+name+'-'+width+'.png'),fullPage:true})
   results.push({name,width,overflow,errors,layout});await context.close()
  }
 }
 await fs.writeFile(path.join(out,phase+'-visual.json'),JSON.stringify(results,null,2));console.log(JSON.stringify(results.map(({layout:_layout,...r})=>r)))
} finally {await browser.close();await new Promise(resolve=>server.httpServer.close(resolve))}
