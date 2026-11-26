import { spawn, spawnSync } from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import net from 'node:net'
import http from 'node:http'
import crypto from 'node:crypto'
import assert from 'node:assert/strict'
const root = path.resolve(import.meta.dirname, '../../..')
const audit = path.join(root, 'audits/hp-offline-20261102', 'apache-' + Date.now())
fs.mkdirSync(path.join(audit, 'front'), { recursive: true })
fs.mkdirSync(path.join(audit, 'back'), { recursive: true })
fs.writeFileSync(path.join(audit, 'front/index.html'), '<!doctype html><title>HP fixture</title>HP-SYNTHETIC-SPA')
fs.writeFileSync(path.join(audit, 'front/.env'), 'SYNTHETIC-MUST-NOT-BE-SERVED')
fs.writeFileSync(path.join(audit, 'back/.env'), 'SYNTHETIC-MUST-NOT-BE-SERVED')
const php=fs.readFileSync(path.join(import.meta.dirname,'hp-apache-fixture.php'),'utf8').replace('{{ROOT}}',root.replaceAll('\\','/'))
fs.writeFileSync(path.join(audit, 'back/index.php'), php)
const freePort = () => new Promise((resolve, reject) => {
  const s = net.createServer()
  s.on('error', reject); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => resolve(p)) })
})
const frontPort = await freePort()
let backPort = await freePort()
while (backPort === frontPort) backPort = await freePort()
function run(exe, args, expected=0) {
  const r = spawnSync(exe, args, { encoding:'utf8', windowsHide:true, cwd:root })
  assert.equal(r.status, expected, (r.stdout || '') + (r.stderr || '') + (r.error || ''))
  return r
}
const config = path.join(audit, 'runtime')
run('powershell.exe', ['-NoProfile','-File',path.join(root,'deploy/windows/Prepare-HpWindows.ps1'),
 '-PublicHostName','hp.example.invalid','-FrontendDist',path.join(audit,'front'),
 '-BackendPublic',path.join(audit,'back'),'-OutputDirectory',config,
 '-FrontendPort',String(frontPort),'-BackendPort',String(backPort)])
