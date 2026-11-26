import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { groupJournalEvents, presentJournalEvent } from '../src/pages/timeline/dossierJournal.js'

const row=(key,noi_dung,created_at='2026-11-26T03:00:00Z',ghi_chu=[])=>({key,noi_dung,created_at,ghi_chu,nguoi_thuc_hien:'Nguyễn Minh Anh'})
test('Journal uses known source messages; free text never implies success or failure',()=>{
  assert.equal(presentJournalEvent(row('document-1','Đã duyệt bộ scan · Hộ chiếu')).tone,'green')
  assert.equal(presentJournalEvent(row('document-2','Đã từ chối bộ scan · Bằng tốt nghiệp')).tone,'red')
  assert.equal(presentJournalEvent(row('stage-1','Nộp hồ sơ · Cần bổ sung')).tone,'orange')
  for(const source of ['note','payment','contract','future'])assert.equal(presentJournalEvent(row(source+'-1','Đã hoàn thành · Đã duyệt bộ scan')).tone,'gray')
  const result=groupJournalEvents([row('note-1','Chưa xác định',null),row('stage-1','Tiến độ · Đã hoàn thành','2026-11-25T18:00:00Z'),row('document-1','Đã tải bộ scan · Hộ chiếu','2026-11-25T16:00:00Z',['  ','Giữ nguyên\nnội dung'])],'','all')
  assert.deepEqual(result.days.map(([day])=>day),['26/11/2026','25/11/2026','Chưa có ngày ghi nhận'])
  assert.equal(result.days[0][1][0].time,'01:00:00')
  assert.equal(groupJournalEvents([row('document-1','Đã tải bộ scan · Hộ chiếu')],'ho chieu','document').count,1)
  assert.equal(groupJournalEvents([row('note-1','Phê duyệt giấy tờ')],'','document').count,0)
})

