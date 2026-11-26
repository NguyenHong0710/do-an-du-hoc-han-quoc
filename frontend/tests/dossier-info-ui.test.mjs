import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'
import { chuyenTrangThai, trangThaiHoSo } from '../src/pages/admin/hoSo.js'

// Render the real protected Admin route; all API calls remain in-memory.
test('Dossier information: layout, status rules, confirmation, errors and Admin-only access',{timeout:120000},async t=>{
  const root=fileURLToPath(new URL('../',import.meta.url)),output=fileURLToPath(new URL('../../work/dossier-info-ui/',import.meta.url)),entry='virtual:dossier-info.jsx'
  const server=await createServer({root,configFile:false,cacheDir:root+'node_modules/.vite-info-ui',plugins:[react(),{
    name:'info-ui',resolveId:id=>id===entry?'\0'+entry:null,
    load(id){if(id!=='\0'+entry)return;return `import React from 'react';import {createRoot} from 'react-dom/client';import {MemoryRouter,Routes,Route} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';import Guard from '/src/routes/ProtectedRoute.jsx';import Layout from '/src/layouts/AdminLayout.jsx';import Detail from '/src/pages/admin/HoSoChiTiet.jsx';import api from '/src/api/client.js';import 'bootstrap/dist/css/bootstrap.min.css';import '/src/index.css';api.defaults.baseURL='/api';const h=React.createElement,role=new URLSearchParams(location.search).get('role')||'ADMIN';createRoot(document.getElementById('root')).render(h(AuthContext.Provider,{value:{user:{id:role,role,email:'preview@hp.example'},status:'ready'}},h(MemoryRouter,{initialEntries:['/admin/ho-so/1']},h(Routes,null,h(Route,{element:h(Guard,{role:'ADMIN'})},h(Route,{element:h(Layout)},h(Route,{path:'/admin/ho-so/:id',element:h(Detail)}))),h(Route,{path:'*',element:h('p',null,'Outside Admin')})))));`},
    configureServer(vite){vite.middlewares.use('/__info__',async(_req,res,next)=>{try{res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__info__','<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))}catch(e){next(e)}})},
  }],server:{host:'127.0.0.1',port:0,hmr:false}})
  await server.listen();t.after(()=>server.close())
  const origin='http://127.0.0.1:'+server.httpServer.address().port,browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  await mkdir(output,{recursive:true})
  const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[],unexpected=[],writes=[],confirmations=[]
  const staff={id:1,ho_ten:'Nguyễn Minh Anh',ma_nhan_vien:'NV-0012',du_dieu_kien:true}
  const file={id:1,ma_ho_so:'HP-2026-00128',hoc_sinh_id:1,hoc_sinh:{id:1,ho_ten:'Trần Ngọc Hà',email:'ngocha@example.test'},nhan_vien_id:1,nhan_vien:staff,ngay_bat_dau:'2026-10-15',chuong_trinh_truong:{ten_chuong_trinh:'Du học tiếng Hàn D4-1'},trang_thai:'DANG_XU_LY',ghi_chu:'Ưu tiên kỳ nhập học tháng 3.\nLiên hệ học viên sau 17:00 để bổ sung giấy tờ.',so_buoc_tien_do:18,so_giay_to:1}
  const pagination={current_page:1,last_page:1,total:0}
  let failure=0,accept=true,detailReads=0
  page.on('pageerror',e=>errors.push(e.message));page.on('dialog',async d=>{confirmations.push(d.message());await (accept?d.accept():d.dismiss())})
  await page.route('**/*',async route=>{
    const req=route.request(),url=new URL(req.url()),path=url.pathname
    if(url.origin!==origin){unexpected.push(req.url());return route.abort()}
    if(!path.startsWith('/api/'))return route.continue()
    const send=(data,status=200)=>route.fulfill({status,json:{data}})
    if(req.method()==='PATCH' && path==='/api/ho-so-du-hoc/1/trang-thai'){
      const payload=req.postDataJSON();writes.push(payload)
      await new Promise(resolve=>setTimeout(resolve,200))
      if(failure)return route.fulfill({status:failure,json:failure===409?{message:'Trạng thái hồ sơ đã thay đổi. Vui lòng tải lại trước khi thao tác.'}:{errors:{nhan_vien:['Nhân viên hiện không đủ điều kiện mở lại hồ sơ.']}}})
      assert.equal(payload.trang_thai_hien_tai,file.trang_thai)
      assert(chuyenTrangThai[file.trang_thai].includes(payload.trang_thai))
      file.trang_thai=payload.trang_thai;return send(file)
    }
    if(req.method()!=='GET'){unexpected.push(req.method()+' '+path);return route.abort()}
    if(path==='/api/thong-bao')return send({items:[],chua_doc:0,pagination})
    if(path==='/api/ho-so-du-hoc/1'){detailReads++;return send(file)}
    if(path.endsWith('/tien-do'))return send({ho_so:file,quyen:{can_cap_nhat:true,t2_san_sang:true},items:[],canh_bao:[],buoc_02:{san_sang:true},tong_hop:{so_giai_doan_hoan_thanh:0,so_giai_doan_ap_dung:13,so_ban_ghi_da_khoi_tao:18,phan_tram:null},giay_to:{so_hoan_thanh:0,so_ap_dung:1,da_xac_nhan:false}})
    if(path.endsWith('/giay-to'))return send({ho_so:file,items:[],pagination})
    if(path.endsWith('/quy-trinh-buoc-03'))return send({san_sang:false})
    if(path.endsWith('/giay-to-bo-sung'))return send({san_sang:true,can_tao:false,ho_so:file,truong_da_nop:[],items:[],pagination})
    unexpected.push(path);return route.abort()
  })
  const panel=page.getByRole('tabpanel',{name:'Thông tin hồ sơ',exact:true}),status=panel.getByRole('region',{name:'Quản lý trạng thái',exact:true})
  const open=async()=>{await page.goto(origin+'/__info__');await page.getByRole('tab',{name:'Thông tin hồ sơ',exact:true}).click();await expect(panel.getByRole('heading',{name:'Thông tin hồ sơ',exact:true})).toBeVisible()}
  for(const state of Object.keys(chuyenTrangThai)){
    file.trang_thai=state;await open()
    await expect(panel).toContainText('Nguyễn Minh Anh · NV-0012');await expect(panel).toContainText('15/10/2026');await expect(panel).toContainText('ngocha@example.test')
    await expect(panel.locator('.hp-info-note p')).toHaveText(file.ghi_chu)
    await expect(status.locator('.hp-info-status-badge')).toHaveText(trangThaiHoSo[state]);await expect(status.locator('.hp-info-status-badge')).toHaveClass(new RegExp('hp-info-state-'+state))
    await expect(panel.getByRole('button',{name:'Tải lại hồ sơ',exact:true})).toHaveCount(1)
    if(state==='DA_HUY'){await expect(status.getByRole('combobox')).toHaveCount(0);await expect(status).toContainText('không thể mở lại')}
    else {
      assert.deepEqual(await status.locator('option').evaluateAll(nodes=>nodes.map(n=>n.value)),['',...chuyenTrangThai[state]])
      await status.getByLabel('Chuyển sang',{exact:true}).selectOption(chuyenTrangThai[state][0]);assert.equal(writes.length,0)
      assert.equal(await status.getByRole('textbox').getAttribute('required'),chuyenTrangThai[state][0]==='DANG_XU_LY'?null:'')
    }
    for(const width of [1440,820,390,320]){
      await page.setViewportSize({width,height:1000})
      assert(await page.evaluate(()=>document.body.scrollWidth<=innerWidth+1 && document.documentElement.scrollWidth<=innerWidth+1),state+' overflow '+width)
      const fields=await panel.locator('.hp-info-field').evaluateAll(nodes=>nodes.map(n=>{const r=n.getBoundingClientRect();return {x:r.x,y:r.y}}))
      assert(width>600?Math.abs(fields[0].y-fields[1].y)<1:fields[1].y>fields[0].y)
      await panel.screenshot({path:output+state.toLowerCase()+'-'+width+'.png'})
    }
  }
  file.trang_thai='DANG_XU_LY';await open()
  await status.getByLabel('Chuyển sang',{exact:true}).selectOption('TAM_DUNG')
  await status.getByRole('button',{name:'Cập nhật trạng thái',exact:true}).click();assert.equal(writes.length,0);assert.equal(confirmations.length,0)
  await status.getByLabel('Lý do thay đổi trạng thái *',{exact:true}).fill('  Chờ bổ sung giấy tờ  ')
  accept=false;await status.getByRole('button',{name:'Cập nhật trạng thái',exact:true}).click();assert.equal(writes.length,0)
  accept=true;await status.getByRole('button',{name:'Cập nhật trạng thái',exact:true}).click()
  await expect(status.getByRole('button',{name:'Đang cập nhật…',exact:true})).toBeDisabled()
  await expect(status.locator('.hp-info-status-badge')).toHaveText('Tạm dừng')
  assert.deepEqual(writes[0],{trang_thai:'TAM_DUNG',trang_thai_hien_tai:'DANG_XU_LY',ly_do:'Chờ bổ sung giấy tờ'})
  await status.getByLabel('Chuyển sang',{exact:true}).selectOption('DANG_XU_LY')
  failure=422;await status.getByRole('button',{name:'Cập nhật trạng thái',exact:true}).click()
  await expect(status.getByRole('alert')).toContainText('Nhân viên hiện không đủ điều kiện mở lại hồ sơ.')
  assert.equal(writes.at(-1).ly_do,null)
  failure=409;await status.getByRole('button',{name:'Cập nhật trạng thái',exact:true}).click()
  await expect(status.getByRole('alert')).toContainText('Trạng thái hồ sơ đã thay đổi.')
  await expect(status.getByRole('button',{name:'Cập nhật trạng thái',exact:true})).toBeDisabled()
  await expect(status.getByRole('combobox')).toBeDisabled()
  failure=0;const reads=detailReads;await status.getByRole('button',{name:'Tải lại hồ sơ',exact:true}).click()
  await expect(status.getByRole('combobox')).toBeEnabled();assert(detailReads>reads)
  await status.getByLabel('Chuyển sang',{exact:true}).selectOption('DA_HUY')
  await status.getByLabel('Lý do thay đổi trạng thái *',{exact:true}).fill('Học viên yêu cầu hủy')
  await status.getByRole('button',{name:'Cập nhật trạng thái',exact:true}).click()
  await expect(status.locator('.hp-info-status-badge')).toHaveText('Đã hủy');assert.match(confirmations.at(-1),/không thể mở lại/)
  file.nhan_vien=null;file.hoc_sinh.email='';file.ngay_bat_dau=null;file.chuong_trinh_truong=null;file.ghi_chu='';file.so_buoc_tien_do=0
  await open();await expect(panel.locator('.hp-info-grid .hp-info-missing')).toHaveCount(4)
  await expect(panel.getByText('Chưa có ghi chú',{exact:true})).toBeVisible()
  await expect(panel).toContainText('không đủ điều kiện hoặc chưa được phân công')
  await expect(panel).toContainText('Hồ sơ chưa đủ dữ liệu khởi tạo')
  await page.setViewportSize({width:390,height:1000});await panel.screenshot({path:output+'missing-390.png'})
  file.nhan_vien={ma_nhan_vien:'NV-0012',du_dieu_kien:true};await open();await expect(panel.locator('.hp-info-grid')).toContainText('NV-0012')
  const readsBeforeDenied=detailReads,writeCount=writes.length
  for(const role of ['STAFF','STUDENT']){
    await page.goto(origin+'/__info__?role='+role);await expect(page.getByText('Outside Admin',{exact:true})).toBeVisible()
    await expect(page.getByRole('button',{name:'Cập nhật trạng thái',exact:true})).toHaveCount(0)
  }
  assert.equal(detailReads,readsBeforeDenied);assert.equal(writes.length,writeCount)
  assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
})
