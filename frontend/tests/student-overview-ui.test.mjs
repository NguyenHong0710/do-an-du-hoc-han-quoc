import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir, readFile } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'
import { percent } from '../src/pages/timeline/tienDo.js'
test('Student overview: live read-only snapshot, file selection, loading/errors, ratios and responsive', {timeout:90000}, async t => {
 const entry='virtual:student-overview', server=await createServer({configFile:false,envDir:false,plugins:[react(),{
  name:'student-overview',resolveId:id=>id===entry?id:null,
  load:id=>id===entry?`import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter}from'react-router-dom';import{AuthContext}from'/src/components/AuthContext.js';import AppRoutes from'/src/routes/AppRoutes.jsx';import api from'/src/api/client.js';import'bootstrap/dist/css/bootstrap.min.css';import'/src/index.css';api.defaults.baseURL='/api';createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,null,React.createElement(AuthContext.Provider,{value:{user:{id:2,role:'STUDENT',email:'staff@example.test'},status:'authenticated'}},React.createElement(AppRoutes))));`:null,
  configureServer:v=>{v.middlewares.use(async(req,res,next)=>{if(!req.headers.accept?.includes('text/html'))return next();res.setHeader('Content-Type','text/html');res.end(await v.transformIndexHtml(req.url,'<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))})}
 }],server:{host:'127.0.0.1',port:0,hmr:false}})
 await server.listen();t.after(()=>server.close());const origin='http://127.0.0.1:'+server.httpServer.address().port
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());const p=await browser.newPage({viewport:{width:1440,height:900},deviceScaleFactor:1});const writes=[],unexpected=[],errors=[],reads=[];p.on('pageerror',e=>errors.push(e.message))

 const live=JSON.parse(await readFile('../work/student-overview/live-snapshot.json','utf8'));let fileData=structuredClone(live.files.data),timelines=structuredClone(live.timelines),failList=false,failTimeline=false
 await p.route('**/*',async r=>{const req=r.request(),url=new URL(req.url());if(url.origin!==origin)return r.abort();if(!url.pathname.startsWith('/api/'))return r.continue();const path=url.pathname.slice(4);reads.push(path);const ok=data=>r.fulfill({json:{success:true,data}});if(req.method()!=='GET'){writes.push(path);return r.fulfill({status:403,json:{}})}
  if(path==='/thong-bao')return ok({items:[],chua_doc:0,pagination:{last_page:1}})
  if(path==='/student/ho-so-ca-nhan')return r.fulfill({json:live.profile})
  if(path==='/student/ho-so-ca-nhan/danh-muc')return ok({systems:[],industries:[],regions:[]})
  if(path==='/ho-so-dang-ky')return failList?r.fulfill({status:503,json:{}}):ok(fileData)
  const match=path.match(/^\/ho-so-du-hoc\/(\d+)\/tien-do$/);if(match)return failTimeline?r.fulfill({status:503,json:{}}):r.fulfill({json:timelines[match[1]]})
  unexpected.push(path);return r.fulfill({status:500,json:{}})
 })
 await p.goto(origin+'/hoc-sinh');await expect(p.locator('.sp-avatar')).toBeVisible();await expect(p.getByRole('heading',{name:'Không gian của tôi',exact:true})).toHaveCount(0);await expect(p.locator('.student-overview-hero, .student-overview-seoul')).toHaveCount(0);await expect(p.locator('.student-file-card .student-travel-art')).toBeVisible();await expect(p.getByRole('button',{name:'Chỉnh sửa',exact:true})).toHaveCount(live.profile.data.cho_phep_chinh_sua?1:0)
 const picker=p.getByRole('combobox',{name:'Hồ sơ đang xem',exact:true})
 for(const file of fileData.items){await picker.selectOption(String(file.id));const summary=timelines[file.id].data.tong_hop;await expect(p.locator('.student-progress-ring strong')).toHaveText(percent(summary.phan_tram));await expect(p.locator('.student-progress-facts')).toContainText(summary.so_giai_doan_hoan_thanh+' / '+summary.so_giai_doan_chinh);await expect(p.locator('.student-progress-link')).toHaveAttribute('href','/hoc-sinh/ho-so/'+file.id+'/tien-do');await expect(p.getByRole('progressbar',{name:'Tiến độ hồ sơ',exact:true})).toHaveAttribute('value',String(summary.phan_tram))}
 assert.ok(reads.filter(x=>x.endsWith('/tien-do')).length<=fileData.items.length)
 for(const width of [1440,1024,768,390,320]){await p.setViewportSize({width,height:1000});assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);await expect(p.locator('.hp-dossier-nav')).toHaveCSS('justify-content','center');const nav=await p.locator('.hp-dossier-nav').boundingBox(), progress=await p.locator('.student-progress-grid').boundingBox();assert.ok(progress.y-nav.y-nav.height<=16);await expect(p.locator('.student-progress-facts dt').first()).toHaveCSS('font-size','15px');await expect(p.locator('.student-progress-facts dd').first()).toHaveCSS('font-size','17px');await expect(p.locator('.sp-fields dd').first()).toHaveCSS('font-weight','700');const cards=await p.locator('.sp-column > .sp-card').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().toJSON()));if(width>700){assert.equal(cards[0].y,cards[2].y);assert.equal(cards[1].y,cards[3].y)}else{assert.ok(cards[2].y>cards[0].y);assert.ok(cards[1].y>cards[2].y)}await p.screenshot({path:'../work/student-overview/live-'+width+'.png',fullPage:true})}
 const selected=fileData.items.at(-1).id
 for(const value of [null,0,100]){timelines[selected].data.tong_hop.phan_tram=value;await p.getByRole('button',{name:'Tải lại tiến độ',exact:true}).click();await expect(p.locator('.student-progress-ring strong')).toHaveText(percent(value));if(value===null)await expect(p.locator('.student-ring-value')).toHaveCount(0);else await expect(p.locator('.student-ring-value')).toHaveAttribute('stroke-dasharray',value+' 100')}
 failTimeline=true;await p.getByRole('button',{name:'Tải lại tiến độ',exact:true}).click();await expect(p.getByRole('alert')).toContainText('Chưa tải được tiến độ');await expect(p.locator('.student-progress-ring')).toHaveCount(0);failTimeline=false;await p.getByRole('button',{name:'Thử lại',exact:true}).click();await expect(p.locator('.student-progress-ring')).toBeVisible()
 failList=true;await p.getByRole('button',{name:'Tải lại tiến độ',exact:true}).click();await expect(p.getByRole('alert')).toContainText('Không tải được tổng quan');await expect(p.locator('.student-progress-ring')).toHaveCount(0)
 failList=false;fileData={...fileData,items:[],pagination:{total:0,last_page:1,current_page:1}};await p.getByRole('button',{name:'Tải lại tiến độ',exact:true}).click();await expect(p.getByText('Bạn chưa có hồ sơ du học. HP sẽ cập nhật khi hồ sơ được tiếp nhận.')).toBeVisible();await expect(p.locator('.student-progress-ring')).toHaveCount(0)
 assert.deepEqual(writes,[]);assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
})
