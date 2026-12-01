import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'

test('Staff overview: scoped layout, existing filters, selection, pagination and read-only links', {timeout:90000}, async t => {
 const entry='virtual:staff-overview',server=await createServer({configFile:false,envDir:false,cacheDir:'node_modules/.vite-staff-overview-test',plugins:[react(),{
  name:'staff-overview',resolveId:id=>id===entry?id:null,
  load:id=>id===entry?`import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter}from'react-router-dom';import{AuthContext}from'/src/components/AuthContext.js';import AppRoutes from'/src/routes/AppRoutes.jsx';import api from'/src/api/client.js';import'bootstrap/dist/css/bootstrap.min.css';import'/src/index.css';api.defaults.baseURL='/api';createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,null,React.createElement(AuthContext.Provider,{value:{user:{id:2,role:'STAFF',email:'staff@example.test'},status:'authenticated'}},React.createElement(AppRoutes))));`:null,
  configureServer:v=>{v.middlewares.use(async(req,res,next)=>{if(!req.headers.accept?.includes('text/html'))return next();res.setHeader('Content-Type','text/html');res.end(await v.transformIndexHtml(req.url,'<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))})}
 }],server:{host:'127.0.0.1',port:0,hmr:false}})
 await server.listen();t.after(()=>server.close());const origin='http://127.0.0.1:'+server.httpServer.address().port
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());const p=await browser.newPage({viewport:{width:1440,height:1000},deviceScaleFactor:1})
 const errors=[],unexpected=[],writes=[],reads=[];p.on('pageerror',e=>errors.push(e.message))
 const files=[{id:1,ma_ho_so:'HS20260001',ho_ten:'Nguyễn Minh Anh',trang_thai:'DANG_XU_LY',cho_duyet:2,giay_to:3,bo_sung:1},{id:2,ma_ho_so:'HS20260002',ho_ten:'Trần Hoàng Nam',trang_thai:'DANG_XU_LY',cho_duyet:0,giay_to:0,bo_sung:0},{id:3,ma_ho_so:'HS20260003',ho_ten:'Lê Thị Hà',trang_thai:'DANG_XU_LY',cho_duyet:0,giay_to:0,bo_sung:0}]
 let failList=false,failTimeline=false,empty=false
 await p.route('**/*',async r=>{const req=r.request(),url=new URL(req.url());if(url.origin!==origin)return r.abort();if(!url.pathname.startsWith('/api/'))return r.continue();const path=url.pathname.slice(4);reads.push(path+url.search);const ok=data=>r.fulfill({json:{success:true,data}});if(req.method()!=='GET'){writes.push(path);return r.fulfill({status:403,json:{}})}
  if(path==='/thong-bao')return ok({items:[],chua_doc:0,pagination:{last_page:1}})
  if(path==='/ho-so-dang-ky'){
   if(failList)return r.fulfill({status:503,json:{}})
   let rows=empty?[]:files.filter(f=>f.ma_ho_so.includes(url.searchParams.get('search')||'')||f.ho_ten.includes(url.searchParams.get('search')||''));const category=url.searchParams.get('cong_viec');if(category!=='ALL')rows=rows.filter(f=>f[category]>0)
   const page=Number(url.searchParams.get('page')||1);return ok({items:rows.slice((page-1)*2,page*2),tong_quan:{ho_so:3,cho_duyet:2,giay_to:3,bo_sung:1},pagination:{current_page:page,last_page:Math.max(1,Math.ceil(rows.length/2)),total:rows.length}})
  }
  const match=path.match(/^\/ho-so-du-hoc\/(\d+)\/tien-do$/);if(match){if(failTimeline)return r.fulfill({status:503,json:{}});const id=Number(match[1]);return ok({items:id===1?[{ma_giai_doan:'NOP_HO_SO_VISA',ten_giai_doan:'Nộp hồ sơ xin Visa',trang_thai_hieu_luc:'PROCESSING'}]:[],tong_hop:{phan_tram:id===1?61.53846153846154:id===2?0:null,so_giai_doan_hoan_thanh:id===1?8:0,so_giai_doan_ap_dung:13}})}
  unexpected.push(path);return r.fulfill({status:500,json:{}})
 })
 await p.goto(origin+'/staff');await expect(p.locator('.student-progress-ring strong')).toHaveText('61,54%')
 await expect(p.getByRole('heading',{name:'Tổng quan công việc',exact:true})).toHaveCount(1)
 await expect(p.getByText('HP · ĐỒNG HÀNH CÙNG BẠN')).toHaveCount(0)
 await expect(p.locator('.staff-metric strong')).toHaveText(['3','2','3','1'])
 await expect(p.locator('.staff-metric .admin-icon')).toHaveCount(4)
 await expect(p.locator('.staff-progress-facts')).toContainText('8 / 13')
 await expect(p.locator('.staff-progress-facts')).toContainText('Nộp hồ sơ xin Visa')
 await expect(p.getByRole('link',{name:'Xem chi tiết tiến độ',exact:true})).toHaveAttribute('href','/staff/ho-so/1/tien-do')
 await expect(p.getByRole('link',{name:'Xem thông tin học sinh',exact:true}).first()).toHaveAttribute('href','/staff/ho-so/1/hoc-sinh')
 await expect(p.getByRole('link',{name:'2 trường chờ duyệt',exact:true})).toHaveAttribute('href','/staff/ho-so/1/tien-do#buoc-02')
 await expect(p.getByRole('link',{name:'3 scan chờ kiểm tra',exact:true})).toHaveAttribute('href','/staff/ho-so/1/giay-to')
 await expect(p.getByRole('link',{name:'1 yêu cầu bổ sung',exact:true})).toHaveAttribute('href','/staff/ho-so/1/giay-to#bo-sung')
 assert.equal(reads.filter(x=>x.startsWith('/ho-so-dang-ky')).length,1);assert.equal(reads.filter(x=>x.endsWith('/tien-do')).length,1)
 await mkdir('../work/staff-overview',{recursive:true})
 for(const width of [1440,1024,768,390,320]){
  await p.setViewportSize({width,height:1000});assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false)
  await expect(p.locator('.hp-dossier-nav')).toHaveCSS('justify-content','center');await expect(p.locator('.hp-dossier-select').first()).toHaveCSS('white-space','nowrap');await expect(p.locator('.hp-staff-overview h1')).toHaveCSS('font-weight','700')
  await expect(p.locator('.staff-metric').first()).toHaveCSS('background-image','none');await expect(p.locator('.staff-metric').first()).toHaveCSS('background-color','rgb(255, 255, 255)')
  const heights=await p.locator('.hp-workspace-filter input,.hp-workspace-filter select,.hp-workspace-filter button').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().height));assert.ok(Math.max(...heights)-Math.min(...heights)<1,JSON.stringify({width,heights}))
  await p.screenshot({path:'../work/staff-overview/staff-'+width+'.png',fullPage:true})
 }
 await p.setViewportSize({width:1440,height:1000})
 await p.getByRole('button',{name:'Xem tiến độ HS20260002',exact:true}).click();await expect(p.locator('.student-progress-ring strong')).toHaveText('0%');await expect(p.locator('tr.is-selected')).toContainText('Trần Hoàng Nam');await expect(p.getByRole('link',{name:'Xem chi tiết tiến độ',exact:true})).toHaveAttribute('href','/staff/ho-so/2/tien-do')
 await p.getByRole('button',{name:'Sau',exact:true}).click();await expect(p.locator('.student-progress-ring strong')).toHaveText('Chưa xác định');await expect(p.locator('.student-ring-value')).toHaveCount(0)
 await p.getByRole('button',{name:'Trước',exact:true}).click();await expect(p.locator('.student-progress-ring strong')).toHaveText('61,54%')
 await p.getByRole('button',{name:/Trường chờ duyệt/}).click();await expect(p.getByRole('combobox',{name:'Công việc',exact:true})).toHaveValue('cho_duyet');await expect(p.locator('tbody tr')).toHaveCount(1);await expect(p.getByRole('navigation',{name:'Phân trang',exact:true})).toHaveCount(0)
 await p.getByRole('combobox',{name:'Công việc',exact:true}).selectOption('ALL');await expect(p.locator('tbody tr')).toHaveCount(2)
 const prior=reads.length;await p.getByRole('textbox',{name:'Tìm hồ sơ',exact:true}).fill('HS20260002');assert.equal(reads.length,prior);await p.getByRole('button',{name:'Tìm kiếm',exact:true}).click();await expect(p.locator('tbody tr')).toHaveCount(1);await expect(p.locator('tr.is-selected')).toContainText('HS20260002')
 const count=reads.filter(x=>x.startsWith('/ho-so-dang-ky')).length;await p.getByRole('button',{name:'Tải lại tổng quan',exact:true}).click();await expect.poll(()=>reads.filter(x=>x.startsWith('/ho-so-dang-ky')).length).toBe(count+1)
 failTimeline=true;await p.getByRole('textbox',{name:'Tìm hồ sơ',exact:true}).fill('');await p.getByRole('button',{name:'Tìm kiếm',exact:true}).click();await expect(p.getByRole('alert')).toContainText('Chưa tải được tiến độ');failTimeline=false;await p.getByRole('button',{name:'Thử lại',exact:true}).click();await expect(p.locator('.student-progress-ring strong')).toHaveText('61,54%')
 await p.getByRole('textbox',{name:'Tìm hồ sơ',exact:true}).fill('KHONG-CO');await p.getByRole('button',{name:'Tìm kiếm',exact:true}).click();await expect(p.getByText('Không có hồ sơ phù hợp với bộ lọc.')).toBeVisible();await expect(p.locator('.hp-progress-summary')).toHaveCount(0)
 empty=true;await p.getByRole('textbox',{name:'Tìm hồ sơ',exact:true}).fill('');await p.getByRole('button',{name:'Tìm kiếm',exact:true}).click();await expect(p.getByText('Chưa có hồ sơ đang xử lý được giao cho bạn.')).toBeVisible()
 failList=true;await p.getByRole('button',{name:'Tải lại tổng quan',exact:true}).click();await expect(p.getByRole('alert')).toContainText('Không tải được tổng quan');await expect(p.locator('.staff-metric')).toHaveCount(0)
 failList=false;empty=false;await p.getByRole('button',{name:'Tải lại tổng quan',exact:true}).click();await expect(p.locator('.student-progress-ring strong')).toHaveText('61,54%')
 assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[]);assert.deepEqual(writes,[])
})
