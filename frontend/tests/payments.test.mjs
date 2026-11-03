// Controlled frontend simulation. No real bank, SePay account or backend connection.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

test('payment UI: exact quote, role boundaries, QR polling and reconciliation', async () => {
  const root = fileURLToPath(new URL('../', import.meta.url)), entry = 'virtual:hp-payments-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-payments-test',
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
    const evidence = fileURLToPath(new URL('../../audits/payments-20261029/ui/', import.meta.url))
    await mkdir(evidence, { recursive: true })
    for (const role of ['ADMIN', 'STAFF', 'STUDENT']) {
      const context = await browser.newContext({ viewport: { width: 1280, height: 1000 } })
      const page = await context.newPage(); page.setDefaultTimeout(15000)
      const errors = [], unexpected = [], writes = []
      page.on('pageerror', e => errors.push(e.message))
      page.on('dialog', d => d.accept())
      let sent = role !== 'ADMIN', state = 'CHO_THANH_TOAN', enabled = true, failRead = false, failCheckout = false, blocked = null, ready = true, payable = true
      let refunded = false, missing = false, txRevision = 1, noticeRevision = 1, rejectResolution = true
      let paymentCode = 'HPT00123456'
      const n = () => ({ id: 1, dot: 1, lan: 1, usd: '1000', vnd: '26000001', ty_gia: '26000.000500', trang_thai: state,
        ma_thanh_toan: paymentCode, co_the_thanh_toan: payable && !missing, can_doi_soat: state === 'CAN_KIEM_TRA' || missing, cho_webhook: missing, phien_ban_doi_soat: noticeRevision, nguon_ty_gia: 'Bảng fixture',
        chot_luc: '2026-10-29 01:00:00', ngan_hang_nhan: 'MBBank', tai_khoan_nhan: '000000000000', ten_nguoi_nhan: 'HP TEST ONLY' })
      await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname
        if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
        if (!path.startsWith('/api/')) return route.continue()
        if (req.method() === 'POST') writes.push({ path, body: req.postDataJSON() })
        if (path === '/api/ho-so-du-hoc/1/thanh-toan' && failRead) return route.fulfill({ status: 503, json: { message: 'Không tải được trạng thái thử nghiệm.' } })
        if (path === '/api/ho-so-du-hoc/1/thanh-toan' && req.method() === 'GET') return route.fulfill({ json: { data: {
          san_sang: ready, enabled, co_the_ghi: enabled, cac_dot: [{ dot: 1, co_the_lap: !sent, co_the_dieu_chinh: sent && !refunded && !missing && state === 'CHO_THANH_TOAN' }], mode: 'simulation', hop_dong_id: 1, tong_usd: '4500', da_thanh_toan_usd: state === 'DA_THANH_TOAN' ? '1000' : '0',
          con_lai_usd: state === 'DA_THANH_TOAN' ? '3500' : '4500', dot_tiep: state === 'DA_THANH_TOAN' ? 2 : 1,
          ly_do_chua_mo: blocked || (state === 'DA_THANH_TOAN' ? 'Chưa có Invoice.' : null), items: sent ? [n()] : [], khoan_thu: [],
        } } })
        if (path.endsWith('/xem-truoc')) return route.fulfill({ json: { data: { usd: '1000', vnd: '26000001', ty_gia: '26000.000500', tai_khoan_nhan: '000000000000', ten_nguoi_nhan: 'HP TEST ONLY' } } })
        if (path.endsWith('/gui')) { sent = true; return route.fulfill({ status: 201, json: { data: { id: 1 } } }) }
        if (path.endsWith('/checkout') && failCheckout) return route.fulfill({ status: 409, json: { message: 'Thông báo đã thay đổi. Hãy tải lại.' } })
        if (path.endsWith('/checkout')) return route.fulfill({ json: { data: { ...n(), qr_url: null, qr_text: `HP-SEPAY-SIMULATION:${n().ma_thanh_toan}:26000001` } } })
        if (path.endsWith('/doi-soat')) return route.fulfill({ json: { data: { current_page: 1, last_page: 1, data: [{
          id: 1, provider_id: '987654321', bank_reference: 'SIM', ma_thanh_toan: n().ma_thanh_toan, vnd: '1', chieu: 'in', gateway: 'MBBank',
          tai_khoan: '000000000000', trang_thai: 'CAN_DOI_SOAT', ly_do: 'AMOUNT_MISMATCH', giao_dich_luc: '2026-10-29 01:00:00', thong_bao_thanh_toan_id: 1,
          phien_ban: txRevision, da_hoan_toan_bo: refunded, lich_su: refunded ? [{ id: 12, su_kien: 'DOI_SOAT_HOAN_TOAN_BO', nguoi_thuc_hien_id: 1, created_at: '2026-10-31 10:00:00', noi_dung: 'Đã kiểm tra chứng từ hoàn toàn bộ fixture', chi_tiet: JSON.stringify({ bang_chung: 'Chứng từ fixture đã kiểm tra', ghi_chu: 'Hoàn toàn bộ một đồng fixture', ma_hoan_tien: 'REFUND-UI-001', vnd_hoan: '1' }) }] : [],
        }] } } })
        if (path.endsWith('/ghi-chu')) return route.fulfill({ json: { success: true } })
        if (path.endsWith('/xu-ly')) {
          if (rejectResolution) return route.fulfill({ status: 409, json: { message: 'Đối soát đã thay đổi. Hãy tải lại.' } })
          refunded = true; state = 'CHO_THANH_TOAN'; txRevision++; noticeRevision++
          return route.fulfill({ json: { success: true } })
        }
        if (path.endsWith('/webhook-that-lac')) {
          missing = req.postDataJSON().thao_tac === 'CHO_GUI_LAI'; noticeRevision++
          return route.fulfill({ json: { success: true } })
        }
        unexpected.push(req.method() + ' ' + path); return route.abort()
      })
      await page.goto(origin + '/__payments__?role=' + role)
      await page.getByText(/Môi trường thử nghiệm/).waitFor()
      if (role === 'ADMIN') {
        await page.getByText('Lập thông báo đợt 1', { exact: true }).click()
        await page.getByLabel('Tỷ giá bán USD/VNĐ Vietcombank').fill('26000.000500')
        await page.getByLabel('Nguồn tham chiếu tỷ giá').fill('Bảng fixture')
        await page.getByLabel('Thời điểm chốt tỷ giá (giờ trên thiết bị)').fill('2026-10-29T08:00')
        await page.getByRole('button', { name: 'Xem trước số tiền', exact: true }).click()
        await page.getByRole('button', { name: 'Xác nhận gửi thông báo', exact: true }).waitFor()
        assert.equal(writes.length, 1)
        // Editing invalidates the reviewed quote; a fresh server preview is mandatory.
        await page.getByLabel('Nguồn tham chiếu tỷ giá').fill('Bảng fixture đã kiểm tra')
        assert.equal(await page.getByRole('button', { name: 'Xác nhận gửi thông báo', exact: true }).count(), 0)
        await page.getByRole('button', { name: 'Xem trước số tiền', exact: true }).click()
        await page.getByRole('button', { name: 'Xác nhận gửi thông báo', exact: true }).click()
        await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).waitFor()
        assert.equal(writes[2].body.vnd_da_xem, '26000001')
        assert.equal(writes[2].body.ty_gia, '26000.000500')
      } else {
        assert.equal(await page.getByText('Đối soát giao dịch (Admin)', { exact: true }).count(), 0)
        assert.equal(await page.getByRole('button', { name: 'Xem trước số tiền', exact: true }).count(), 0)
      }
      await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).click()
      const qr = page.getByRole('region', { name: 'QR thanh toán', exact: true })
      await qr.getByRole('img').waitFor()
      assert.match(await qr.getByRole('img').getAttribute('src'), /^data:image\/png/)
      assert.equal(await qr.getByText('HPT00123456', { exact: true }).count(), 1)
      assert.equal(await qr.getByText('26.000.001 VNĐ', { exact: true }).count(), 1)
      assert.equal(await page.getByText('Thanh toán thành công', { exact: true }).count(), 0)
      for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 1000 })
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
        await page.screenshot({ path: `${evidence}/${role}-${width}.png`, fullPage: true })
      }
      // Historical notices render and encode their original full code without truncation.
      paymentCode = 'HPT00123456ABCDEF123456'
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).click()
      await qr.getByText(paymentCode, { exact: true }).waitFor()
      await qr.getByRole('img').waitFor()
      paymentCode = 'HPT00123456'
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).click()
      await qr.getByText(paymentCode, { exact: true }).waitFor()
      // Browser never calls a confirm-paid API; only the mocked backend status changes.
      state = role === 'ADMIN' ? 'CAN_KIEM_TRA' : 'DA_THANH_TOAN'
      await qr.getByText(role === 'ADMIN' ? /Cần kiểm tra/ : /Thanh toán thành công/).waitFor()
      assert.equal(await qr.getByRole('img').count(), 0)
      if (role === 'ADMIN') {
        await page.getByText('Đối soát giao dịch (Admin)', { exact: true }).click()
        await page.getByLabel('Nội dung đối soát').fill('HP đang kiểm tra, vui lòng không chuyển thêm tiền.')
        await page.getByLabel('Thông báo cho học viên hồ sơ này').check()
        await page.getByRole('button', { name: 'Lưu ghi chú đối soát', exact: true }).click()
        await page.getByText('Đã lưu vào Nhật ký hồ sơ.').waitFor()
        assert.equal(writes.at(-1).body.thong_bao_hoc_vien, true)
        await page.getByText('Giải quyết giao dịch', { exact: true }).click()
        const resolution = page.locator('details').filter({ has: page.locator('summary', { hasText: /^Giải quyết giao dịch$/ }) }).last()
        await resolution.getByLabel('Cách xử lý', { exact: true }).selectOption('HOAN_TOAN_BO')
        await resolution.getByLabel('Số VNĐ đã hoàn toàn bộ').fill('1')
        await resolution.getByLabel('Mã giao dịch hoàn tiền tại ngân hàng').fill('REFUND-UI-001')
        await resolution.getByLabel('Chứng từ / mã tra soát đã kiểm tra').fill('Chứng từ fixture đã kiểm tra')
        await resolution.getByLabel('Kết quả đối chiếu', { exact: true }).fill('Hoàn toàn bộ một đồng fixture')
        await resolution.getByLabel('Tôi đã kiểm tra chứng từ').check()
        for (const width of [1280, 390]) {
          await page.setViewportSize({ width, height: 1000 })
          assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
          await page.screenshot({ path: `${evidence}/ADMIN-reconciliation-${width}.png`, fullPage: true })
        }
        await resolution.getByRole('button', { name: 'Xác nhận xử lý đối soát', exact: true }).click()
        await resolution.getByText('Đối soát đã thay đổi. Hãy tải lại.').waitFor()
        assert.equal(writes.at(-1).body.vnd_hoan, '1')
        assert.equal(writes.at(-1).body.phien_ban, 1)
        rejectResolution = false
        await resolution.getByRole('button', { name: 'Xác nhận xử lý đối soát', exact: true }).click()
        await page.getByRole('heading', { name: /Đã xác nhận hoàn toàn bộ/ }).waitFor()
        assert.equal(await page.getByText('Giải quyết giao dịch', { exact: true }).count(), 0)
        await page.getByText('Lịch sử đối soát', { exact: true }).click()
        await page.getByText(/Mã hoàn tiền: REFUND-UI-001/).waitFor()
        // Tracking a lost webhook freezes QR; closing a verified case never calls a paid-confirm API.
        await page.getByText('Báo giao dịch chưa nhận được webhook', { exact: true }).click()
        const missingForm = page.locator('details').filter({ has: page.locator('summary', { hasText: /^Báo giao dịch chưa nhận được webhook$/ }) }).last()
        await missingForm.getByLabel('Mã giao dịch ngân hàng đang tìm').fill('BANK-MISSING-001')
        await missingForm.getByLabel('Chứng từ / mã tra soát đã kiểm tra').fill('Chứng từ tìm webhook fixture')
        await missingForm.getByLabel('Kết quả đối chiếu', { exact: true }).fill('Đang yêu cầu SePay gửi lại')
        await missingForm.getByLabel('Tôi đã kiểm tra chứng từ').check()
        await missingForm.getByRole('button', { name: 'Ghi nhận yêu cầu tìm webhook' }).click()
        await page.getByText('Đang tìm webhook thất lạc. Không chuyển thêm tiền.').waitFor()
        assert.equal(await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).count(), 0)
        await page.getByText('Đóng yêu cầu tìm webhook', { exact: true }).click()
        const closeForm = page.locator('details').filter({ has: page.locator('summary', { hasText: /^Đóng yêu cầu tìm webhook$/ }) }).last()
        await closeForm.getByLabel('Chứng từ / mã tra soát đã kiểm tra').fill('Chứng từ kết thúc tra soát fixture')
        await closeForm.getByLabel('Kết quả đối chiếu', { exact: true }).fill('Ngân hàng xác nhận không nhận giao dịch')
        await closeForm.getByLabel('Tôi đã kiểm tra chứng từ').check()
        await closeForm.getByRole('button', { name: 'Xác nhận đóng yêu cầu' }).click()
        await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).waitFor()
        assert.equal(writes.at(-1).body.thao_tac, 'DONG_YEU_CAU')
      }
      // Replaced codes and revoked eligibility hide an already displayed QR.
      state = 'CHO_THANH_TOAN'
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).click()
      await qr.getByRole('img').waitFor()
      state = 'DA_THAY_THE'
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await qr.getByText('Thông báo đã thay thế', { exact: true }).waitFor()
      assert.equal(await qr.getByRole('img').count(), 0)
      state = 'CHO_THANH_TOAN'
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await qr.getByRole('img').waitFor()
      blocked = 'Căn cứ thanh toán đã thay đổi.'
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await qr.getByText(/QR tạm khóa/).waitFor()
      assert.equal(await qr.getByRole('img').count(), 0)
      blocked = null; enabled = false
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await page.getByText('Thanh toán đang tắt trên môi trường này.').waitFor()
      assert.equal(await qr.getByRole('img').count(), 0)
      enabled = true
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await qr.getByRole('img').waitFor()
      payable = false
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await qr.getByText(/QR tạm khóa/).waitFor()
      assert.equal(await qr.getByRole('img').count(), 0)
      payable = true
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await qr.getByRole('img').waitFor()
      failRead = true
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await page.getByText('Không tải được thanh toán.', { exact: true }).waitFor()
      assert.equal(await qr.count(), 0)
      failRead = false; failCheckout = true
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      const rejectedCheckout = page.waitForResponse(response => response.url().endsWith('/1/checkout'))
      await page.getByRole('button', { name: role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán', exact: true }).click()
      assert.equal((await rejectedCheckout).status(), 409)
      assert.equal(await qr.getByRole('img').count(), 0)
      failCheckout = false; ready = false
      await page.getByRole('button', { name: 'Tải lại thanh toán', exact: true }).click()
      await page.getByText('Thanh toán trực tuyến chưa được mở.').waitFor()
      assert.ok(writes.every(w => !w.path.includes('confirm')))
      assert.deepEqual(errors, []); assert.deepEqual(unexpected, [])
      await context.close()
    }
  } finally { await browser?.close(); await server.close() }
})
