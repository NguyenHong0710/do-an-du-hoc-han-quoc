// Controlled frontend simulation. No real bank, SePay account or backend connection.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { expect } from 'playwright/test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('QR warning stays at restricted payment only for all roles', async () => {
  const root = fileURLToPath(new URL('../', import.meta.url)), entry = 'virtual:hp-qr-notice-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-qr-notice-test',
    plugins: [react(), {
      name: 'payments-fixture',
      resolveId(id) { if (id === entry) return '\0' + id },
      load(id) {
        if (id !== '\0' + entry) return
        return "import React from 'react'; import {createRoot} from 'react-dom/client'; import {AuthContext} from '/src/components/AuthContext.js'; import Panel from '/src/pages/contracts/ThanhToanPanel.jsx'; import api from '/src/api/client.js'; import 'bootstrap/dist/css/bootstrap.min.css'; import '/src/pages/contracts/hop-dong.css'; api.defaults.baseURL='/api'; const role=new URLSearchParams(location.search).get('role'); const h=React.createElement; createRoot(document.getElementById('root')).render(h(AuthContext.Provider,{value:{user:{role}}},h('main',{style:{padding:16},className:'hp-contract'},h(Panel,{hoSoId:1}))));"
      },
      configureServer(vite) {
        vite.middlewares.use('/__payments__', async (_req, res, next) => {
          try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__payments__', '<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/' + entry + '"></script></body></html>')) }
          catch (e) { next(e) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try {
    await server.listen()
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const origin = 'http://127.0.0.1:' + server.httpServer.address().port

    for(const role of ['ADMIN','STAFF','STUDENT']) {
      const context=await browser.newContext();const page=await context.newPage();
      const errors=[],unexpected=[];page.on('pageerror',e=>errors.push(e.message));
      let notice=null,enabled=true,cap=false;
      await context.route('**/*',r=>{
        const u=new URL(r.request().url());
        if(u.origin!==origin)return r.abort();
        if(!u.pathname.startsWith('/api/'))return r.continue();
        if(u.pathname!=='/api/ho-so-du-hoc/1/thanh-toan'||r.request().method()!=='GET'){unexpected.push(u.pathname);return r.abort()}
        return r.fulfill({json:{data:{san_sang:true,enabled,cap_qr_moi:cap,mode:'live',co_the_ghi:false,hop_dong_id:notice?1:null,dot_tiep:1,items:notice?[notice]:[],cac_dot:[],khoan_thu:[]}}});
      });
      const open=async()=>{await page.goto(origin+'/__payments__?role='+role);await expect(page.getByText('Lịch sử thanh toán',{exact:true})).toBeVisible()};
      const warning=page.getByText('Tạm ngừng cấp QR. Nếu đã chuyển tiền, chờ HP đối soát; không chuyển thêm.',{exact:true});
      const pay=page.getByRole('button',{name:role==='STUDENT'?'Thanh toán ngay':'Xem hướng dẫn thanh toán',exact:true});
      await open();await expect(warning).toHaveCount(0);await expect(page.getByText(/HP đang tạm ngừng cấp QR mới/)).toHaveCount(0);
      notice={id:1,dot:1,lan:1,trang_thai:'CHO_THANH_TOAN',co_the_thanh_toan:true,usd:'1000',vnd:'26000000'};
      await open();await expect(warning).toBeVisible();await expect(page.locator('.hp-payment-stage').first()).toContainText('Tạm ngừng cấp QR');await expect(pay).toHaveCount(0);
      cap=true;await open();await expect(warning).toHaveCount(0);await expect(pay).toBeEnabled();
      notice.co_the_thanh_toan=false;await open();await expect(warning).toBeVisible();await expect(pay).toHaveCount(0);
      notice.trang_thai='DA_THANH_TOAN';cap=false;await open();await expect(warning).toHaveCount(0);await expect(pay).toHaveCount(0);
      notice=null;enabled=false;await open();await expect(warning).toHaveCount(0);
      assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[]);await context.close();
    }
  } finally {await browser?.close();await server.close()}
})