// Real React + Edge, GET-only intercepted API. Never fetch other histories or write data.
test('Journal browser: roles, notes, filters, page scope, errors and responsive timeline',{timeout:120000},async t=>{
  const root=fileURLToPath(new URL('../',import.meta.url)),output=fileURLToPath(new URL('../../work/dossier-journal-ui/',import.meta.url)),entry='virtual:journal-ui.jsx'
  const server=await createServer({root,configFile:false,cacheDir:root+'node_modules/.vite-journal-ui',plugins:[react(),{
    name:'journal-ui',resolveId:id=>id===entry?'\0'+entry:null,
    load(id){if(id!=='\0'+entry)return;return `import React from 'react';import {createRoot} from 'react-dom/client';import {MemoryRouter,Routes,Route} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';import Layout from '/src/layouts/AdminLayout.jsx';import Journal from '/src/pages/timeline/DossierJournal.jsx';import api from '/src/api/client.js';import 'bootstrap/dist/css/bootstrap.min.css';import '/src/index.css';import '/src/pages/timeline/timeline.css';api.defaults.baseURL='/api';const h=React.createElement;function App(){const [role,setRole]=React.useState(new URLSearchParams(location.search).get('role')||'ADMIN');window.setFixtureRole=setRole;return h(AuthContext.Provider,{value:{user:{id:role,role,email:'preview@hp.example'},status:'ready'}},role==='ADMIN'?h(MemoryRouter,{initialEntries:['/admin/ho-so/1']},h(Routes,null,h(Route,{element:h(Layout)},h(Route,{path:'/admin/ho-so/1',element:h(Journal,{hoSoId:1})})))):h('main',{style:{maxWidth:1180,margin:'0 auto',padding:16}},h(Journal,{hoSoId:1})))}createRoot(document.getElementById('root')).render(h(App));`},
    configureServer(vite){vite.middlewares.use('/__journal__',async(_req,res,next)=>{try{res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__journal__','<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))}catch(e){next(e)}})},
  }],server:{host:'127.0.0.1',port:0,hmr:false}})
  await server.listen();t.after(()=>server.close())
  const origin='http://127.0.0.1:'+server.httpServer.address().port,browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  await mkdir(output,{recursive:true})
  for(const role of ['ADMIN','STAFF','STUDENT']){
    const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[],unexpected=[],reads=[]
    page.on('pageerror',e=>errors.push(e.message))
    let empty=false,fail=false,activeRole=role
    const events=[row('document-3','Đã yêu cầu bổ sung · Bằng tốt nghiệp','2026-11-25T15:20:00Z',['Vui lòng tải bản scan đầy đủ hai mặt.','  ']),row('stage-1','Dịch thuật công chứng · Đã hoàn thành','2026-11-26T04:30:00Z'),row('document-2','Đã tải bộ scan · Hộ chiếu','2026-11-26T03:00:00Z'),row('contract-1','Hợp đồng HP-2026-00128 · Đã hoàn tất ký hai bên','2026-11-26T01:20:00Z'),row('payment-1','Xác nhận thanh toán đợt 1','2026-11-25T07:00:00Z'),row('registration-1','Ghi nhận kết quả tuyển sinh · Đại học Hàn Quốc','2026-11-25T06:00:00Z'),row('document-4','Đã từ chối bộ scan · Ảnh thẻ','2026-11-24T04:00:00Z'),row('note-1','Đã tiếp nhận thông tin liên hệ','2026-11-24T03:00:00Z')]
    await page.route('**/*',async route=>{
      const req=route.request(),url=new URL(req.url())
      if(url.origin!==origin){unexpected.push(req.url());return route.abort()}
      if(!url.pathname.startsWith('/api/'))return route.continue()
      if(req.method()!=='GET'){unexpected.push(req.method());return route.abort()}
      if(url.pathname==='/api/thong-bao')return route.fulfill({json:{data:{items:[],chua_doc:0,pagination:{last_page:1}}}})
      if(!url.pathname.endsWith('/1/nhat-ky')){unexpected.push(url.pathname);return route.abort()}
      const number=Number(url.searchParams.get('page'));reads.push(number)
      assert.deepEqual([...url.searchParams.keys()],['page'])
      await new Promise(resolve=>setTimeout(resolve,180))
      if(fail)return route.fulfill({status:403,json:{message:'Không được phép xem'}})
      const items=empty?[]:number===2?[row('document-20','Đã duyệt bộ scan · Hồ sơ trang hai')]:[...events,...(activeRole==='STUDENT'?[]:[row('note-99','Ghi chú nội bộ chỉ quản lý','2026-11-24T02:00:00Z')])]
      return route.fulfill({json:{data:{items,pagination:{current_page:number,last_page:empty?1:2,total:empty?0:21}}}})
    })
    await page.goto(origin+'/__journal__?role='+role)
    const journal=page.getByRole('region',{name:'Nhật ký hồ sơ',exact:true}),search=journal.getByRole('searchbox'),filter=journal.getByLabel('Nhóm nghiệp vụ')
    await expect(journal.getByText('Đang tải nhật ký…',{exact:true})).toBeVisible()
    await expect(journal.locator('.hp-journal-event').first()).toContainText('Đã hoàn thành')
    await expect(journal.getByText('Ghi chú nội bộ chỉ quản lý',{exact:true})).toHaveCount(role==='STUDENT'?0:1)
    await expect(journal.locator('ol')).toHaveCount(0)
    await expect(journal.locator('.hp-journal-notes')).toHaveCount(1)
    await expect(journal.locator('.hp-journal-event time').first()).toHaveText('11:30:00')
    await expect(journal.getByText('Vui lòng tải bản scan đầy đủ hai mặt.',{exact:true})).not.toBeVisible()
    await journal.getByText('Xem ghi chú',{exact:true}).click()
    await expect(journal.getByText('Vui lòng tải bản scan đầy đủ hai mặt.',{exact:true})).toBeVisible()
    for(const width of [1440,820,390,320]){
      await page.setViewportSize({width,height:1000})
      assert(await page.evaluate(()=>document.body.scrollWidth<=innerWidth+1 && document.documentElement.scrollWidth<=innerWidth+1),role+' overflow '+width)
      const heading=journal.locator('.hp-journal-event-heading').first(),time=heading.locator('time'),title=heading.locator('h4')
      assert((await time.boundingBox()).x>(await title.boundingBox()).x)
      await page.screenshot({path:output+role.toLowerCase()+'-'+width+'.png',fullPage:true})
    }
    await filter.selectOption('progress');await expect(journal.locator('.hp-journal-event')).toHaveCount(2)
    await filter.selectOption('contract');await expect(journal.locator('.hp-journal-event')).toHaveCount(1)
    await expect(journal.locator('.hp-journal-event')).toContainText('HP-2026-00128')
    await filter.selectOption('payment');await expect(journal.locator('.hp-journal-event')).toHaveCount(1)
    await filter.selectOption('info');await expect(journal.locator('.hp-journal-event')).toHaveCount(role==='STUDENT'?1:2)
    await filter.selectOption('all');await search.fill('ho chieu');await expect(journal.locator('.hp-journal-event')).toHaveCount(1)
    await search.fill('hai mat');await expect(journal.locator('.hp-journal-event')).toHaveCount(1)
    await search.fill('trang hai');await expect(journal.getByText('Không có hoạt động phù hợp trên trang này.',{exact:true})).toBeVisible()
    await expect(journal.locator('.hp-journal-scope')).toContainText('chỉ áp dụng cho trang 1/2')
    fail=true;await journal.getByRole('button',{name:'Sau',exact:true}).click()
    await expect(journal.getByRole('alert')).toContainText('Chưa tải được nhật ký hồ sơ.')
    await expect(journal.locator('.hp-journal-event')).toHaveCount(0)
    fail=false;await journal.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(journal.locator('.hp-journal-event')).toContainText('Hồ sơ trang hai')
    await expect(journal.locator('.hp-journal-scope')).toContainText('trang 2/2')
    assert.deepEqual(reads,[1,2,2])
    empty=true;await page.reload();await expect(journal.getByText('Chưa có hoạt động được ghi nhận.',{exact:true})).toBeVisible()
    await expect(journal.getByRole('navigation',{name:'Phân trang'})).toHaveCount(0)
    if(role==='STAFF'){
      empty=false;await page.reload();await expect(journal.getByText('Ghi chú nội bộ chỉ quản lý',{exact:true})).toBeVisible()
      activeRole='STUDENT';await page.evaluate(()=>window.setFixtureRole('STUDENT'))
      await expect(journal.getByText('Đang tải nhật ký…',{exact:true})).toBeVisible()
      await expect(journal.getByText('Ghi chú nội bộ chỉ quản lý',{exact:true})).toHaveCount(0)
      await expect(journal.locator('.hp-journal-event')).toHaveCount(8)
    }
    assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
    await page.close()
  }
})
