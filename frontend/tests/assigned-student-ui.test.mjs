import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'
test('Staff assigned student uses shared read-only profile and denies unavailable dossiers', {timeout:60000}, async t => {
 const entry='virtual:assigned-student', server=await createServer({configFile:false,envDir:false,cacheDir:'node_modules/.vite-assigned-student-test',plugins:[react(),{
  name:'assigned-student',resolveId:id=>id===entry?id:null,
  load:id=>id===entry?`import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter}from'react-router-dom';import{AuthContext}from'/src/components/AuthContext.js';import AppRoutes from'/src/routes/AppRoutes.jsx';import api from'/src/api/client.js';import'bootstrap/dist/css/bootstrap.min.css';import'/src/index.css';api.defaults.baseURL='/api';createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,null,React.createElement(AuthContext.Provider,{value:{user:{id:2,role:'STAFF',email:'staff@example.test'},status:'authenticated'}},React.createElement(AppRoutes))));`:null,
  configureServer:v=>{v.middlewares.use(async(req,res,next)=>{if(!req.headers.accept?.includes('text/html'))return next();res.setHeader('Content-Type','text/html');res.end(await v.transformIndexHtml(req.url,'<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))})}
 }],server:{host:'127.0.0.1',port:0,hmr:false}})
 await server.listen();t.after(()=>server.close());const origin='http://127.0.0.1:'+server.httpServer.address().port
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());const p=await browser.newPage({viewport:{width:1440,height:900},deviceScaleFactor:1});const writes=[],unexpected=[],errors=[],reads=[];p.on('pageerror',e=>errors.push(e.message))
 const profile={id:17,ho_ten:'Nguyễn Minh Anh',so_dien_thoai:'0912345678',nguoi_dung:{email:'minhanh@example.test',trang_thai:'HOAT_DONG'},cho_phep_chinh_sua:true,hoan_tat_luc:'2026-11-29T09:30:00+07:00',cccd:'012345678901',dia_chi:'Hải Phòng',truong_da_tot_nghiep:'THPT Bạch Đằng',nam_tot_nghiep:2022,diem_trung_binh:8.5,thang_diem_gpa:10}
 await p.route('**/*',async r=>{const req=r.request(),url=new URL(req.url());if(url.origin!==origin)return r.abort();if(!url.pathname.startsWith('/api/'))return r.continue();const path=url.pathname.slice(4);reads.push(path);const ok=data=>r.fulfill({json:{success:true,data}});if(req.method()!=='GET'){writes.push(path);return r.fulfill({status:403,json:{}})}
  if(path==='/thong-bao')return ok({items:[],chua_doc:0,pagination:{last_page:1}})
  if(path==='/ho-so-du-hoc/1/hoc-sinh')return ok(profile)
  if(path==='/ho-so-du-hoc/2/hoc-sinh')return r.fulfill({status:404,json:{message:'Not found'}})
  if(path==='/ho-so-dang-ky')return ok({items:[{id:1,ma_ho_so:'HS001',ho_ten:profile.ho_ten,trang_thai:'DANG_XU_LY'}],tong_quan:{ho_so:1,cho_duyet:0,giay_to:0,bo_sung:0},pagination:{total:1,last_page:1,current_page:1}})
  if(path.endsWith('/tien-do'))return ok({items:[],tong_hop:{phan_tram:0,so_giai_doan_hoan_thanh:0}})
  unexpected.push(path);return r.fulfill({status:500,json:{}})
 })
 await p.goto(origin+'/staff');await expect(p.locator('.hp-staff-overview')).toBeVisible();const overviewBox=await p.locator('.hp-staff-overview').boundingBox();await p.getByRole('link',{name:'Xem thông tin học sinh',exact:true}).click();await expect(p.locator('.sp-avatar')).toHaveText('MA');await expect(p.getByRole('heading',{name:'Thông tin học sinh',exact:true})).toHaveCount(1);await expect(p.locator('.sp-view')).toContainText('minhanh@example.test');await expect(p.locator('.sp-view')).toContainText('THPT Bạch Đằng');await expect(p.locator('.sp-view input,.sp-view textarea,.sp-view select')).toHaveCount(0);await expect(p.getByRole('button',{name:/quyền chỉnh sửa|Lưu|Chỉnh sửa/})).toHaveCount(0)
 await expect(p.getByText('ID học sinh',{exact:true})).toHaveCount(0);await expect(p.locator('.sp-contact > div')).toHaveCount(2);await expect(p.getByRole('link',{name:'Về danh sách hồ sơ',exact:true})).toHaveAttribute('href','/staff');assert.equal(reads.filter(path=>path==='/ho-so-du-hoc/1/hoc-sinh').length,1)
 await mkdir('../work/ui-polish',{recursive:true})
 for(const width of [1440,1024,768,390,320]){
  await p.setViewportSize({width,height:900});assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false)
  await expect(p.locator('.hp-dossier-nav')).toHaveCSS('justify-content','center')
  await expect(p.locator('.sp-card-title').first()).toHaveCSS('font-size','19px');await expect(p.locator('.sp-card-title').first()).toHaveCSS('font-weight','700')
  await expect(p.locator('.sp-fields dd').first()).toHaveCSS('font-size','16px');await expect(p.locator('.sp-fields dd').first()).toHaveCSS('font-weight','700');await expect(p.locator('.sp-missing').first()).toHaveCSS('font-weight','400')
  const box=await p.locator('.staff-student-detail').boundingBox();if(width===1440){assert.equal(box.width,overviewBox.width);assert.equal(box.x,overviewBox.x)}
  if(width>700){const heading=await p.locator('.staff-student-heading h1').boundingBox(),back=await p.getByRole('link',{name:'Về danh sách hồ sơ',exact:true}).boundingBox();assert.ok(Math.abs(heading.y+heading.height/2-back.y-back.height/2)<1);assert.ok(back.x>heading.x+heading.width)}
  const cards=await p.locator('.sp-column > .sp-card').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().toJSON()));if(width>700){assert.equal(cards[0].y,cards[2].y);assert.equal(cards[1].y,cards[3].y);assert.ok(Math.abs(cards[0].width-cards[2].width)<1)}else{assert.ok(cards[2].y>cards[0].y);assert.ok(cards[1].y>cards[2].y)}
  const footer=await p.locator('.hp-footer').boundingBox();assert.ok(footer.y-Math.max(...cards.map(c=>c.bottom))>=32)
  await p.screenshot({path:'../work/ui-polish/staff-student-'+width+'.png',fullPage:true})
 }
 await p.getByRole('link',{name:'Về danh sách hồ sơ',exact:true}).click();await expect(p.getByRole('heading',{name:'Tổng quan công việc',exact:true})).toBeVisible();await p.getByRole('link',{name:'Xem thông tin học sinh',exact:true}).click();await expect(p.locator('.sp-avatar')).toHaveText('MA')
 await p.reload();await expect(p.locator('.sp-avatar')).toHaveText('MA');await p.goto(origin+'/staff/ho-so/2/hoc-sinh');await expect(p.getByRole('alert')).toContainText('không còn thuộc phạm vi');await expect(p.locator('.sp-summary')).toHaveCount(0)
 assert.deepEqual(writes,[]);assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[]);assert.equal(reads.includes('/hoc-sinh/17'),false)
})
