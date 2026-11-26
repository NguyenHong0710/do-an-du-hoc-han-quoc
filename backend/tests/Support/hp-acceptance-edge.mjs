// Synthetic Apache fixture only: no application bootstrap, database, tunnel or provider calls.
import { spawn, spawnSync } from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import net from 'node:net'
import http from 'node:http'
import crypto from 'node:crypto'
import assert from 'node:assert/strict'
const root=path.resolve(import.meta.dirname,'../../..')
const audit=path.join(root,'audits/hp-live-evening-20261102','edge-'+Date.now())
for(const d of ['front','back']) fs.mkdirSync(path.join(audit,d),{recursive:true})
fs.writeFileSync(path.join(audit,'front/index.html'),'<title>HP fake admin</title>HP-SYNTHETIC-LOCAL-ADMIN')
fs.writeFileSync(path.join(audit,'back/index.php'),fs.readFileSync(path.join(import.meta.dirname,'hp-apache-fixture.php'),'utf8').replace('{{ROOT}}',root.replaceAll('\\','/')))
const freePort=()=>new Promise((resolve,reject)=>{const s=net.createServer();s.on('error',reject);s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>resolve(p))})})
const ports=[]
while(ports.length<3){const p=await freePort();if(!ports.includes(p))ports.push(p)}
const [front,back,edge]=ports
const run=(exe,args,expected=0)=>{const r=spawnSync(exe,args,{cwd:root,encoding:'utf8',windowsHide:true});assert.equal(r.status,expected,r.stdout+r.stderr+String(r.error??''));return r}
const runtime=path.join(audit,'runtime')
const prepare=['-NoProfile','-File',path.join(root,'deploy/windows/Prepare-HpAcceptance.ps1'),'-PublicHostName','hp.example.invalid','-FrontendDist',path.join(audit,'front'),'-BackendPublic',path.join(audit,'back'),'-OutputDirectory',runtime,'-FrontendPort',String(front),'-BackendPort',String(back),'-WebhookPort',String(edge)]
run('powershell.exe',prepare)
run('powershell.exe',prepare,1) // Existing outputs must never be overwritten.
const httpd='C:/xampp/apache/bin/httpd.exe',conf=path.join(runtime,'httpd-hp.conf')
const syntax=run(httpd,['-f',conf,'-t']);fs.writeFileSync(path.join(audit,'syntax.txt'),syntax.stdout+syntax.stderr)
const server=spawn(httpd,['-f',conf,'-X'],{cwd:root,windowsHide:true,stdio:['ignore','pipe','pipe']})
let output='';server.stdout.on('data',d=>output+=d);server.stderr.on('data',d=>output+=d)
const request=(url,o={})=>new Promise((resolve,reject)=>{
 const r=http.request({hostname:'127.0.0.1',port:o.port??edge,path:url,method:o.method??'GET',timeout:3000,headers:{Host:'hp.example.invalid','X-Forwarded-Proto':'https',...o.headers}},res=>{
 let body='';res.on('data',d=>body+=d);res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body}))})
 r.on('error',reject);r.on('timeout',()=>r.destroy(new Error('timeout')));r.end(o.body)
})
const checks=[]
async function check(name,fn){await fn();checks.push({name,result:'PASS'})}
try {
 let ready=false
 for(let i=0;i<50;i++){if(server.exitCode!==null)throw new Error(output);try{if((await request('/healthz')).status===200){ready=true;break}}catch{}await new Promise(r=>setTimeout(r,100))}
 assert.ok(ready,output)
 await check('new renderer refuses overwrite; isolated Apache syntax/health',async()=>{
  const h=await request('/healthz');assert.match(h.body,/HP origin ready/);assert.equal(h.headers['cache-control'],'no-store')
  assert.equal((await request('/healthz',{method:'POST'})).status,405)
 })
 await check('public ingress blocks admin, every other API and XAMPP/secret paths',async()=>{
  for(const p of ['/','/admin/cong-no','/api/login','/api/thanh-toan/nghiem-thu','/api/webhooks/sepay/','/api/webhooks/sepay/extra','/api/webhooks/sepay?x=1','/index.php','/phpmyadmin/','/dashboard/','/.env','/%2eenv','/.git/config','/backup.sql','/healthz/../api/login','/api%2flogin']){
   const r=await request(p);assert.ok([400,403,404].includes(r.status),p+': '+r.status);assert.ok(!r.body.includes('HP-SYNTHETIC-LOCAL-ADMIN'))
  }
 })
 await check('exact hostname and HTTPS forwarded scheme required',async()=>{
  for(const headers of [{Host:'attacker.invalid'},{Host:'localhost:'+edge},{'X-Forwarded-Proto':'http'},{'X-Forwarded-Proto':''},{'X-Forwarded-Proto':'http, https'}]){
   assert.equal((await request('/healthz',{headers})).status,403)
  }
 })
 await check('HMAC bytes survive new ingress; untrusted forwarded fields stripped',async()=>{
  const body='{\n "fixture":"Dữ liệu giả", "amount":"5000"\n}\n',ts=String(Math.floor(Date.now()/1000))
  const sig=crypto.createHmac('sha256','synthetic-offline-secret').update(ts+'.'+body).digest('hex')
  const r=await request('/api/webhooks/sepay',{method:'POST',body,headers:{
   'Content-Type':'application/json','Content-Length':Buffer.byteLength(body),'X-SePay-Timestamp':ts,'X-SePay-Signature':sig,
   Authorization:'Bearer synthetic-only',Forwarded:'host=attacker.invalid;proto=http','X-Forwarded-Host':'attacker.invalid','X-Forwarded-For':'198.51.100.7','X-Forwarded-Port':'80'}})
  assert.equal(r.status,200,r.body);const b=JSON.parse(r.body)
  assert.equal(b.hmac_valid,true);assert.equal(b.authorization_preserved,true);assert.equal(b.secure,true);assert.equal(b.port,443)
  assert.equal(b.host,'hp.example.invalid');assert.equal(b.ip,'127.0.0.1');assert.equal(b.forwarded,null);assert.equal(b.forwarded_host,null)
  assert.equal(b.raw_hash,crypto.createHash('sha256').update(body).digest('hex'));assert.equal(b.uri,'/api/webhooks/sepay')
  assert.equal(r.headers['cache-control'],'no-store');assert.equal(r.headers['x-powered-by'],undefined)
 })
 await check('webhook POST only, rejects oversized body',async()=>{
  for(const method of ['GET','HEAD','OPTIONS','PUT']) assert.equal((await request('/api/webhooks/sepay',{method})).status,405)
  const body='x'.repeat(65537);assert.equal((await request('/api/webhooks/sepay',{method:'POST',body,headers:{'Content-Length':body.length}})).status,413)
 })
 await check('local admin works with same-origin API; public hostname rejected locally',async()=>{
  const headers={Host:'127.0.0.1:'+front}
  assert.match((await request('/admin/cong-no',{port:front,headers})).body,/HP-SYNTHETIC-LOCAL-ADMIN/)
  const r=await request('/api/admin-fixture',{port:front,headers});assert.equal(r.status,200,r.body);assert.equal(JSON.parse(r.body).host,'127.0.0.1');assert.equal(JSON.parse(r.body).secure,false);assert.equal(JSON.parse(r.body).port,front)
  assert.equal((await request('/',{port:front})).status,403)
  const redirect=await request('/api',{port:front,headers});assert.equal(redirect.status,308);assert.equal(redirect.headers.location,'http://127.0.0.1:'+front+'/api/')
 })
 await check('all three listeners bind only loopback',async()=>{
  const listeners=JSON.parse(run('powershell.exe',['-NoProfile','-Command','Get-NetTCPConnection -State Listen -LocalPort '+ports.join(',')+' | Select-Object LocalAddress,LocalPort | ConvertTo-Json']).stdout)
  assert.equal(listeners.length,3);assert.ok(listeners.every(x=>x.LocalAddress==='127.0.0.1'))
 })
 const result={checks,ports,primary_database_accessed:false,public_tunnel_opened:false,real_provider_requests:0,fixture_only:true}
 fs.writeFileSync(path.join(audit,'result.json'),JSON.stringify(result,null,2));console.log(JSON.stringify({audit,...result},null,2))
} catch(e){fs.writeFileSync(path.join(audit,'failure.txt'),String(e.stack)+'\n'+output);throw e}
finally{
 if(server.exitCode===null)spawnSync('taskkill.exe',['/PID',String(server.pid),'/T','/F'],{windowsHide:true,stdio:'ignore'})
 fs.writeFileSync(path.join(audit,'process-output.txt'),output)
}
