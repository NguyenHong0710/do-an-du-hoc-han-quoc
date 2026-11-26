// Real shared React timeline/payment panels, intercepted APIs only. No bank or database.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('Admin, Staff and Student see automatic reception, preserved QR/history and no removed sections', { timeout: 120000 }, async () => {
  const root = fileURLToPath(new URL('../', import.meta.url)), entry = 'virtual:reception-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-reception-test',
    plugins: [react(), {
      name: 'reception-fixture',
      resolveId(id) { if (id === entry) return '\0' + id },
      load(id) {
        if (id !== '\0' + entry) return
        return "import React from 'react'; import {createRoot} from 'react-dom/client'; import {MemoryRouter} from 'react-router-dom'; import {AuthContext} from '/src/components/AuthContext.js'; import Timeline from '/src/pages/timeline/TienDoHoSoPanel.jsx'; import {useDossierProgress} from '/src/pages/admin/useDossierProgress.js'; import {DossierTimeline} from '/src/pages/admin/HoSoProgress.jsx'; import HopDongPanel from '/src/pages/contracts/HopDongPanel.jsx'; import api from '/src/api/client.js'; api.defaults.baseURL='/api'; const h=React.createElement; const role=new URLSearchParams(location.search).get('role'); function Admin(){const progress=useDossierProgress(1); const [contract,setContract]=React.useState(false); return h(React.Fragment,null,h('button',{role:'tab',onClick:()=>setContract(false)},'Tiến độ'),h('button',{role:'tab',onClick:()=>setContract(true)},'Hợp đồng & Thanh toán'),h('div',{hidden:contract},h(DossierTimeline,{hoSoId:1,progress})),contract&&h(HopDongPanel,{hoSoId:1}));} createRoot(document.getElementById('root')).render(h(MemoryRouter,null,h(AuthContext.Provider,{value:{user:{role}}},role==='ADMIN'?h(Admin):h(Timeline,{hoSoId:1}))));"
      },
      configureServer(vite) {
        vite.middlewares.use('/__reception__', async (_req,res,next) => {
          try { res.setHeader('Content-Type','text/html'); res.end(await vite.transformIndexHtml('/__reception__','<html><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>')) }
          catch(e) { next(e) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try {
    await server.listen()
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const origin = 'http://127.0.0.1:'+server.httpServer.address().port
    for (const role of ['ADMIN','STAFF','STUDENT']) {
      const context = await browser.newContext(), page = await context.newPage()
      page.setDefaultTimeout(10000)
      let paid = false, signed = false, timelineReads = 0
      const unexpected = [], errors = []
      page.on('pageerror', e => errors.push(e.message))
      const notice = () => ({ id:1,dot:1,trang_thai:paid?'DA_THANH_TOAN':'CHO_THANH_TOAN',co_the_thanh_toan:!paid,usd:'1000',vnd:'26000000',ma_thanh_toan:'HPT00123456' })
      const timeline = () => ({
        items: ['TIEP_NHAN_HO_SO','TU_VAN_CHON_TRUONG','CHUAN_BI_XU_LY_GIAY_TO','NOP_HO_SO_TRUONG'].map((code,i) => ({
          id:i+1,ma_giai_doan:code,ten_giai_doan:i===0?'Tiếp nhận hồ sơ':code,thu_tu:i+1,buoc_con:[],canh_bao:[],
          trang_thai_hieu_luc:i===0&&paid&&signed?'COMPLETED':'NOT_STARTED',phan_tram:i===0&&paid&&signed?100:0,
          cach_xac_dinh:i===0&&paid&&signed?'TU_THANH_TOAN':'THU_CONG',can_cap_nhat:false,
        })),
        tong_hop:{so_giai_doan_hoan_thanh:paid&&signed?1:0,so_giai_doan_ap_dung:4,phan_tram:paid&&signed?25:0},
        ho_so:{id:1,ma_ho_so:'FIXTURE',ho_ten:'Học viên thử nghiệm',trang_thai:'DANG_XU_LY'},
        giay_to:{items:[],so_hoan_thanh:0,so_ap_dung:0,so_mien:0},dang_ky_truong:{items:[]},
        quyen:{can_cap_nhat:false,t2_san_sang:true},canh_bao:[],
      })
      await context.route('**/*', route => {
        const req=route.request(),url=new URL(req.url()),path=url.pathname
        if(url.origin!==origin) { unexpected.push('external'); return route.abort() }
        if(!path.startsWith('/api/')) return route.continue()
        if(req.method()!=='GET') { unexpected.push(req.method()+' '+path); return route.abort() }
        if(path.endsWith('/tien-do')) { timelineReads++; return route.fulfill({json:{data:timeline()}}) }
        if(path.endsWith('/hop-dong')) return route.fulfill({json:{data:{san_sang:true,items:[],co_the_ghi:false}}})
        if(path.endsWith('/thanh-toan')) return route.fulfill({json:{data:{san_sang:true,enabled:true,mode:'simulation',hop_dong_id:10,
          items:[notice()],cac_dot:[1,2,3].map(dot=>({dot,trang_thai:dot===1&&paid?'DA_THANH_TOAN':'CHO_THANH_TOAN'})),
          dot_tiep:paid?2:1,tong_usd:'4500',da_thanh_toan_usd:paid?'1000':'0',con_lai_usd:paid?'3500':'4500',
          khoan_thu:paid?[{id:1,dot:1,vnd:'26000000',usd:'1000',ma_thanh_toan:'HPT00123456'}]:[],
        }}})
        if(path.endsWith('/checkout')) return route.fulfill({json:{data:{...notice(),qr_text:'HP-SEPAY-SIMULATION:HPT00123456'}}})
        unexpected.push(path);return route.abort()
      })
      await page.clock.install({time:new Date('2026-11-18T00:00:00Z')})
      await page.clock.pauseAt(new Date('2026-11-18T00:00:01Z'))
      await page.goto(origin+'/__reception__?role='+role)
      const first = page.locator('.timeline-stage').first()
      await first.getByText('Chưa bắt đầu',{exact:true}).waitFor()
      await page.clock.runFor(30000)
      await first.getByText('Chưa bắt đầu',{exact:true}).waitFor()
      await page.getByRole('tab',{name:'Hợp đồng & Thanh toán',exact:true}).click()
      await page.getByRole('heading',{name:'Đợt 1 · Đặt cọc',exact:true}).waitFor()
      for (const label of ['Đối soát giao dịch (Admin)','Hỗ trợ thanh toán']) assert.equal(await page.getByText(label,{exact:true}).count(),0)
      for (const dot of [2,3]) await page.getByRole('heading',{name:'Đợt '+dot,exact:true}).waitFor()
      await page.getByRole('button',{name:role==='STUDENT'?'Thanh toán ngay':'Xem hướng dẫn thanh toán',exact:true}).click()
      const qr=page.getByRole('region',{name:'QR thanh toán',exact:true})
      await qr.getByRole('img').waitFor()
      paid=true
      await page.clock.runFor(10000)
      await qr.getByText('Thanh toán thành công',{exact:true}).waitFor()
      assert.equal(await qr.getByRole('img').count(),0)
      await page.getByText('Lịch sử thanh toán đã xác nhận',{exact:true}).click()
      await page.getByText('Biên nhận HP-1 · Đã xác nhận · Đợt 1',{exact:true}).waitFor()
      await page.getByRole('tab',{name:'Tiến độ',exact:true}).click()
      await first.getByText('Chưa bắt đầu',{exact:true}).waitFor()
      signed=true
      await page.clock.runFor(30000)
      await first.getByText('Đã tiếp nhận hồ sơ',{exact:true}).waitFor()
      assert.equal(await page.locator('.timeline-stage-COMPLETED').count(),1)
      await first.locator('summary').click()
      await first.getByText(/Đã hoàn tất ký hợp đồng và xác nhận thanh toán đợt 1/).waitFor()
      const settled=timelineReads
      await page.clock.runFor(60000)
      assert.equal(timelineReads,settled,'Reception polling stops once complete')
      await page.evaluate(()=>window.dispatchEvent(new CustomEvent('ho-so:nguon-thay-doi',{detail:'1'})))
      await first.getByText('Đã tiếp nhận hồ sơ',{exact:true}).waitFor()
      assert.equal(await page.locator('.timeline-stage-COMPLETED').count(),1)
      assert.deepEqual(unexpected,[]);assert.deepEqual(errors,[])
      await context.close()
    }
  } finally { await browser?.close();await server.close() }
})
