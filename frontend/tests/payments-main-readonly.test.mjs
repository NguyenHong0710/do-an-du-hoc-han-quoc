import { test } from 'node:test'
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { fileURLToPath } from 'node:url'
import { mkdir, writeFile } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('payment UI against main MariaDB and real Laravel GET routes, read-only', { skip: process.env.HP_VERIFY_MAIN_READONLY !== '1' }, async () => {
  const root = fileURLToPath(new URL('../', import.meta.url)), entry = 'virtual:hp-main-readonly.jsx'
  const backend = fileURLToPath(new URL('../../backend/', import.meta.url))
  const child = spawn('php', ['tests/Support/payment-main-readonly.php'], { cwd: backend, env: { ...process.env, HP_VERIFY_MAIN_READONLY: '1' }, windowsHide: true })
  const lines = createInterface({ input: child.stdout })[Symbol.asyncIterator]()
  let stderr = '', browser, server
  child.stderr.on('data', chunk => { stderr += chunk.toString() })
  let chain = Promise.resolve()
  const request = input => {
    const result = chain.then(async () => {
      child.stdin.write(JSON.stringify(input) + '\n')
      const line = await lines.next()
      assert.equal(line.done, false, 'Read-only PHP bridge ended: ' + stderr)
      return JSON.parse(line.value)
    })
    chain = result.catch(() => {})
    return result
  }
  try {
    const first = await lines.next()
    assert.equal(first.done, false, 'Bridge must boot: ' + stderr)
    const metadata = JSON.parse(first.value)
    assert.equal(metadata.database, 'du_hoc_han_quoc'); assert.equal(Number(metadata.port), 33319)
    assert.equal(metadata.mode, 'disabled'); assert.equal(metadata.live_approved, false)
    assert.equal(metadata.migrations.length, 2); assert.match(metadata.rounding_check, /round\(/i)
    assert.equal(metadata.payment_notification_fk, 'lich_su_thanh_toan')
    server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-main-payment-readonly',
      plugins: [react(), {
        name: 'main-readonly-panel', resolveId(id) { if (id === entry) return '\0' + id },
        load(id) {
          if (id !== '\0' + entry) return
          return `import React from 'react'; import {createRoot} from 'react-dom/client'; import {AuthContext} from '/src/components/AuthContext.js'; import Panel from '/src/pages/contracts/ThanhToanPanel.jsx'; import api from '/src/api/client.js'; import 'bootstrap/dist/css/bootstrap.min.css'; import '/src/pages/contracts/hop-dong.css'; api.defaults.baseURL='/api'; const role=new URLSearchParams(location.search).get('role'); const h=React.createElement; createRoot(document.getElementById('root')).render(h(AuthContext.Provider,{value:{user:{role}}},h('main',{style:{padding:16},className:'hp-contract'},h(Panel,{hoSoId:${metadata.dossier}}))));`
        },
        configureServer(vite) {
          vite.middlewares.use('/__readonly__', async (_req, res, next) => {
            try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__readonly__', `<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) }
            catch (e) { next(e) }
          })
        },
      }], server: { host: '127.0.0.1', port: 0, hmr: false } })
    await server.listen()
    const origin = 'http://127.0.0.1:' + server.httpServer.address().port
    const evidence = fileURLToPath(new URL('../../audits/payments-deploy-20261031/ui/', import.meta.url))
    await mkdir(evidence, { recursive: true })
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const checks = []
    for (const role of ['ADMIN', 'STAFF', 'STUDENT']) {
      const context = await browser.newContext({ viewport: { width: 1280, height: 1000 } })
      const page = await context.newPage(), errors = [], unexpected = [], responses = []
      page.on('pageerror', error => errors.push(error.message))
      await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url())
        if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
        if (!url.pathname.startsWith('/api/')) return route.continue()
        assert.equal(req.method(), 'GET')
        const result = await request({ role, method: req.method(), url: url.pathname })
        responses.push({ url: url.pathname, status: result.status })
        return route.fulfill({ status: result.status, body: result.body, contentType: 'application/json' })
      })
      await page.goto(origin + '/__readonly__?role=' + role)
      await page.getByText('Thanh toán đang tắt trên môi trường này.', { exact: true }).waitFor()
      assert.equal(await page.getByRole('button', { name: 'Thanh toán ngay', exact: true }).count(), 0)
      assert.equal(await page.getByRole('img').count(), 0)
      assert.equal(await page.getByRole('button', { name: 'Xem trước số tiền', exact: true }).count(), 0)
      if (role === 'ADMIN') {
        await page.getByText('Đối soát giao dịch (Admin)', { exact: true }).click()
        await page.getByText('Trang 1/1', { exact: false }).waitFor()
      } else assert.equal(await page.getByText('Đối soát giao dịch (Admin)', { exact: true }).count(), 0)
      for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 1000 })
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
        await page.screenshot({ path: `${evidence}/${role}-${width}.png`, fullPage: true })
      }
      const base = `/api/ho-so-du-hoc/${metadata.dossier}/thanh-toan`
      assert.equal((await request({ role, method: 'GET', url: base + '/1/checkout' })).status, 503)
      assert.equal((await request({ role, method: 'GET', url: base + '/doi-soat' })).status, role === 'ADMIN' ? 200 : 403)
      assert.deepEqual(errors, []); assert.deepEqual(unexpected, [])
      assert.ok(responses.every(r => r.status === 200))
      checks.push({ role, api: responses, no_qr: true, no_writes: true, responsive: true })
      await context.close()
    }
    await writeFile(evidence + '/result.json', JSON.stringify({ ...metadata, checks }, null, 2))
    assert.equal(stderr, '')
  } finally {
    await browser?.close(); await server?.close(); child.stdin.end(); child.kill()
  }
})
