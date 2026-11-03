// Real Laravel routes + real React, a single disposable SQLite :memory: database.
// Bank receipt simulation calls a local service in PHP; no SePay request or webhook replay.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { fileURLToPath } from 'node:url'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('real React and Laravel: signing, support, three receipts, filters and zero debt in memory', { timeout: 180000 }, async () => {
  const root = fileURLToPath(new URL('../', import.meta.url)), backend = fileURLToPath(new URL('../../backend/', import.meta.url))
  const child = spawn('php', ['vendor/phpunit/phpunit/phpunit', 'tests/Browser/PaymentBrowserBridge.php', '--no-progress', '--colors=never'], {
    cwd: backend, env: { ...process.env, HP_BROWSER_MEMORY: '1' }, windowsHide: true,
  })
  const lines = createInterface({ input: child.stdout })[Symbol.asyncIterator]()
  let stderr = '', browser, server
  child.stderr.on('data', chunk => { stderr += chunk.toString() })
  async function next() {
    for (;;) {
      const line = await lines.next()
      assert.equal(line.done, false, 'PHP memory bridge stopped: ' + stderr)
      const start = line.value.indexOf('HPJSON:')
      if (start >= 0) return JSON.parse(line.value.slice(start + 7))
    }
  }
  let chain = Promise.resolve()
  function request(input) {
    const result = chain.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); return next() })
    chain = result.catch(() => {})
    return result
  }
  try {
    const ready = await next()
    assert.equal(ready.database, ':memory:'); assert.equal(ready.mode, 'simulation')
    const entry = 'virtual:hp-memory-e2e.jsx'
    server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-memory-e2e', plugins: [react(), {
      name: 'hp-memory-e2e', resolveId(id) { if (id === entry) return '\0' + id },
      load(id) {
        if (id !== '\0' + entry) return
        return "import React from 'react'; import {createRoot} from 'react-dom/client'; import {MemoryRouter} from 'react-router-dom'; import {AuthContext} from '/src/components/AuthContext.js'; import Contracts from '/src/pages/contracts/HopDongPanel.jsx'; import Debt from '/src/pages/admin/CongNoThanhToan.jsx'; import api from '/src/api/client.js'; import 'bootstrap/dist/css/bootstrap.min.css'; import '/src/pages/contracts/hop-dong.css'; api.defaults.baseURL='/api'; const p=new URLSearchParams(location.search),h=React.createElement; createRoot(document.getElementById('root')).render(h(MemoryRouter,null,h(AuthContext.Provider,{value:{user:{role:p.get('role')}}},h('main',{style:{padding:16}},p.has('debt')?h(Debt):h(Contracts,{hoSoId:1})))));"
      },
      configureServer(vite) { vite.middlewares.use('/__memory__', async (_req, res, next) => {
        try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__memory__', `<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) } catch (e) { next(e) }
      }) },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
    await server.listen()
    const origin = 'http://127.0.0.1:' + server.httpServer.address().port
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const context = await browser.newContext({ viewport: { width: 1280, height: 1000 }, permissions: ['clipboard-read', 'clipboard-write'] })
    const page = await context.newPage(), errors = [], unexpected = []
    page.setDefaultTimeout(15000); page.on('pageerror', e => errors.push(e.message)); page.on('dialog', d => d.accept())
    let role = 'ADMIN'
    await context.route('**/*', async route => {
      const req = route.request(), url = new URL(req.url())
      if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
      if (!url.pathname.startsWith('/api/')) return route.continue()
      let data = {}, files = []
      if (req.headers()['content-type']?.includes('multipart/form-data')) {
        const form = await new Response(req.postDataBuffer(), { headers: { 'Content-Type': req.headers()['content-type'] } }).formData()
        for (const [key, value] of form.entries()) {
          if (typeof value === 'string') data[key] = value
          else files.push({ name: value.name, base64: Buffer.from(await value.arrayBuffer()).toString('base64') })
        }
      } else if (req.postData()) data = req.postDataJSON()
      const response = await request({ method: req.method(), path: url.pathname.slice(4) + url.search, role, data, files })
      if (response.status >= 400) console.error('Memory API failure:', req.method(), url.pathname, response.status, response.body)
      await route.fulfill({ status: response.status, json: response.body })
    })
    async function open(as, debt = false) { role = as; await page.goto(`${origin}/__memory__?role=${as}${debt ? '&debt=1' : ''}`); await page.getByRole('heading', { name: debt ? 'Công nợ & giao dịch' : 'Hợp đồng & Thanh toán', exact: true }).waitFor() }
    const upload = { name: 'simulation.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\nMemory workflow contract') }
    await open('ADMIN')
    await page.getByText('Chưa có hợp đồng — chưa xác định công nợ.').waitFor()
    await page.locator('summary').filter({ hasText: /^Tạo & gửi hợp đồng$/ }).click()
    await page.getByLabel('Số hợp đồng', { exact: true }).fill('BROWSER-MEMORY-001')
    await page.getByLabel('Tổng giá trị USD').fill('4500')
    await page.getByLabel('File hợp đồng gửi cho học viên').setInputFiles(upload)
    await page.getByRole('button', { name: 'Tạo & gửi hợp đồng', exact: true }).click()
    await page.getByText(/BROWSER-MEMORY-001 · Lượt ký 1 · Chờ học viên ký/).waitFor()
    await open('STUDENT')
    await page.getByLabel('Tải lên: Hợp đồng học viên đã ký').setInputFiles(upload)
    await page.getByRole('button', { name: 'Tải bản mới lên', exact: true }).click()
    await page.getByText(/Chờ kiểm tra bản học viên ký/).first().waitFor()
    await open('STAFF')
    await page.getByRole('button', { name: 'Chấp nhận bản học viên ký', exact: true }).click()
    await page.getByText(/BROWSER-MEMORY-001 · Lượt ký 1 · Chờ HP ký/).waitFor()
    await page.getByLabel('Tải lên: Hợp đồng hoàn chỉnh hai bên đã ký').setInputFiles(upload)
    await page.getByRole('button', { name: 'Tải bản mới lên', exact: true }).click()
    await page.getByText(/BROWSER-MEMORY-001 · Lượt ký 1 · Chờ Admin xác nhận/).waitFor()
    await open('ADMIN')
    await page.getByRole('button', { name: 'Xác nhận hoàn tất ký hai bên', exact: true }).click()
    await page.getByText(/BROWSER-MEMORY-001 · Lượt ký 1 · Đã hoàn tất/).waitFor()
    for (const stage of [1, 2, 3]) {
      if (stage > 1) {
        const result = await request({ action: 'milestone', code: stage === 2 ? 'NHAN_INVOICE' : 'NHAN_VISA' })
        assert.equal(result.status, 200, JSON.stringify(result.body))
        await open('ADMIN')
      }
      await page.getByText(`Lập thông báo đợt ${stage}`, { exact: true }).click()
      await page.getByLabel('Tỷ giá bán USD/VNĐ Vietcombank').fill('26000')
      await page.getByLabel('Nguồn tham chiếu tỷ giá').fill('Dữ liệu giả lập trong bộ nhớ')
      await page.getByLabel('Thời điểm chốt tỷ giá').fill('2026-10-31T08:00')
      await page.getByRole('button', { name: 'Xem trước số tiền', exact: true }).click()
      await page.getByRole('button', { name: 'Xác nhận gửi thông báo', exact: true }).click()
      await page.getByRole('button', { name: 'Xem hướng dẫn thanh toán', exact: true }).waitFor()
      await page.getByRole('button', { name: 'Tải lại', exact: true }).click()
      await page.locator('summary').filter({ hasText: /^Tạo & gửi lượt ký mới$/ }).click()
      assert.equal(await page.getByRole('button', { name: 'Tạo & gửi lượt ký mới', exact: true }).isDisabled(), true)
      await open('STUDENT')
      await page.getByRole('button', { name: 'Thanh toán ngay', exact: true }).click()
      const qr = page.getByRole('region', { name: 'QR thanh toán' })
      await qr.getByRole('img').waitFor()
      await qr.getByRole('button', { name: 'Sao chép số tiền', exact: true }).click()
      await qr.getByText('Đã sao chép số tiền.').waitFor()
      assert.equal(await page.evaluate(() => navigator.clipboard.readText()), stage === 3 ? '65000000' : '26000000')
      if (stage === 1) {
        await page.locator('summary').filter({ hasText: /^Hỗ trợ thanh toán$/ }).click()
        await page.getByLabel('Mã giao dịch / tham chiếu ngân hàng').fill('MEMORY-HELP')
        await page.getByLabel('Nội dung cần hỗ trợ').fill('Nhờ HP kiểm tra thông tin chuyển khoản giả lập.')
        await page.getByRole('button', { name: 'Gửi yêu cầu hỗ trợ' }).click()
        await page.getByRole('heading', { name: /Mới tiếp nhận/ }).waitFor()
        assert.equal(await page.getByRole('button', { name: 'Lưu kết quả hỗ trợ' }).count(), 0)
        await open('ADMIN')
        await page.locator('summary').filter({ hasText: /^Hỗ trợ thanh toán$/ }).click()
        await page.getByLabel('Trạng thái xử lý').selectOption('DA_GIAI_QUYET')
        await page.getByLabel('Kết quả gửi học viên').fill('Đã kiểm tra thông tin, tiếp tục theo hướng dẫn thanh toán.')
        await page.getByRole('button', { name: 'Lưu kết quả hỗ trợ' }).click()
        await page.getByRole('heading', { name: /Đã giải quyết/ }).waitFor()
      }
      const bank = await request({ action: 'bank', stage })
      assert.equal(bank.status, 200, JSON.stringify(bank.body)); assert.equal(bank.body.receipts, stage)
      await open('STUDENT')
      await page.locator('summary').filter({ hasText: /^Lịch sử thanh toán đã xác nhận$/ }).click()
      await page.getByText(new RegExp(`Biên nhận HP-.*Đã xác nhận · Đợt ${stage}`)).waitFor()
      assert.equal(await page.getByRole('button', { name: 'Thanh toán ngay', exact: true }).count(), 0)
    }
    const summary = page.locator('dl').filter({ hasText: 'Tổng hợp đồng' })
    assert.match(await summary.innerText(), /Còn lại\s+0 USD/)
    const evidence = fileURLToPath(new URL('../../audits/payments-20261101/', import.meta.url))
    await mkdir(evidence, { recursive: true })
    await page.setViewportSize({ width: 390, height: 844 })
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
    await page.screenshot({ path: `${evidence}/student-three-receipts-mobile.png`, fullPage: true })
    await open('ADMIN', true)
    await page.getByLabel('Tình trạng công nợ').selectOption('DA_THU_DU')
    await page.getByRole('button', { name: 'Lọc công nợ', exact: true }).click()
    await page.getByText(/Tổng 4500.00 USD · Đã thu 4500 USD · Còn 0.00 USD/).waitFor()
    await page.getByRole('button', { name: 'Tìm giao dịch', exact: true }).click()
    await page.getByLabel('Tìm mã thanh toán, SePay ID, tham chiếu').fill('MEMORY-')
    await page.getByRole('button', { name: 'Lọc giao dịch', exact: true }).click()
    await page.getByRole('heading', { name: /SePay #/ }).first().waitFor()
    assert.equal(await page.getByRole('heading', { name: /SePay #/ }).count(), 3)
    await page.getByLabel('Trạng thái giao dịch').selectOption('CAN_DOI_SOAT')
    await page.getByRole('button', { name: 'Lọc giao dịch', exact: true }).click()
    await page.getByText('Không có kết quả phù hợp.').waitFor()
    assert.deepEqual(errors, []); assert.deepEqual(unexpected, [])
    await page.screenshot({ path: `${evidence}/admin-filter-mobile.png`, fullPage: true })
    await context.close()
  } finally {
    await browser?.close(); await server?.close()
    if (child.exitCode == null) {
      const exitCode = await new Promise(resolve => {
        const timer = setTimeout(() => { child.kill(); resolve('timeout') }, 5000)
        child.once('exit', code => { clearTimeout(timer); resolve(code) })
        child.stdin.end(JSON.stringify({ action: 'stop' }) + '\n')
      })
      assert.equal(exitCode, 0, 'PHP memory bridge must finish cleanly')
    }
  }
})
