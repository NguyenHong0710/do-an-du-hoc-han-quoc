import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { mkdtemp, mkdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, dirname, resolve, basename } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

export async function buoc02Harness({ scenario = '', appRoutes = false, migrated = false } = {}) {
  const storage=await mkdtemp(join(tmpdir(),'hp-buoc02-browser-'))
  for(const dir of ['framework/cache/data','framework/sessions','framework/views','logs'])await mkdir(join(storage,dir),{recursive:true})
  const root=fileURLToPath(new URL('../../',import.meta.url))
  const php=spawn(process.env.PHP_BINARY || 'C:/xampp/php/php.exe',['tests/Support/buoc02-browser-api.php'],{cwd:fileURLToPath(new URL('../../../backend/',import.meta.url)),env:{...process.env,APP_ENV:'testing',BUOC02_TEST_STORAGE:storage,BUOC02_TEST_SCENARIO:scenario,BUOC02_TEST_JOURNEY:migrated?'1':'0'},windowsHide:true,stdio:['pipe','pipe','pipe']})
  const pending=[];let stderr='';php.stderr.on('data',c=>{stderr+=c})
  const reader=createInterface({input:php.stdout})
  const ready=new Promise((resolve,reject)=>pending.push({resolve,reject}))
  reader.on('line',line=>{let response;try{response=JSON.parse(line)}catch{stderr+=line+'\n';return}pending.shift()?.resolve(response)})
  const fail=e=>{for(const item of pending.splice(0))item.reject(e)}
  php.on('error',fail);php.on('exit',code=>fail(new Error(`Bridge stopped (${code}): ${stderr}`)))
  const rpc=request=>new Promise((resolve,reject)=>{pending.push({resolve,reject});php.stdin.write(JSON.stringify(request)+'\n')})
  let server
  async function close(){await server?.close();if(php.exitCode===null){const done=new Promise(r=>php.once('close',r));php.stdin.end();await done}reader.close();assert.equal(dirname(resolve(storage)),resolve(tmpdir()));assert.ok(basename(storage).startsWith('hp-buoc02-browser-'));await rm(storage,{recursive:true,force:true,maxRetries:3,retryDelay:100})}
  try{
    const fixture=await ready;assert.equal(fixture.database,'sqlite::memory:')
    const entry='virtual:b02-test.jsx', requests=[]
    server=await createServer({root,configFile:false,cacheDir:root+'node_modules/.vite-buoc02',define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},plugins:[react(),{name:'b02-isolated',
      resolveId:id=>id===entry?'\0'+entry:null,
      load(id){if(id!=='\0'+entry)return;
        if(appRoutes)return `import React from 'react';import {createRoot} from 'react-dom/client';import {BrowserRouter} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';import AppRoutes from '/src/routes/AppRoutes.jsx';import api from '/src/api/client.js';import 'bootstrap/dist/css/bootstrap.min.css';import '/src/index.css';
          const role=new URLSearchParams(location.search).get('role')||sessionStorage.getItem('b02-role')||'STUDENT';sessionStorage.setItem('b02-role',role);api.defaults.headers.common.Authorization='Bearer '+${JSON.stringify(fixture.tokens)}[role];
          createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,{basename:'/__b02__'},React.createElement(AuthContext.Provider,{value:{user:{role,email:'fixture@example.test'}}},React.createElement(AppRoutes))));`;
        return `import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter,Routes,Route}from'react-router-dom';import{AuthContext}from'/src/components/AuthContext.js';import Panel from'/src/pages/registrations/Buoc02Panel.jsx';import Documents from'/src/pages/documents/GiayToHoSoPanel.jsx';import Submission from'/src/pages/registrations/NopTruongPanel.jsx';import Admin from'/src/pages/admin/HoSoChiTiet.jsx';import Timeline from'/src/pages/timeline/HoSoTienDo.jsx';import SchoolEntry from'/src/pages/registrations/SchoolEntry.jsx';import StudentProfile from'/src/pages/student/StudentProfile.jsx';import Workspace from'/src/components/WorkspaceOverview.jsx';import Header from'/src/components/Header.jsx';import Nav from'/src/components/DossierNavigation.jsx';import api from'/src/api/client.js';import'bootstrap/dist/css/bootstrap.min.css';import'/src/index.css';const role=new URLSearchParams(location.search).get('role')||sessionStorage.getItem('b02-role')||'STUDENT';sessionStorage.setItem('b02-role',role);api.defaults.headers.common.Authorization='Bearer '+${JSON.stringify(fixture.tokens)}[role];createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,{basename:'/__b02__'},React.createElement(AuthContext.Provider,{value:{user:{role}}},React.createElement('main',{style:{maxWidth:1100,margin:'24px auto',padding:12}},React.createElement(Routes,null,React.createElement(Route,{path:'workspace',element:React.createElement(React.Fragment,null,React.createElement(Header),role==='STUDENT'?React.createElement(StudentProfile):React.createElement(Workspace))}),React.createElement(Route,{path:'documents',element:React.createElement(Documents,{hoSoId:1})}),React.createElement(Route,{path:'checklist',element:React.createElement(Submission,{base:'/ho-so-du-hoc/1/dang-ky-truong/5',editable:role!=='STUDENT',onSaved:()=>location.reload()})}),React.createElement(Route,{path:'/',element:React.createElement(Panel,{hoSoId:1})}),React.createElement(Route,{path:'admin/ho-so/:id',element:React.createElement(Admin)}),...['staff','hoc-sinh'].flatMap(base=>[React.createElement(Route,{key:base+'documents',path:base+'/ho-so/:id/giay-to',element:React.createElement(React.Fragment,null,React.createElement(Nav),React.createElement(Documents,{hoSoId:1}))}),React.createElement(Route,{key:base+'old',path:base+'/ho-so/:id/dang-ky-truong',element:React.createElement(SchoolEntry)}),React.createElement(Route,{key:base+'progress',path:base+'/ho-so/:id/tien-do',element:React.createElement(Timeline)})]))))));`},
      configureServer(vite){vite.middlewares.use(async(req,res,next)=>{
        if(req.url.startsWith('/__b02__')){res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__b02__',`<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`));return}
        if(!req.url.startsWith('/api/'))return next()
        if(!/^\/api\/(?:ho-so-du-hoc\/|ho-so-dang-ky|thong-bao|me|logout)/.test(req.url)){res.statusCode=501;res.end('Outside test scope');return}
        try{
          const chunks=[];for await(const c of req)chunks.push(c)
          const body=Buffer.concat(chunks), input={method:req.method,url:req.url,authorization:req.headers.authorization}
          if(req.headers['content-type']?.startsWith('multipart/form-data')) {
            const form=await new Response(body,{headers:{'Content-Type':req.headers['content-type']}}).formData()
            input.fields={};input.files={}
            for(const [key,value] of form) {
              if(typeof value==='string')input.fields[key]=value
              else {
                const file={name:value.name,type:value.type,data:Buffer.from(await value.arrayBuffer()).toString('base64')}
                if(key==='files[]')(input.files.files??=[]).push(file)
                else input.files[key]=file
              }
            }
          } else input.body=body.toString()
          const response=await rpc(input);requests.push({method:req.method,url:req.url,status:response.status});res.statusCode=response.status;res.setHeader('Content-Type','application/json');res.end(response.body)
        }catch(e){next(e)}
      })}
    }],server:{host:'127.0.0.1',port:0,hmr:false}})
    await server.listen();const origin=`http://127.0.0.1:${server.httpServer.address().port}`
    return {origin,requests,tokens:fixture.tokens,now:fixture.now,close,async api(role,method,path,body){const r=await rpc({method,url:'/api'+path,authorization:'Bearer '+fixture.tokens[role],body:body===undefined?'':JSON.stringify(body)});return {status:r.status,data:JSON.parse(r.body)}}}
  }catch(e){await close();throw e}
}
