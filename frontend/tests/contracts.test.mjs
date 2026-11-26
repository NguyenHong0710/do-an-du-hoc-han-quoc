// Isolated browser fixture: every API request is intercepted; no Laravel or real database.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('contract panel: role actions, immutable revision payload, errors and mobile layout', async () => {
  const root = fileURLToPath(new URL('../', import.meta.url))
  const entry = 'virtual:contract-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-contract-test',
    plugins: [react(), {
      name: 'contract-fixture',
      resolveId(id) { if (id === entry) return '\0' + id },
      load(id) {
        if (id !== '\0' + entry) return
        return `import React from 'react'; import {createRoot} from 'react-dom/client';
          import {AuthContext} from '/src/components/AuthContext.js'; import Panel from '/src/pages/contracts/HopDongPanel.jsx';
          import api from '/src/api/client.js'; import 'bootstrap/dist/css/bootstrap.min.css';
          api.defaults.baseURL='/api'; const role=new URLSearchParams(location.search).get('role');
          const h=React.createElement;
          createRoot(document.getElementById('root')).render(h(AuthContext.Provider,{value:{user:{role}}},h('main',{style:{padding:16}},h(Panel,{hoSoId:1}))));`
      },
      configureServer(vite) {
        vite.middlewares.use('/__contracts__', async (_req, res, next) => {
          try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__contracts__', `<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) }
          catch (e) { next(e) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try {
    await server.listen()
    const origin = `http://127.0.0.1:${server.httpServer.address().port}`
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    for (const role of ['ADMIN', 'STAFF', 'STUDENT']) {
      const context = await browser.newContext({ viewport: { width: 1280, height: 900 } })
      const page = await context.newPage()
      page.setDefaultTimeout(8000)
      const errors = [], unexpected = [], writes = []
      page.on('pageerror', error => errors.push(error.message))
      page.on('dialog', dialog => dialog.accept())
      let state = role === 'STUDENT' ? 'CAN_NOP_LAI' : 'CHO_ADMIN'
      let failWrite = false, ready = true, hasContract = true
      await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url())
        if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
        if (!url.pathname.startsWith('/api/')) return route.continue()
        if (url.pathname === '/api/ho-so-du-hoc/1/thanh-toan') return route.fulfill({ json: { data: { san_sang: false } } })
        if (url.pathname === '/api/ho-so-du-hoc/1/hop-dong' && request.method() === 'GET') {
          return route.fulfill({ json: { data: { san_sang: ready, co_the_ghi: true, co_the_tao_luot_ky: true, hop_dong_hien_tai_id: hasContract ? 1 : null, items: hasContract ? [{
            id: 1, so_hop_dong: 'HP-TEST-001', luot_ky: 1, phien_ban: 7, tong_usd: '4500.25', trang_thai: state,
            teps: [{ id: 1, loai: 'HP_GUI', phien_ban: 1, created_at: '2026-10-29 01:00:00', files: [{ name: 'hop-dong.pdf', mime: 'application/pdf', size: 30 }] }],
          }] : [] } } })
        }
        if (url.pathname === '/api/ho-so-du-hoc/1/hop-dong' && request.method() === 'POST') {
          writes.push({ body: request.postData(), contentType: request.headers()['content-type'] })
          hasContract = true; state = 'CHO_HOC_VIEN'
          return route.fulfill({ status: 201, json: { data: {} } })
        }
        if (url.pathname.endsWith('/thao-tac') && request.method() === 'POST') {
          writes.push(request.postDataJSON())
          if (failWrite) return route.fulfill({ status: 409, json: { message: 'Dữ liệu đã thay đổi. Vui lòng tải lại.' } })
          state = 'HOAN_TAT'
          return route.fulfill({ json: { data: {} } })
        }
        if (url.pathname.endsWith('/tep') && request.method() === 'POST') {
          writes.push(request.postData()); state = 'CHO_KIEM_TRA'
          return route.fulfill({ status: 201, json: { data: {} } })
        }
        unexpected.push(request.method() + ' ' + url.pathname)
        return route.abort()
      })
      await page.goto(`${origin}/__contracts__?role=${role}`)
      await page.getByRole('heading', { name: 'Hợp đồng & Thanh toán', exact: true }).waitFor()
      await page.getByText('4.500,25 USD', { exact: true }).waitFor()
      assert.equal(await page.getByRole('button', { name: 'Tạo & gửi lượt ký mới', exact: true }).count(), role === 'ADMIN' ? 1 : 0)
      assert.equal(await page.getByRole('button', { name: 'Xác nhận hoàn tất ký hai bên', exact: true }).count(), role === 'ADMIN' ? 1 : 0)
      if (role === 'ADMIN') {
        failWrite = true
        await page.getByRole('button', { name: 'Xác nhận hoàn tất ký hai bên', exact: true }).click()
        await page.getByRole('alert').waitFor()
        assert.equal(writes.length, 1)
        assert.equal(writes[0].phien_ban, 7)
        assert.equal(await page.getByRole('button', { name: 'Xác nhận hoàn tất ký hai bên', exact: true }).count(), 0)
        failWrite = false
        await page.getByRole('button', { name: 'Tải lại', exact: true }).click()
        await page.getByRole('button', { name: 'Xác nhận hoàn tất ký hai bên', exact: true }).click()
        await page.getByText(/Đã hoàn tất ký hai bên/).waitFor()
        assert.equal(await page.getByRole('button', { name: 'Tạo & gửi lượt ký mới', exact: true }).count(), 0)
        // Both the first round and subsequent rounds must carry the actual file in one request.
        for (const firstRound of [true, false]) {
          hasContract = !firstRound
          await page.getByRole('button', { name: 'Tải lại', exact: true }).click()
          await page.getByRole('button', { name: firstRound ? 'Tạo và gửi hợp đồng' : 'Tạo & gửi lượt ký mới', exact: true }).click()
          const form = page.locator('form').filter({ has: page.getByRole('button', { name: firstRound ? 'Tạo và gửi hợp đồng' : 'Tạo & gửi lượt ký mới', exact: true }) })
          await form.getByLabel('Số hợp đồng').fill('HP-UPLOAD-001')
          await form.getByLabel('Tổng giá trị USD', { exact: false }).fill('4500')
          if (!firstRound) await form.getByLabel('Lý do bắt đầu lượt ký mới').fill('Cập nhật hợp đồng')
          const count = writes.length
          await form.getByRole('button', { name: firstRound ? 'Tạo và gửi hợp đồng' : 'Tạo & gửi lượt ký mới', exact: true }).click()
          assert.equal(await form.locator('input[type=file]').evaluate(el => el.validity.valueMissing), true)
          assert.equal(writes.length, count)
          assert.equal(await form.locator('input[type=file]').getAttribute('accept'), '.pdf,.doc,.docx')
          const name = firstRound ? 'initial.pdf' : 'initial.docx'
          await form.getByLabel('File hợp đồng gửi cho học viên (PDF/Word)').setInputFiles({ name, mimeType: firstRound ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', buffer: Buffer.from('fixture-file-bytes') })
          await form.getByLabel('Tổng giá trị USD', { exact: false }).fill('2000')
          await form.getByRole('button', { name: firstRound ? 'Tạo và gửi hợp đồng' : 'Tạo & gửi lượt ký mới', exact: true }).click()
          assert.equal(await form.locator('input[name=tong_usd]').evaluate(el => el.validity.rangeUnderflow), true)
          assert.equal(writes.length, count)
          await form.getByLabel('Tổng giá trị USD', { exact: false }).fill('4500')
          await form.getByRole('button', { name: firstRound ? 'Tạo và gửi hợp đồng' : 'Tạo & gửi lượt ký mới', exact: true }).click()
          await page.getByText('Đã tạo và gửi hợp đồng cho học viên. Học viên có thể tải về để ký.', { exact: true }).waitFor()
          assert.equal(writes.length, count + 1)
          const sent = writes.at(-1)
          assert.match(sent.contentType, /^multipart\/form-data; boundary=/)
          assert.match(sent.body, /name="so_hop_dong"\r\n\r\nHP-UPLOAD-001/)
          assert.match(sent.body, /name="tong_usd"\r\n\r\n4500/)
          assert.ok(sent.body.includes(`name="files[]"; filename="${name}"`))
          assert.ok(sent.body.includes('fixture-file-bytes'))
          assert.ok(sent.body.includes(`name="phien_ban"\r\n\r\n${firstRound ? 0 : 7}`))
          assert.ok(sent.body.includes(`name="hop_dong_hien_tai_id"\r\n\r\n${firstRound ? '' : 1}\r\n`))
          await page.locator('.hp-contract-title').filter({ hasText: /Chờ học viên ký/ }).waitFor()
          assert.equal(await page.getByRole('button', { name: 'Gửi hợp đồng cho học viên', exact: true }).count(), 0)
        }
      }
      if (role === 'STUDENT') {
        await page.getByLabel('Tải lên: Hợp đồng học viên đã ký').setInputFiles({ name: 'signed.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 fixture') })
        await page.getByRole('button', { name: 'Tải bản mới lên', exact: true }).click()
        await page.getByText(/Chờ kiểm tra bản học viên ký/).waitFor()
        assert.match(writes[0], /name="loai"\r\n\r\nHOC_VIEN_KY/)
        assert.match(writes[0], /name="phien_ban"\r\n\r\n7/)
        assert.equal(await page.locator('input[type=file]').count(), 0)
      }
      for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 900 })
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
      }
      ready = false
      await page.getByRole('button', { name: 'Tải lại', exact: true }).click()
      await page.getByText('Hợp đồng & Thanh toán chưa được mở trên hệ thống này.').waitFor()
      assert.deepEqual(errors, [])
      assert.deepEqual(unexpected, [])
      await context.close()
    }
  } finally { await browser?.close(); await server.close() }
})