const httpd = 'C:/xampp/apache/bin/httpd.exe'
const conf = path.join(config,'httpd-hp.conf')
const syntax = run(httpd, ['-f',conf,'-t'])
fs.writeFileSync(path.join(audit,'syntax.txt'), syntax.stdout+syntax.stderr)
const server = spawn(httpd,['-f',conf,'-X'],{windowsHide:true,stdio:['ignore','pipe','pipe'],cwd:root})
let errors=''
server.stdout.on('data',d=>errors+=d); server.stderr.on('data',d=>errors+=d)
function request(url, options={}) {
 return new Promise((resolve,reject)=>{
  const r=http.request({hostname:'127.0.0.1',port:frontPort,path:url,method:options.method || 'GET',
    headers:{Host:'hp.example.invalid',...options.headers},timeout:3000}, res=>{
     let data='';res.on('data',d=>data+=d);res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body:data}))
  })
  r.on('error',reject);r.on('timeout',()=>r.destroy(new Error('timeout')))
  r.end(options.body)
 })
}
const checks=[]
async function check(name, fn) { await fn(); checks.push({name,result:'PASS'}) }
try {
 let ready=false
 for(let i=0;i<50;i++) {
  if(server.exitCode!==null) throw new Error('Dedicated Apache exited: '+errors)
  try { const r=await request('/healthz'); if(r.status===200 && r.body.includes('HP origin ready')) {ready=true;break} } catch {}
  await new Promise(r=>setTimeout(r,100))
 }
 assert.ok(ready,'Dedicated Apache health failed: '+errors)
 await check('static SPA and health without Laravel/DB',async()=>{
  const r=await request('/admin/ho-so');assert.equal(r.status,200);assert.match(r.body,/HP-SYNTHETIC-SPA/)
 })
 await check('public Host and HTTPS API redirect',async()=>{ for(const host of ['attacker.invalid','hpXexampleXinvalid']) assert.equal((await request('/',{headers:{Host:host}})).status,403); const r=await request('/api'); assert.equal(r.status,308); assert.equal(r.headers.location,'https://hp.example.invalid/api/'); })
 await check('XAMPP, secret, backup and VCS paths denied',async()=>{
  for(const p of ['/phpmyadmin/','/dashboard/','/webalizer/','/xampp/','/server-status','/.env','/%2eenv','/.git/config','/backup.sql','/api/.env','/api/phpmyadmin/','/api/backup.sql','/phpinfo.php']) {
   const r=await request(p); assert.ok([403,404].includes(r.status),p+': '+r.status);assert.ok(!r.body.includes('SYNTHETIC-MUST'))
  }
 })
 await check('raw body, HMAC and authorization preserved; trusted scheme only',async()=>{
  const body='{\n  "fixture": "Dữ liệu giả", "amount": "100000"\n}\n'
  const ts='1793577600'
  const sig=crypto.createHmac('sha256','synthetic-offline-secret').update(ts+'.'+body).digest('hex')
  const r=await request('/api/webhooks/sepay',{method:'POST',body,headers:{
   'Content-Type':'application/json','Content-Length':Buffer.byteLength(body),'X-SePay-Timestamp':ts,'X-SePay-Signature':sig,
   Authorization:'Bearer synthetic-only','X-Forwarded-Proto':'http','X-Forwarded-Port':'80','X-Forwarded-Host':'attacker.invalid',
   'X-Forwarded-For':'198.51.100.7',Forwarded:'proto=http;host=attacker.invalid'
  }})
  assert.equal(r.status,200,r.body);const b=JSON.parse(r.body)
  assert.equal(b.fixture,true);assert.equal(b.secure,true);assert.equal(b.port,443);assert.equal(b.host,'hp.example.invalid')
  assert.equal(b.ip,'127.0.0.1');assert.equal(b.forwarded,null);assert.equal(b.forwarded_host,null)
  assert.equal(b.raw_hash,crypto.createHash('sha256').update(body).digest('hex'));assert.equal(b.hmac_valid,true)
  assert.equal(b.authorization_preserved,true);assert.equal(b.uri,'/api/webhooks/sepay')
  assert.equal(r.headers['x-powered-by'],undefined);assert.equal(r.headers['cache-control'],'no-store')
  assert.equal(b.display_errors,'');assert.equal(b.expose_php,'')
 })
 await check('webhook POST only and 64 KiB limit',async()=>{
  assert.equal((await request('/api/webhooks/sepay')).status,405)
  const body='x'.repeat(65537)
  const r=await request('/api/webhooks/sepay',{method:'POST',body,headers:{'Content-Length':body.length}})
  assert.equal(r.status,413)
 })
 const listeners=run('powershell.exe',['-NoProfile','-Command',
  'Get-NetTCPConnection -State Listen -LocalPort '+frontPort+','+backPort+' | Select-Object LocalAddress,LocalPort | ConvertTo-Json'])
 const addresses=JSON.parse(listeners.stdout)
 assert.ok(addresses.length===2 && addresses.every(x=>x.LocalAddress==='127.0.0.1'))
 checks.push({name:'both isolated listeners loopback only',result:'PASS'})
 const report={checks,primary_db_accessed:false,public_tunnel_opened:false,fixture_only:true,ports:[frontPort,backPort]}
 fs.writeFileSync(path.join(audit,'result.json'),JSON.stringify(report,null,2))
 console.log(JSON.stringify({audit,...report},null,2))
} catch(e) {
 fs.writeFileSync(path.join(audit,'failure.txt'),String(e.stack)+'\n'+errors)
 throw e
} finally {
 if(server.exitCode===null) spawnSync('taskkill.exe',['/PID',String(server.pid),'/T','/F'],{windowsHide:true,stdio:'ignore'})
 fs.writeFileSync(path.join(audit,'process-output.txt'),errors)
}
