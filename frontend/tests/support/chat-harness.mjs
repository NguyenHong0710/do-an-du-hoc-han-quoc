import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import assert from 'node:assert/strict'
export async function chatHarness() {
  const php=spawn('C:/xampp/php/php.exe',['tests/Support/hp-chat-browser.php'],{cwd:fileURLToPath(new URL('../../../backend/',import.meta.url)),env:{...process.env,APP_ENV:'testing'},windowsHide:true,stdio:['pipe','pipe','pipe']})
  const pending=[], reader=createInterface({input:php.stdout});let stderr=''
  php.stderr.on('data',chunk=>{stderr+=chunk})
  const ready=new Promise((resolve,reject)=>pending.push({resolve,reject}))
  reader.on('line',line=>{const next=pending.shift();try{next?.resolve(JSON.parse(line))}catch{next?.reject(new Error('Invalid bridge output: '+line))}})
  php.on('error',error=>{for(const p of pending.splice(0))p.reject(error)})
  php.on('exit',code=>{for(const p of pending.splice(0))p.reject(new Error('Bridge exited '+code+': '+stderr))})
  const rpc=input=>new Promise((resolve,reject)=>{pending.push({resolve,reject});php.stdin.write(JSON.stringify(input)+'\n')})
  assert.equal((await ready).database,'sqlite::memory:')
  const server=await createServer({root:fileURLToPath(new URL('../../',import.meta.url)),configFile:false,cacheDir:'node_modules/.vite-chat-test',plugins:[react(),{name:'isolated-chat',configureServer(vite){vite.middlewares.use(async(req,res,next)=>{
    if(!req.url.startsWith('/api/'))return next()
    try {
      if(/^\/api\/(?:chat(?:\/|$)|public\/ai\/|login$|logout$|me$)/.test(req.url)) {
        const chunks=[];for await(const chunk of req)chunks.push(chunk)
        const result=await rpc({method:req.method,url:req.url,body:Buffer.concat(chunks).toString(),authorization:req.headers.authorization})
        res.statusCode=result.status;res.setHeader('Content-Type','application/json');return res.end(result.body)
      }
      // Public website data is read-only; never send test tokens to the real application.
      if(req.method==='GET'&&req.url.startsWith('/api/public/')){
        const r=await fetch('http://127.0.0.1:8000'+req.url,{headers:{Accept:'application/json'}})
        res.statusCode=r.status;res.setHeader('Content-Type','application/json');return res.end(await r.text())
      }
      if(req.url.startsWith('/api/thong-bao')){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({success:true,data:{items:[],unread_count:0,pagination:{last_page:1,current_page:1}}}))}
      res.statusCode=501;res.end('Outside isolated chat test scope')
    } catch(error){next(error)}
  })}}],define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},server:{host:'127.0.0.1',port:0,hmr:false}})
  await server.listen();const origin='http://127.0.0.1:'+server.httpServer.address().port
  return {origin, seedHistory: count => rpc({seed_history:count}), async api(method,path,data,token){const r=await fetch(origin+'/api'+path,{method,headers:{Accept:'application/json','Content-Type':'application/json',...(token?{Authorization:'Bearer '+token}:{})},body:data===undefined?undefined:JSON.stringify(data)});return {status:r.status,data:await r.json()}},async close(){await server.close();const done=new Promise(resolve=>php.once('close',resolve));php.stdin.end();if(php.exitCode===null)await done;reader.close()}}
}