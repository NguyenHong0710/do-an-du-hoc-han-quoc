import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'

// Real React/Edge with GET-only API fixtures; no real bank or database access.
test('Debt UI: API totals, filters, pagination, transactions, polling, role guard and responsive layouts',{timeout:120000},async t=>{
  const root=fileURLToPath(new URL('../',import.meta.url)),output=fileURLToPath(new URL('../../work/debt-management-ui/',import.meta.url)),entry='virtual:debt-ui.jsx'
  const server=await createServer({root,configFile:false,cacheDir:root+'node_modules/.vite-debt-ui',plugins:[react(),{
    name:'debt-ui',resolveId:id=>id===entry?'\0'+entry:null,
    load(id){if(id!=='\0'+entry)return;return `import React from 'react';import {createRoot} from 'react-dom/client';import {MemoryRouter,Routes,Route,useLocation} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';import Guard from '/src/routes/ProtectedRoute.jsx';import Layout from '/src/layouts/AdminLayout.jsx';import Debt from '/src/pages/admin/CongNoThanhToan.jsx';import api from '/src/api/client.js';import 'bootstrap/dist/css/bootstrap.min.css';import '/src/index.css';api.defaults.baseURL='/api';const h=React.createElement,role=new URLSearchParams(location.search).get('role')||'ADMIN';function Destination(){const location=useLocation();return h('p',null,location.pathname+location.hash)}createRoot(document.getElementById('root')).render(h(AuthContext.Provider,{value:{user:{id:role,role,email:'preview@hp.example'},status:'ready'}},h(MemoryRouter,{initialEntries:['/admin/cong-no']},h(Routes,null,h(Route,{element:h(Guard,{role:'ADMIN'})},h(Route,{element:h(Layout)},h(Route,{path:'/admin/cong-no',element:h(Debt)}),h(Route,{path:'/admin/ho-so/:id',element:h(Destination)}))),h(Route,{path:'*',element:h('p',null,'Outside Admin')})))));`},
    configureServer(vite){vite.middlewares.use('/__debt__',async(_req,res,next)=>{try{res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__debt__','<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))}catch(e){next(e)}})},
  }],server:{host:'127.0.0.1',port:0,hmr:false}})
  await server.listen();t.after(()=>server.close())
  const origin='http://127.0.0.1:'+server.httpServer.address().port,browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[],unexpected=[],reads=[]
  page.on('pageerror',e=>errors.push(e.message));await mkdir(output,{recursive:true})
  const totals={'':120,CON_NO:87,DA_THU_DU:33,CAN_KIEM_TRA:7}
  const stages=(states)=>states.map((trang_thai,index)=>({dot:index+1,trang_thai,ly_do:index===2?'Chờ kết quả Visa.':null,ly_do_khoa_dieu_chinh:index===1?'Đã phát hành thông báo.':null}))
  const debts=[{id:1,ho_so_id:12,ma_ho_so:'HP-2026-0012',hoc_vien:'Trần Ngọc Mai',nguoi_phu_trach:'Nguyễn Minh Anh',so_hop_dong:'HD-0012',tong_usd:'4500.00',da_thu_usd:'1000.00',con_lai_usd:'3500.00',cac_dot:stages(['DA_THANH_TOAN','CHO_THANH_TOAN','CHUA_DU_DIEU_KIEN'])},{id:2,ho_so_id:13,ma_ho_so:'HP-2026-0013',hoc_vien:'Lê Thanh Hà',nguoi_phu_trach:null,so_hop_dong:'HD-0013',tong_usd:'6500.25',da_thu_usd:'1000.10',con_lai_usd:'5500.15',cac_dot:stages(['DA_THANH_TOAN','CAN_KIEM_TRA','CHUA_DU_DIEU_KIEN'])}]
  const transaction=(id,state,extra={})=>({id,provider_id:'SP-'+id,ma_thanh_toan:'0123456'+id,vnd:'26000000.50',trang_thai:state,bank_reference:'REF-LONG-'+id+'-'.repeat(100),ly_do:state==='CAN_DOI_SOAT'?'WRONG_ACCOUNT':null,giao_dich_luc:'2026-11-26 03:00:00',moi_truong:'simulation',ho_so_du_hoc_id:12,da_hoan_toan_bo:false,...extra})
  const transactions=[transaction(1,'DA_GHI_NHAN'),transaction(2,'CAN_DOI_SOAT',{ho_so_du_hoc_id:null}),transaction(3,'CAN_DOI_SOAT',{da_hoan_toan_bo:true}),transaction(4,'DANG_XU_LY',{ho_so_du_hoc_id:null,ma_thanh_toan:'HPK123456'})]
  let failedList=false,missingCount=false,failedCount=false,zero=false,empty=false,delay=false
  await page.route('**/*',async route=>{
    const req=route.request(),url=new URL(req.url()),path=url.pathname,params=Object.fromEntries(url.searchParams)
    if(url.origin!==origin){unexpected.push(req.url());return route.abort()}
    if(!path.startsWith('/api/'))return route.continue()
    if(req.method()!=='GET'){unexpected.push(req.method()+' '+path);return route.abort()}
    if(path==='/api/thong-bao')return route.fulfill({json:{data:{items:[],chua_doc:0,pagination:{last_page:1}}}})
    if(!['/api/thanh-toan/cong-no','/api/thanh-toan/giao-dich'].includes(path)){unexpected.push(path);return route.abort()}
    reads.push({path,params})
    if(delay)await new Promise(resolve=>setTimeout(resolve,180))
    if(path.endsWith('cong-no')){
      if(failedCount && params.state==='CON_NO' && !params.q)return route.fulfill({status:503,json:{message:'Thống kê chưa sẵn sàng'}})
      const total=zero?0:params.q?(empty?0:21):(totals[params.state||'']??120),current=Number(params.page),items=zero||empty?[]:current===2?[{...debts[0],id:3,hoc_vien:'Học viên trang hai'}]:debts
      return route.fulfill({json:{data:{data:items,total:missingCount && params.state==='CON_NO' && !params.q?undefined:total,current_page:current,last_page:total>20?Math.ceil(total/20):1}}})
    }
    if(failedList)return route.fulfill({status:422,json:{errors:{to:['Ngày kết thúc phải sau ngày bắt đầu.']}}})
    return route.fulfill({json:{data:{data:empty?[]:transactions,total:empty?0:transactions.length,current_page:1,last_page:1}}})
  })
  const metrics=page.getByRole('region',{name:'Thống kê hợp đồng'}),workspace=page.getByRole('region',{name:'Quản lý công nợ và giao dịch'}),rows=page.locator('.hp-debt-table tbody > tr'),reload=page.getByRole('button',{name:'Tải lại danh sách',exact:true})
  const open=async()=>{await page.goto(origin+'/__debt__');await expect(metrics.locator('dd')).toHaveText(['120','87','33','7']);await expect(rows).toHaveCount(2)}
  await open()
  assert.deepEqual(reads.filter(r=>r.path.endsWith('cong-no')).map(r=>r.params.state||'').sort(),['','','CAN_KIEM_TRA','CON_NO','DA_THU_DU'].sort())
  await expect(rows.first().locator('.hp-debt-number')).toHaveText(['4.500 USD','1.000 USD','3.500 USD'])
  await expect(rows.nth(1).locator('.hp-debt-number')).toHaveText(['6.500,25 USD','1.000,1 USD','5.500,15 USD'])
  await expect(rows.first().locator('.hp-debt-stage')).toHaveCount(3);await expect(rows.first().locator('.debt-green svg')).toHaveCount(1)
  await rows.first().locator('summary').click();await expect(rows.first().getByText('Chờ kết quả Visa.',{exact:true})).toBeVisible();await rows.first().locator('summary').click()
  await expect(rows.first().getByRole('link')).toHaveAttribute('href','/admin/ho-so/12#hop-dong-thanh-toan')
  for(const width of [1440,820,390,320]){
    await page.setViewportSize({width,height:1000})
    assert(await page.evaluate(()=>document.body.scrollWidth<=innerWidth+1 && document.documentElement.scrollWidth<=innerWidth+1),'debt overflow '+width)
    if(width===1440){const positions=await metrics.locator('.hp-debt-metric').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().y));assert(positions.every(y=>Math.abs(y-positions[0])<1))}
    await page.screenshot({path:output+'debt-'+width+'.png',fullPage:true})
  }
  await page.getByLabel('Tìm hồ sơ, học viên, hợp đồng').fill('Mai');await page.getByLabel('Tình trạng công nợ').selectOption('CAN_KIEM_TRA');await page.getByRole('button',{name:'Lọc công nợ',exact:true}).click()
  await expect(workspace.locator('.hp-debt-results-heading')).toContainText('21 kết quả');await expect(metrics.locator('dd')).toHaveText(['120','87','33','7'])
  await workspace.getByRole('button',{name:'Sau',exact:true}).click();await expect(rows.first()).toContainText('Học viên trang hai')
  assert.deepEqual(reads.at(-1).params,{q:'Mai',state:'CAN_KIEM_TRA',page:'2'})
  await page.getByLabel('Tình trạng công nợ').selectOption('CON_NO');await page.getByRole('button',{name:'Lọc công nợ',exact:true}).click();await expect(rows).toHaveCount(2)
  assert.deepEqual(reads.at(-1).params,{q:'Mai',state:'CON_NO',page:'1'})
  await page.getByRole('tab',{name:'Tra cứu giao dịch',exact:true}).click();await expect(rows).toHaveCount(4)
  await expect(workspace.getByRole('navigation',{name:'Phân trang công nợ'})).toHaveCount(0)
  await expect(rows.first().locator('.hp-debt-number')).toHaveText('26.000.000,5')
  await expect(rows.nth(0).locator('.hp-debt-badge')).toHaveClass(/debt-green/);await expect(rows.nth(1).locator('.hp-debt-badge')).toHaveClass(/debt-orange/);await expect(rows.nth(2).locator('.hp-debt-badge')).toHaveText('Đã hoàn toàn bộ');await expect(rows.nth(3).locator('.hp-debt-badge')).toHaveClass(/debt-blue/)
  for(const width of [1440,820,390,320]){await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.body.scrollWidth<=innerWidth+1 && document.documentElement.scrollWidth<=innerWidth+1),'transactions overflow '+width);await page.screenshot({path:output+'transactions-'+width+'.png',fullPage:true})}
  await page.getByRole('button',{name:'Chi tiết giao dịch SP-1',exact:true}).click()
  await expect(page.getByText(transactions[0].bank_reference,{exact:true})).toBeVisible()
  await expect(page.getByRole('link',{name:'Mở hồ sơ đối soát',exact:true})).toHaveAttribute('href','/admin/ho-so/12#hop-dong-thanh-toan')
  await page.getByRole('button',{name:'Chi tiết giao dịch SP-2',exact:true}).click();await expect(page.getByText('Sai tài khoản nhận',{exact:true})).toBeVisible();await expect(page.getByText(/Chưa liên kết hồ sơ\. Tìm đúng học viên/)).toBeVisible()
  await page.getByRole('button',{name:'Chi tiết giao dịch SP-4',exact:true}).click();await expect(page.getByText(/Khoản nghiệm thu riêng\./)).toBeVisible()
  await page.getByLabel('Tìm mã thanh toán, SePay ID, tham chiếu').fill('REF-')
  await page.getByLabel('Trạng thái giao dịch').selectOption('CAN_DOI_SOAT');await page.getByLabel('Môi trường').selectOption('simulation')
  await page.getByLabel('Từ ngày (UTC)',{exact:true}).fill('2026-11-01');await page.getByLabel('Đến ngày (UTC)',{exact:true}).fill('2026-11-26')
  await page.getByRole('button',{name:'Lọc giao dịch',exact:true}).click();await expect(rows).toHaveCount(4)
  assert.deepEqual(reads.at(-1).params,{q:'REF-',state:'CAN_DOI_SOAT',mode:'simulation',from:'2026-11-01',to:'2026-11-26',page:'1'})
  failedList=true;await reload.click();await expect(workspace.getByRole('alert')).toContainText('Ngày kết thúc phải sau ngày bắt đầu.');await expect(rows).toHaveCount(0)
  failedList=false;empty=true;await reload.click();await expect(page.getByText('Không có kết quả phù hợp.',{exact:true})).toBeVisible();await expect(workspace.getByRole('navigation')).toHaveCount(0)
  empty=false;missingCount=true;await reload.click();await expect(metrics).toContainText('Chưa có đủ dữ liệu');await expect(metrics.locator('dd')).toHaveCount(0);await expect(rows).toHaveCount(4)
  missingCount=false;failedCount=true;await reload.click();await expect(metrics).toContainText('Chưa có đủ dữ liệu');await expect(metrics.locator('dd')).toHaveCount(0)
  failedCount=false;zero=true;await reload.click();await expect(metrics.locator('dd')).toHaveText(['0','0','0','0']);zero=false
  await page.getByRole('tab',{name:'Tra cứu giao dịch',exact:true}).focus();await page.keyboard.press('Home');await expect(page.getByRole('tab',{name:'Công nợ hợp đồng',exact:true})).toHaveAttribute('aria-selected','true')
  await expect(page.getByLabel('Tìm hồ sơ, học viên, hợp đồng')).toHaveValue('');await expect(rows).toHaveCount(2)
  await rows.first().getByRole('link').click();await expect(page.getByText('/admin/ho-so/12#hop-dong-thanh-toan',{exact:true})).toBeVisible()
  // Preserve the original 60-second refresh and visible-window focus refresh.
  await page.clock.install();await open()
  await page.evaluate(()=>{window.debtVisible=true;Object.defineProperty(document,'visibilityState',{configurable:true,get:()=>window.debtVisible?'visible':'hidden'})})
  await page.getByLabel('Tìm hồ sơ, học viên, hợp đồng').fill('poll');await page.getByRole('button',{name:'Lọc công nợ',exact:true}).click();await expect(workspace.locator('.hp-debt-results-heading')).toContainText('21 kết quả')
  const filteredReads=()=>reads.filter(r=>r.params.q==='poll').length
  const beforeTick=filteredReads();await page.clock.runFor(60000);await expect.poll(filteredReads).toBeGreaterThan(beforeTick)
  const beforeHidden=filteredReads();await page.evaluate(()=>{window.debtVisible=false;window.dispatchEvent(new Event('focus'))});await page.clock.runFor(60000);assert.equal(filteredReads(),beforeHidden)
  await page.evaluate(()=>{window.debtVisible=true;window.dispatchEvent(new Event('focus'))});await expect.poll(filteredReads).toBeGreaterThan(beforeHidden)
  assert.deepEqual(reads.filter(r=>r.params.q==='poll').at(-1).params,{q:'poll',state:'',page:'1'})
  const beforeDenied=reads.length
  for(const role of ['STAFF','STUDENT']){await page.goto(origin+'/__debt__?role='+role);await expect(page.getByText('Outside Admin',{exact:true})).toBeVisible();await expect(page.getByRole('heading',{name:'Công nợ & giao dịch',exact:true})).toHaveCount(0)}
  assert.equal(reads.length,beforeDenied)
  assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
})
