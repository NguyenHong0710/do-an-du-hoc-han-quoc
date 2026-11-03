import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'
import { fileURLToPath } from 'node:url'
test('pause hides QR but keeps polling; separate acceptance requires human MB confirmation', async () => {
  const root=fileURLToPath(new URL('../',import.meta.url)), entry='virtual:intake-test.jsx'
  const server=await createServer({root,configFile:false,plugins:[react(),{
    name:'intake-fixture',resolveId(id){if(id===entry)return '\0'+id},
    load(id){if(id!=='\0'+entry)return;return [
      "import React from 'react';import {createRoot} from 'react-dom/client';",
      "import {AuthContext} from '/src/components/AuthContext.js';import Panel from '/src/pages/contracts/ThanhToanPanel.jsx';",
      "import Acceptance from '/src/pages/contracts/SePayAcceptance.jsx';",
      "createRoot(document.getElementById('root')).render(React.createElement(React.Fragment,null,React.createElement(AuthContext.Provider,{value:{user:{role:'STUDENT'}}},React.createElement(Panel,{hoSoId:2})),React.createElement(Acceptance)));",
    ].join('\n')},
    configureServer(vite){vite.middlewares.use('/__intake__',async(_req,res,next)=>{try{
      res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml('/__intake__','<html><body><div id="root"></div><script type="module" src="/@id/'+entry+'"></script></body></html>'))
    }catch(e){next(e)}})},
  }],server:{host:'127.0.0.1',port:0,hmr:false}})
  let browser
  try {
    await server.listen();browser=await chromium.launch({channel:'msedge',headless:true})
    const context=await browser.newContext(),page=await context.newPage(),origin='http://127.0.0.1:'+server.httpServer.address().port
    const base='/api/ho-so-du-hoc/2/thanh-toan'
    let paused=false,paid=false,probeState='CHO_WEBHOOK',reads=0,confirms=0,created=false
    const unexpected=[],errors=[]
    page.on('pageerror',e=>errors.push(e.message))
    const notice=()=>({id:1,dot:1,trang_thai:paid?'DA_THANH_TOAN':'CHO_THANH_TOAN',co_the_thanh_toan:!paused&&!paid,
      usd:'1000',vnd:'26000000',ma_thanh_toan:'HPT00123456'})
    await context.route('**/*',route=>{
      const req=route.request(),url=new URL(req.url())
      if(url.origin!==origin){unexpected.push('external');return route.abort()}
      if(!url.pathname.startsWith('/api/'))return route.continue()
      if(url.pathname===base){reads++;return route.fulfill({json:{data:{san_sang:true,enabled:true,cap_qr_moi:!paused,
        mode:'simulation',dot_tiep:1,tong_usd:'4500',da_thanh_toan_usd:paid?'1000':'0',items:[notice()]}}})}
      if(url.pathname===base+'/1/checkout')return route.fulfill({json:{data:{...notice(),qr_text:'HP-SYNTHETIC-NOT-A-BANK-QR'}}})
      if(url.pathname==='/api/thanh-toan/nghiem-thu'&&req.method()==='GET')return route.fulfill({json:{data:{enabled:true,mode:'simulation',intake:{open:false},items:created?[{
        id:1,ma:'HPK00000001',moi_truong:'simulation',vnd:'5000',tai_khoan:'000000000000',gateway:'MBBank',
        het_han_luc:'2026-11-02 10:00:00',trang_thai:probeState,giao_dich:probeState==='CHO_WEBHOOK'?[]:[{id:8,provider_id:'99',bank_reference:'SYN-MB-REF',vnd:'5000',ly_do:'ACCEPTANCE_ONLY'}],
      }]:[]}}})
      if(url.pathname==='/api/thanh-toan/nghiem-thu'&&req.method()==='POST'){
        assert.equal(req.postDataJSON().xac_nhan_khoan_rieng,true);created=true;return route.fulfill({status:201,json:{data:{}}})
      }
      if(url.pathname==='/api/thanh-toan/nghiem-thu/1/xac-minh-mb'&&req.method()==='POST'){
        const d=req.postDataJSON();assert.equal(d.bank_reference,'SYN-MB-REF');assert.equal(d.da_thay_tien_mb,true)
        confirms++;probeState='DA_XAC_MINH_MB';return route.fulfill({json:{data:{}}})
      }
      unexpected.push(req.method()+' '+url.pathname);return route.abort()
    })
    await page.clock.install({time:new Date('2026-11-02T01:00:00Z')})
    await page.clock.pauseAt(new Date('2026-11-02T01:00:01Z'))
    await page.goto(origin+'/__intake__')
    const creation=page.getByRole('region',{name:'Nghiệm thu SePay'})
    await creation.getByLabel('Tôi đã được phép lập khoản nghiệm thu riêng.').check()
    await creation.getByRole('button',{name:'Lập khoản nghiệm thu 5.000 VNĐ'}).click()
    await creation.getByText('Chờ webhook',{exact:true}).waitFor()
    assert.equal(created,true)

    await page.getByRole('button',{name:'Thanh toán ngay',exact:true}).click()
    const qr=page.getByRole('region',{name:'QR thanh toán'})
    await qr.getByRole('img').waitFor()
    paused=true
    await page.clock.runFor(10000)
    await page.getByText('HP đang tạm ngừng cấp QR mới.',{exact:false}).waitFor()
    assert.equal(await qr.getByRole('img').count(),0)
    const before=reads
    paid=true;probeState='DA_NHAN_WEBHOOK'
    await page.clock.runFor(30000)
    await page.getByText('Thanh toán thành công',{exact:true}).first().waitFor()
    assert.ok(reads>before,'Paused pending payment stopped polling')
    const acceptance=page.getByRole('region',{name:'Nghiệm thu SePay'})
    await acceptance.getByText('Đã nhận webhook hợp lệ — chờ xác nhận tiền vào MB').waitFor()
    assert.equal(confirms,0)
    await acceptance.getByLabel('Mã tham chiếu trên MB').fill('SYN-MB-REF')
    await acceptance.getByLabel('Căn cứ đã kiểm tra tiền vào MB').fill('Synthetic MB statement checked by test only')
    await acceptance.getByLabel('Tôi đã thấy đúng 5.000 VNĐ vào tài khoản MB nhận đã cấu hình.').check()
    await acceptance.getByRole('button',{name:'Xác nhận đã kiểm tra MB'}).click()
    await acceptance.getByText('Đã xác minh tiền vào MB',{exact:true}).waitFor()
    assert.equal(confirms,1);assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
  } finally {await browser?.close();await server.close()}
})
