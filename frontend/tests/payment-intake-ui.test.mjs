import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'
import { fileURLToPath } from 'node:url'
test('pause hides QR but keeps polling without the retired acceptance screen', async () => {
  const root=fileURLToPath(new URL('../',import.meta.url)), entry='virtual:intake-test.jsx'
  const server=await createServer({root,configFile:false,plugins:[react(),{
    name:'intake-fixture',resolveId(id){if(id===entry)return '\0'+id},
    load(id){if(id!=='\0'+entry)return;return [
      "import React from 'react';import {createRoot} from 'react-dom/client';",
      "import {AuthContext} from '/src/components/AuthContext.js';import Panel from '/src/pages/contracts/ThanhToanPanel.jsx';",
      "createRoot(document.getElementById('root')).render(React.createElement(AuthContext.Provider,{value:{user:{role:'STUDENT'}}},React.createElement(Panel,{hoSoId:2})));",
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
    let paused=false,paid=false,reads=0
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
      unexpected.push(req.method()+' '+url.pathname);return route.abort()
    })
    await page.clock.install({time:new Date('2026-11-02T01:00:00Z')})
    await page.clock.pauseAt(new Date('2026-11-02T01:00:01Z'))
    await page.goto(origin+'/__intake__')
    await page.getByRole('button',{name:'Thanh toán ngay',exact:true}).click()
    const qr=page.getByRole('region',{name:'QR thanh toán'})
    await qr.getByRole('img').waitFor()
    paused=true
    await page.clock.runFor(10000)
    await page.getByText('HP đang tạm ngừng cấp QR mới.',{exact:false}).waitFor()
    assert.equal(await qr.getByRole('img').count(),0)
    const before=reads
    paid=true
    await page.clock.runFor(30000)
    await page.getByText('Thanh toán thành công',{exact:true}).first().waitFor()
    assert.ok(reads>before,'Paused pending payment stopped polling')
    assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
  } finally {await browser?.close();await server.close()}
})
