// All endpoints are intercepted. Screenshots and UI transitions never call a bank or a live backend.
import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

const root=fileURLToPath(new URL('../',import.meta.url))
const output=fileURLToPath(new URL('../../work/contract-payment-ui/',import.meta.url))

test('Finance tab: roles, completed signing, document history, receipts, API totals and responsive states', {timeout:120000}, async t=>{
  const entry='virtual:finance-workspace.jsx'
  const server=await createServer({root,configFile:false,cacheDir:root+'node_modules/.vite-finance-workspace-test',plugins:[react(),{
    name:'finance-workspace',resolveId:id=>id===entry?'\0'+entry:null,
    load(id){if(id!=='\0'+entry)return;return `import React from 'react';import {createRoot} from 'react-dom/client';import {MemoryRouter,Routes,Route} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';import Layout from '/src/layouts/AdminLayout.jsx';import Panel from '/src/pages/contracts/HopDongPanel.jsx';import api from '/src/api/client.js';import 'bootstrap/dist/css/bootstrap.min.css';import '/src/index.css';api.defaults.baseURL='/api';const role=new URLSearchParams(location.search).get('role')||'ADMIN',h=React.createElement;createRoot(document.getElementById('root')).render(h(AuthContext.Provider,{value:{user:{role,email:'preview@hp.example'},status:'ready'}},role==='ADMIN'?h(MemoryRouter,{initialEntries:['/admin/ho-so/1']},h(Routes,null,h(Route,{element:h(Layout)},h(Route,{path:'/admin/ho-so/1',element:h(Panel,{hoSoId:1})})))):h('main',{style:{maxWidth:1180,margin:'0 auto',padding:16}},h(Panel,{hoSoId:1}))));`},
    configureServer(vite){vite.middlewares.use('/__finance__',async(_req,res,next)=>{try{res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__finance__','<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))}catch(e){next(e)}})},
  }],server:{host:'127.0.0.1',port:0,hmr:false}})
  await server.listen();t.after(()=>server.close())
  const origin='http://127.0.0.1:'+server.httpServer.address().port
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  await mkdir(output,{recursive:true})
  for(const role of ['ADMIN','STAFF','STUDENT']) {
    const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[],unexpected=[],downloads=[]
    page.on('pageerror',e=>errors.push(e.message))
    const contract={id:1,so_hop_dong:'HP-2026-00128',luot_ky:2,phien_ban:9,tong_usd:'6500',trang_thai:'HOAN_TAT',hoan_tat_luc:'2026-11-20T02:30:00Z',teps:[
      {id:1,loai:'HP_GUI',phien_ban:1,created_at:'2026-11-18T02:00:00Z',files:[{name:'Hop-dong-HP-v1.pdf'}]},
      {id:2,loai:'HP_GUI',phien_ban:2,created_at:'2026-11-19T02:00:00Z',files:[{name:'Hop-dong-HP-v2.pdf'}]},
      {id:3,loai:'HOC_VIEN_KY',phien_ban:1,created_at:'2026-11-19T06:00:00Z',files:[{name:'Hoc-vien-da-ky.pdf'}]},
      {id:4,loai:'HAI_BEN_KY',phien_ban:1,created_at:'2026-11-20T02:30:00Z',files:[{name:'Hop-dong-hai-ben-da-ky.pdf'}]},
    ]}
    const notice=(id,state)=>({id,dot:id,lan:1,usd:'1000',vnd:'26000000',ty_gia:'26000',trang_thai:state,co_the_thanh_toan:id===2,can_doi_soat:false,ma_thanh_toan:'0123456'+id,nguon_ty_gia:'Vietcombank · 20/11/2026',chot_luc:'2026-11-20T02:30:00Z',phien_ban_doi_soat:1,ly_do_khoa_dieu_chinh:'Đã phát hành thông báo.'})
    const payment={san_sang:true,enabled:true,co_the_ghi:true,cap_qr_moi:true,mode:'simulation',hop_dong_id:1,tong_usd:'6500',da_thanh_toan_usd:'1000',con_lai_usd:'5500',dot_tiep:2,ly_do_chua_mo:null,
      cac_dot:[{dot:1,trang_thai:'DA_THANH_TOAN'},{dot:2,trang_thai:'CHO_THANH_TOAN'},{dot:3,trang_thai:'CHUA_DU_DIEU_KIEN',ly_do:'Chờ kết quả Visa.'}],items:[notice(1,'DA_THANH_TOAN'),notice(2,'CHO_THANH_TOAN')],
      khoan_thu:[{id:128,dot:1,usd:'1000',vnd:'26000000',thu_luc:'2026-11-21T03:20:00Z',xac_nhan_luc:'2026-11-21T03:21:00Z',phuong_thuc:'Chuyển khoản',bank_reference:'REF-TEST-128',ma_thanh_toan:'01234561',moi_truong:'simulation'}]}
    let hasContract=true,allowCreate=false,readError=false,fileError=false
    await page.route('**/*',async route=>{
      const request=route.request(),url=new URL(request.url()),path=url.pathname
      if(url.origin!==origin){unexpected.push('external request');return route.abort()}
      if(!path.startsWith('/api/'))return route.continue()
      if(request.method()!=='GET'){unexpected.push(request.method()+' '+path);return route.abort()}
      if(path==='/api/thong-bao')return route.fulfill({json:{data:{items:[],chua_doc:0,pagination:{last_page:1}}}})
      if(path.endsWith('/hop-dong'))return route.fulfill({json:{data:{san_sang:true,co_the_ghi:true,co_the_tao_luot_ky:allowCreate,ly_do_khoa_tao_luot_ky:allowCreate?null:'Không đủ điều kiện tạo lượt ký mới.',hop_dong_hien_tai_id:hasContract?1:null,items:hasContract?[{...contract,id:0,luot_ky:1,so_hop_dong:'HP-OLD',trang_thai:'CHO_HOC_VIEN',teps:[]},contract]:[]}}})
      if(path.endsWith('/thanh-toan'))return route.fulfill(readError?{status:503,json:{message:'Không tải được dữ liệu thử nghiệm.'}}:{json:{data:payment}})
      if(path.includes('/tep/')){
        downloads.push(path)
        if(fileError)return route.fulfill({status:403,json:{message:'Không có quyền truy cập.'}})
        if(path.endsWith('/3/0'))return route.fulfill({contentType:'image/png',body:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a2ioAAAAASUVORK5CYII=','base64')})
        // Minimal valid PDF, generated entirely in memory.
        const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] /Contents 4 0 R >>','<< /Length 0 >>\nstream\n\nendstream']
        let pdf='%PDF-1.4\n',offsets=[0]
        objects.forEach((obj,i)=>{offsets.push(Buffer.byteLength(pdf));pdf+=`${i+1} 0 obj\n${obj}\nendobj\n`})
        const xref=Buffer.byteLength(pdf)
        pdf+='xref\n0 5\n0000000000 65535 f \n'+offsets.slice(1).map(n=>String(n).padStart(10,'0')+' 00000 n \n').join('')+`trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`
        return route.fulfill({contentType:'application/pdf',body:pdf})
      }
      unexpected.push(path);return route.abort()
    })
    const open=async()=>{await page.goto(origin+'/__finance__?role='+role);await expect(page.getByRole('region',{name:'Tổng quan thanh toán'})).toContainText('6.500')}
    await open()
    const overview=page.getByRole('region',{name:'Tổng quan thanh toán'}),round=page.locator('.hp-signing-round').first()
    await expect(overview).toContainText('1.000');await expect(overview).toContainText('5.500')
    assert(Math.abs(Number(await overview.getByRole('progressbar').getAttribute('value'))-1000/6500*100)<0.001)
    assert((await overview.boundingBox()).y<(await page.getByRole('region',{name:'Hợp đồng',exact:true}).boundingBox()).y)
    await expect(page.getByRole('button',{name:'Tạo & gửi lượt ký mới',exact:true})).toHaveCount(0)
    await expect(page.getByText('Không đủ điều kiện tạo lượt ký mới.')).toHaveCount(0)
    await expect(page.locator('input[type=file]')).toHaveCount(0)
    await expect(round.locator('.hp-contract-document-row')).toHaveCount(3)
    await expect(round).not.toContainText('Lượt ký')
    await expect(page.locator('.hp-contract-title .is-green svg')).toHaveCount(1)
    // Completed signing hides creation even if backend permits a new round.
    allowCreate=true
    await page.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(round).toBeVisible()
    await expect(page.getByRole('button',{name:'Tạo & gửi lượt ký mới',exact:true})).toHaveCount(0)
    allowCreate=false
    await expect(page.getByRole('button',{name:'Tải lại',exact:true})).toHaveCount(1)
    await expect(page.getByRole('button',{name:'Tải lại thanh toán',exact:true})).toHaveCount(0)
    await expect(page.getByRole('button',{name:role==='STUDENT'?'Thanh toán ngay':'Xem hướng dẫn thanh toán',exact:true})).toHaveCount(1)
    await page.getByText('Lịch sử ký hợp đồng',{exact:true}).click()
    await expect(page.getByText('Hop-dong-HP-v1.pdf',{exact:true})).toBeVisible()
    const download=page.waitForEvent('download');await page.getByRole('button',{name:'Tải Hop-dong-HP-v1.pdf',exact:true}).click()
    assert.equal((await download).suggestedFilename(),'Hop-dong-HP-v1.pdf');assert.equal(downloads[0],'/api/ho-so-du-hoc/1/hop-dong/1/tep/1/0')
    await page.getByText('Lịch sử ký hợp đồng',{exact:true}).click()
    await round.getByRole('button',{name:'Xem trước Hop-dong-HP-v2.pdf',exact:true}).click()
    await expect(page.getByRole('dialog')).toBeVisible()
    await expect(page.getByRole('dialog').locator('iframe')).toHaveAttribute('src',/^blob:/)
    assert.equal(downloads.at(-1),'/api/ho-so-du-hoc/1/hop-dong/1/tep/2/0')
    await page.keyboard.press('Escape')
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(round.getByRole('button',{name:'Xem trước Hop-dong-HP-v2.pdf',exact:true})).toBeFocused()
    await page.getByText('Lịch sử ký hợp đồng',{exact:true}).click()
    await page.locator('.hp-contract-history-entry > summary').filter({hasText:'HP-OLD'}).click()
    await expect(page.locator('.hp-contract-history-entry[open]')).toContainText('Chưa có bản được công bố.')
    await page.getByText('Lịch sử ký hợp đồng',{exact:true}).click()
    await page.getByRole('button',{name:'Xem chi tiết biên nhận HP-128'}).click()
    await expect(page.getByText('REF-TEST-128',{exact:true})).toBeVisible()
    await expect(page.getByText('Biên nhận nội bộ HP, không phải hóa đơn pháp lý.',{exact:true})).toBeVisible()
    await page.getByRole('button',{name:'Xem chi tiết biên nhận HP-128'}).click()
    for(const width of [1440,820,390,320]) {
      await page.setViewportSize({width,height:1100})
      assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),role+' overflow '+width)
      const rows=await round.locator('.hp-contract-document-row').evaluateAll(nodes=>nodes.map(n=>{const r=n.getBoundingClientRect();return {x:r.x,y:r.y,bottom:r.bottom}}))
      assert(rows.every((r,i)=>i===0 || (Math.abs(r.x-rows[0].x)<1 && r.y>=rows[i-1].bottom)), 'Documents must be vertical rows')
      const meta=await round.locator('.hp-contract-current-meta > div').evaluateAll(nodes=>nodes.map(n=>{const r=n.getBoundingClientRect();return r.y+r.height/2}))
      assert(Math.abs(meta[0]-meta[1])<2,'Amount and completion time share a vertically centered row, including wrapped mobile text')
      if(width===1440) {
        const sizes=await page.locator('.hp-payment-stage').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().height))
        assert(Math.max(...sizes)-Math.min(...sizes)<2)
      }
      await page.evaluate(() => window.scrollTo(0,0))
      assert(await page.evaluate(()=>document.body.scrollWidth<=innerWidth+1),role+' body overflow '+width)
      await page.screenshot({path:output+role.toLowerCase()+'-'+width+'.png',fullPage:true})
    }
    await page.setViewportSize({width:1440,height:1100})
    const stage2=page.getByRole('region',{name:'Đợt 2 – Sau khi nhận Invoice',exact:true})
    await stage2.locator('summary').filter({hasText:/^Chi tiết thanh toán$/}).click()
    await expect(stage2.getByText('Vietcombank · 20/11/2026',{exact:true})).toBeVisible()
    assert.equal(await stage2.getByText('Báo giao dịch chưa nhận được webhook',{exact:true}).count(),role==='ADMIN'?1:0)
    payment.items[1].can_doi_soat=true;payment.cac_dot[1].trang_thai='CAN_KIEM_TRA'
    await page.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(stage2).toHaveClass(/is-orange/)
    await expect(page.getByRole('button',{name:/^(Thanh toán ngay|Xem hướng dẫn thanh toán)$/})).toHaveCount(0)
    await page.screenshot({path:output+role.toLowerCase()+'-reconciliation.png',fullPage:true})
    payment.items[1].can_doi_soat=false;payment.items[1].trang_thai='LOI';payment.cac_dot[1].trang_thai='LOI'
    await page.getByRole('button',{name:'Tải lại',exact:true}).click();await expect(stage2).toHaveClass(/is-red/)
    payment.da_thanh_toan_usd='6500';payment.con_lai_usd='0';payment.dot_tiep=null
    payment.items=[notice(1,'DA_THANH_TOAN'),notice(2,'DA_THANH_TOAN'),{...notice(3,'DA_THANH_TOAN'),usd:'4500'}]
    payment.cac_dot=payment.items.map(n=>({dot:n.dot,trang_thai:'DA_THANH_TOAN'}))
    await page.getByRole('button',{name:'Tải lại',exact:true}).click();await expect(overview.getByRole('progressbar')).toHaveAttribute('value','100')
    readError=true;await page.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(page.getByText('Không tải được thanh toán.',{exact:true})).toBeVisible();await expect(round).toBeVisible()
    readError=false
    contract.teps[1].files=[{name:'Hop-dong.docx',mime:'application/vnd.openxmlformats-officedocument.wordprocessingml.document'}]
    contract.teps[2].files=[{name:'Hoc-vien.png',mime:'image/png'}]
    await page.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(round.getByText('Hop-dong.docx',{exact:true})).toBeVisible()
    await expect(round.getByRole('button',{name:'Xem trước Hop-dong.docx',exact:true})).toHaveCount(0)
    await round.getByRole('button',{name:'Xem trước Hoc-vien.png',exact:true}).click()
    await expect(page.getByRole('dialog').getByRole('img')).toBeVisible()
    assert(await page.getByRole('dialog').getByRole('img').evaluate(img=>img.complete && img.naturalWidth===1))
    for(const width of [820,390,320]){await page.setViewportSize({width,height:800});assert(await page.getByRole('dialog').evaluate(el=>el.scrollWidth<=el.clientWidth+1))}
    await page.getByRole('dialog').getByRole('button',{name:'Đóng',exact:true}).click()
    fileError=true
    await round.getByRole('button',{name:'Xem trước Hoc-vien.png',exact:true}).click()
    await expect(page.getByRole('dialog').getByRole('alert')).toContainText('Không xem được file.')
    await page.getByRole('dialog').getByRole('button',{name:'Đóng',exact:true}).click()
    fileError=false
    readError=false;contract.trang_thai='CHO_HOC_VIEN';allowCreate=true
    await page.getByRole('button',{name:'Tải lại',exact:true}).click();await expect(page.locator('.hp-contract-title')).toContainText('Chờ học viên ký')
    await expect(page.getByRole('button',{name:'Tạo & gửi lượt ký mới',exact:true})).toHaveCount(role==='ADMIN'?1:0)
    if(role==='ADMIN') {
      await page.getByRole('button',{name:'Tạo & gửi lượt ký mới',exact:true}).click()
      await expect(page.getByRole('dialog')).toBeVisible();await page.keyboard.press('Escape');await expect(page.getByRole('dialog')).toHaveCount(0)
      hasContract=false;await page.getByRole('button',{name:'Tải lại',exact:true}).click()
      await page.getByRole('button',{name:'Tạo và gửi hợp đồng',exact:true}).click()
      for(const width of [1440,390,320]) {await page.setViewportSize({width,height:800});assert(await page.getByRole('dialog').evaluate(el=>el.scrollWidth<=el.clientWidth+1));await page.screenshot({path:output+'create-modal-'+width+'.png',fullPage:true})}
      await page.getByRole('button',{name:'Đóng form hợp đồng'}).click()
    }
    assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
    await page.close()
  }
})
