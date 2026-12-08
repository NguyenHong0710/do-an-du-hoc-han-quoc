// Real React panel with a controlled clock and intercepted APIs; no database or bank traffic.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('payment polling in React: idle, source events, QR, hidden tab, resume, paid and unmount', { timeout: 60000 }, async () => {
  const root = fileURLToPath(new URL('../', import.meta.url)), entry = 'virtual:polling-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-payment-polling-test',
    plugins: [react(), {
      name: 'polling-fixture',
      resolveId(id) { if (id === entry) return '\0' + id },
      load(id) {
        if (id !== '\0' + entry) return
        return `import React from 'react'; import {createRoot} from 'react-dom/client';
          import {AuthContext} from '/src/components/AuthContext.js'; import Panel from '/src/pages/contracts/ThanhToanPanel.jsx';
          import api from '/src/api/client.js'; api.defaults.baseURL='/api';
          const root=createRoot(document.getElementById('root'));
          window.disposePanel=()=>root.unmount();
          const h=React.createElement;
          root.render(h(React.StrictMode,null,h(AuthContext.Provider,{value:{user:{role:'STUDENT'}}},h(Panel,{hoSoId:2}))));`
      },
      configureServer(vite) {
        vite.middlewares.use('/__polling__', async (_req, res, next) => {
          try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__polling__', `<html><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) }
          catch (e) { next(e) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try {
    await server.listen()
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const context = await browser.newContext(), page = await context.newPage()
    const origin = 'http://127.0.0.1:' + server.httpServer.address().port
    const endpoint = '/api/ho-so-du-hoc/2/thanh-toan', errors = [], unexpected = []
    let reads = 0, enabled = false, state = 'CHO_THANH_TOAN'
    const notice = () => ({ id: 1, dot: 1, trang_thai: state, co_the_thanh_toan: true, usd: '1000', vnd: '26000000', ma_thanh_toan: 'HPT00123456' })
    page.on('pageerror', e => errors.push(e.message))
    await context.route('**/*', route => {
      const req = route.request(), url = new URL(req.url())
      if (url.origin !== origin) { unexpected.push('external'); return route.abort() }
      if (!url.pathname.startsWith('/api/')) return route.continue()
      if (url.pathname === endpoint && req.method() === 'GET') {
        reads++
        return route.fulfill({ json: { data: { san_sang: true, enabled, mode: 'sandbox', dot_tiep: 1,
          tong_usd: '4500', da_thanh_toan_usd: state === 'DA_THANH_TOAN' ? '1000' : '0', con_lai_usd: '3500', items: [notice()] } } })
      }
      if (url.pathname === endpoint + '/1/checkout') return route.fulfill({ json: { data: { ...notice(), qr_text: 'HP-SEPAY-SIMULATION:HPT00123456' } } })
      unexpected.push(req.method() + ' ' + url.pathname); return route.abort()
    })
    await page.clock.install({ time: new Date('2026-11-01T00:00:00Z') })
    await page.clock.pauseAt(new Date('2026-11-01T00:00:01Z'))
    await page.goto(origin + '/__polling__')
    await page.getByText('Thanh toán đang tắt trên môi trường này.').waitFor()
    assert.equal(reads, 1, 'StrictMode cleanup must prevent a second network read')
    await page.clock.runFor(300000); assert.equal(reads, 1, 'disabled must remain idle')
    enabled = true
    const changed = id => page.evaluate(id => window.dispatchEvent(new CustomEvent('ho-so:nguon-thay-doi', { detail: id })), id)
    await changed('3'); await page.clock.runFor(1000); assert.equal(reads, 1)
    await changed('2'); await changed('2')
    await page.clock.runFor(100)
    await page.getByRole('button', { name: 'Thanh toán ngay', exact: true }).waitFor()
    assert.equal(reads, 2, 'same dossier events coalesce')
    await page.getByRole('button', { name: 'Thanh toán ngay', exact: true }).click()
    const qr = page.getByRole('region', { name: 'QR thanh toán' })
    await qr.getByRole('img').waitFor()
    await page.clock.runFor(9999); assert.equal(reads, 2)
    const polled = page.waitForResponse(r => new URL(r.url()).pathname === endpoint)
    await page.clock.runFor(1); await polled; assert.equal(reads, 3)
    // Browser visibility is explicitly emulated; lifecycle/abort are also tested with deferred transports.
    await page.evaluate(() => {
      Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'hidden' })
      document.dispatchEvent(new Event('visibilitychange'))
    })
    await page.evaluate(() => { window.paymentEvents = 0; window.addEventListener('ho-so:nguon-thay-doi', () => window.paymentEvents++) })
    state = 'DA_THANH_TOAN'
    await page.clock.runFor(300000); assert.equal(reads, 3)
    await page.evaluate(() => {
      Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'visible' })
      document.dispatchEvent(new Event('visibilitychange')); window.dispatchEvent(new Event('focus'))
    })
    await page.clock.runFor(100)
    await qr.getByText('Thanh toán thành công', { exact: true }).waitFor()
    assert.equal(reads, 4); assert.equal(await qr.getByRole('img').count(), 0)
    // Broadcast the changed payment to other panels without reloading this already-current poller.
    await page.clock.runFor(300000); assert.equal(reads, 4)
    assert.equal(await page.evaluate(() => window.paymentEvents), 1)
    await page.evaluate(() => window.disposePanel())
    await changed('2'); await page.clock.runFor(300000); assert.equal(reads, 4)
    assert.deepEqual(errors, []); assert.deepEqual(unexpected, [])
  } finally { await browser?.close(); await server.close() }
})
