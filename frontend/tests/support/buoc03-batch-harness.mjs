import assert from 'node:assert/strict'
import {spawn} from 'node:child_process'
import {createInterface} from 'node:readline'
import {mkdtemp} from 'node:fs/promises'
import {tmpdir} from 'node:os'
import {join} from 'node:path'
import {fileURLToPath} from 'node:url'
import {createServer} from 'vite'
import react from '@vitejs/plugin-react'
export async function batchHarness({scenario='',adminPresentation=false}={}){
 const storage=await mkdtemp(join(tmpdir(),'hp-b03-batch-'))
 const root=fileURLToPath(new URL('../../',import.meta.url))
 const php=spawn(process.env.PHP_BINARY||'C:/xampp/php/php.exe',['tests/Support/buoc03-batch-browser.php'],{cwd:fileURLToPath(new URL('../../../backend/',import.meta.url)),env:{...process.env,APP_ENV:'testing',BATCH_TEST_STORAGE:storage,BATCH_TEST_SCENARIO:scenario},windowsHide:true,stdio:['pipe','pipe','pipe']})
 const pending=[];let stderr='';php.stderr.on('data',c=>stderr+=c)
 const ready=new Promise((resolve,reject)=>pending.push({resolve,reject}))
 const reader=createInterface({input:php.stdout});reader.on('line',line=>{try{pending.shift()?.resolve(JSON.parse(line))}catch{stderr+=line}})
 const fail=e=>{for(const job of pending.splice(0))job.reject(e)};php.on('error',fail);php.on('exit',code=>fail(new Error('PHP bridge stopped '+code+': '+stderr)))
 const rpc=input=>new Promise((resolve,reject)=>{pending.push({resolve,reject});php.stdin.write(JSON.stringify(input)+'\n')})
 let server
 const close=async()=>{await server?.close();if(php.exitCode===null){const done=new Promise(r=>php.once('close',r));php.stdin.end();await done}reader.close()}
 try{
  const fixture=await ready;assert.equal(fixture.database,'sqlite::memory:')
  const entry='virtual:batch-test.jsx',requests=[]
  server=await createServer({root,configFile:false,cacheDir:root+'node_modules/.vite-b03-batch',define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},plugins:[react(),{name:'batch-fixture',resolveId:id=>id===entry?'\0'+entry:null,
   load(id){if(id!=='\0'+entry)return;return `import React from 'react';import {createRoot} from 'react-dom/client';import {BrowserRouter} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';import Documents from '/src/pages/documents/GiayToHoSoPanel.jsx';import api from '/src/api/client.js';import 'bootstrap/dist/css/bootstrap.min.css';import '/src/index.css';const role=new URLSearchParams(location.search).get('role')||'STUDENT';api.defaults.headers.common.Authorization='Bearer '+${JSON.stringify(fixture.tokens)}[role];createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,null,React.createElement(AuthContext.Provider,{value:{user:{role}}},React.createElement('main',{style:{maxWidth:1180,margin:'24px auto',padding:12}},React.createElement(Documents,{hoSoId:1,adminPresentation:role==='ADMIN'&&${JSON.stringify(adminPresentation)}})))));`},
   configureServer(vite){vite.middlewares.use(async(req,res,next)=>{
    if(req.url.startsWith('/__batch__')){res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__batch__','<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'));return}
    if(!req.url.startsWith('/api/'))return next()
    // School supplements are stubbed. Timeline GET uses the real read model; document APIs and timeline writes use Laravel controllers.
    if(req.url.startsWith('/api/ho-so-du-hoc/1/giay-to-bo-sung')){res.setHeader('Content-Type','application/json');res.end(JSON.stringify({data:{items:[],can_tao:false,truong_da_nop:[]}}));return}
    if(!req.url.startsWith('/api/ho-so-du-hoc/1/giay-to')&&!req.url.startsWith('/api/ho-so-du-hoc/1/tien-do')){res.statusCode=501;res.end('Outside test scope');return}
    try{
     const chunks=[];for await(const chunk of req)chunks.push(chunk)
     const body=Buffer.concat(chunks),input={method:req.method,url:req.url,authorization:req.headers.authorization}
     if(req.headers['content-type']?.startsWith('multipart/form-data')){
      const form=await new Response(body,{headers:{'Content-Type':req.headers['content-type']}}).formData();input.fields=req.url.includes('/tai-scan-theo-lo')?{items:[]}:{};input.files={}
      for(const [key,value]of form){
       if(!req.url.includes('/tai-scan-theo-lo')){
        if(typeof value==='string') input.fields[key]=value
        else (input.singleFiles??=[]).push({field:key,name:value.name,type:value.type,data:Buffer.from(await value.arrayBuffer()).toString('base64')})
        continue
       }
       const match=key.match(/^items\[(\d+)\]\[(\w+)\]/);if(!match)throw new Error('Unexpected multipart field '+key);const [,index,field]=match;
       if(typeof value==='string'){input.fields.items[index]??={};input.fields.items[index][field]=value}
       else (input.files[index]??=[]).push({name:value.name,type:value.type,data:Buffer.from(await value.arrayBuffer()).toString('base64')})
      }
     }else input.body=body.toString()
     const reply=await rpc(input);requests.push({method:req.method,url:req.url,status:reply.status});res.statusCode=reply.status;if(reply.binary){for(const [name,value]of Object.entries(reply.headers))res.setHeader(name,value);res.end(Buffer.from(reply.body,'base64'))}else{res.setHeader('Content-Type','application/json');res.end(reply.body)}
    }catch(e){next(e)}
   })}
  }],server:{host:'127.0.0.1',port:0,hmr:false}})
  await server.listen();const origin='http://127.0.0.1:'+server.httpServer.address().port
  return {origin,requests,close,async timeline(role){const reply=await rpc({method:'GET',url:'/api/ho-so-du-hoc/1/tien-do',authorization:'Bearer '+fixture.tokens[role]});return JSON.parse(reply.body).data},async api(role,method,suffix,body){const reply=await rpc({method,url:'/api/ho-so-du-hoc/1/giay-to'+suffix,authorization:'Bearer '+fixture.tokens[role],body:body===undefined?'':JSON.stringify(body)});return {status:reply.status,data:JSON.parse(reply.body)}}}
 }catch(e){await close();throw e}
}
