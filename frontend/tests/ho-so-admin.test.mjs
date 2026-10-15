// Real Admin components; all APIs are fulfilled in memory. No Laravel/database access.
import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import { fileURLToPath } from 'node:url'
import { test } from 'node:test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

const { chromium } = createRequire(import.meta.url)('playwright')
const root = fileURLToPath(new URL('../', import.meta.url))
const pagination = { total: 1, current_page: 1, last_page: 1 }

async function fixture() {
  const entry = 'virtual:ho-so-admin-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + '/node_modules/.vite-hoso-admin-test',
    plugins: [react(), {
      name: 'ho-so-admin-fixture',
      resolveId(id) { if (id === entry) return '\0' + entry },
      load(id) {
        if (id !== '\0' + entry) return
        return `import React from 'react'; import {createRoot} from 'react-dom/client';
          import {MemoryRouter,Routes,Route} from 'react-router-dom';
          import {AuthContext} from '/src/components/AuthContext.js';
          import Guard from '/src/routes/ProtectedRoute.jsx';
          import Editor from '/src/pages/admin/HoSoChinhSua.jsx';
          import Detail from '/src/pages/admin/HoSoChiTiet.jsx';
          import api from '/src/api/client.js'; api.defaults.baseURL='/api';
          const query=new URLSearchParams(location.search), role=query.get('role')||'ADMIN';
          const el=React.createElement;
          createRoot(document.getElementById('root')).render(
            el(AuthContext.Provider,{value:{user:{role},status:'ready'}},
              el(MemoryRouter,{initialEntries:[query.get('edit') ? '/admin/ho-so/2/sua' : '/admin/ho-so/2']},
                el(Routes,null,el(Route,{element:el(Guard,{role:'ADMIN'})},
                  el(Route,{path:'/admin/ho-so/:id/sua',element:el(Editor)}),
                  el(Route,{path:'/admin/ho-so/:id',element:el(Detail)})),
                  el(Route,{path:'*',element:el('p',null,'Outside Admin')})))));`
      },
      configureServer(vite) {
        vite.middlewares.use('/__hoso_test__', async (_req, res, next) => {
          try {
            res.setHeader('Content-Type', 'text/html')
            res.end(await vite.transformIndexHtml('/__hoso_test__',
              `<html><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`))
          } catch (error) { next(error) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try {
    await server.listen()
    const origin = `http://127.0.0.1:${server.httpServer.address().port}`
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const context = await browser.newContext()
    const staff = [1, 2].map(id => ({ id, ho_ten: 'Nhân viên ' + id, ma_nhan_vien: 'NV' + id, du_dieu_kien: true }))
    const file = { id: 2, ma_ho_so: 'MOCK-2', hoc_sinh_id: 1, hoc_sinh: { id: 1, ho_ten: 'Học sinh thử', email: 'student@example.test' },
      nhan_vien_id: 1, nhan_vien: staff[0], ngay_bat_dau: '2026-01-01', trang_thai: 'DANG_XU_LY',
      ghi_chu: 'Ban đầu', so_giay_to: 1, so_buoc_tien_do: 18, ghi_chu_ho_so: [] }
    const state = { version: 1, confirmed: false, failNotes: false, failSave: false, saves: 0, confirmations: 0, detailReads: 0, historyReads: 0 }
    const errors = [], unexpected = []
    context.on('page', page => page.on('pageerror', error => errors.push(error.message)))
    await context.route('**/*', async route => {
      const request = route.request(), url = new URL(request.url()), path = url.pathname
      if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
      if (!path.startsWith('/api/')) return route.continue()
      const send = (data, status = 200) => route.fulfill({ status, json: data })
      const detail = () => ({ ...file, ma_cap_nhat: String(state.version).repeat(64) })
      if (request.method() === 'PUT' && path === '/api/ho-so-du-hoc/2') {
        state.saves++
        if (state.failSave) return send({ message: 'Không xác nhận được kết quả lưu.' }, 503)
        const data = request.postDataJSON()
        if (data.ma_cap_nhat !== detail().ma_cap_nhat) return send({ message: 'Thông tin hồ sơ đã thay đổi. Hãy tải lại hồ sơ.' }, 409)
        if ('ghi_chu' in data) file.ghi_chu = data.ghi_chu
        if ('nhan_vien_id' in data) { file.nhan_vien_id = data.nhan_vien_id; file.nhan_vien = staff.find(row => row.id === data.nhan_vien_id) }
        state.version++
        return send({ data: detail(), message: 'Đã lưu hồ sơ.' })
      }
      if (request.method() === 'POST' && path.endsWith('/xac-nhan-danh-sach')) {
        state.confirmations++
        assert.equal(request.postDataJSON().da_ra_soat, true)
        state.confirmed = true
        file.ghi_chu_ho_so = [{ id: 10, noi_dung: 'Hoàn tất rà soát: 1 giấy tờ bắt buộc đã đạt, 0 giấy tờ được miễn.',
          nguoi_tao: 'admin@example.test', created_at: '2026-01-01T00:00:00Z', cho_hoc_sinh_xem: false }]
        return send({ message: 'Đã xác nhận hoàn tất rà soát giấy tờ.' })
      }
      if (request.method() !== 'GET') { unexpected.push(request.method() + ' ' + path); return route.abort() }
      if (path === '/api/ho-so-du-hoc/2') {
        state.detailReads++
        if (state.confirmed && state.failNotes) return send({ message: 'Mock notes read failure' }, 503)
        return send({ data: detail() })
      }
      if (path === '/api/admin/nhan-vien') return send({ data: { items: staff, pagination } })
      if (path.endsWith('/lua-chon-chinh-thuc')) return send({ data: { chuong_trinh_hien_tai_id: null, dang_ky_chinh_thuc_id: null, phien_ban_lua_chon: 0, items: [], pagination } })
      if (path.endsWith('/dang-ky-truong')) return send({ data: { ho_so: file, items: [], pagination } })
      if (path.endsWith('/lich-su')) { state.historyReads++; return send({ data: { items: [], pagination } }) }
      if (path.endsWith('/giay-to')) return send({ data: { ho_so: file, items: [], pagination,
        xac_nhan_danh_sach: { da_xac_nhan: state.confirmed, trang_thai_ra_soat: state.confirmed ? 'HOAN_TAT' : 'CHUA_HOAN_TAT',
          xac_nhan_luc: state.confirmed ? '2026-01-01T00:00:00Z' : null, tong_so: 1, so_ap_dung: 1, so_dat: 1, so_mien: 0, so_chua_dat: 0,
          thong_ke: { DAT: 1, CHUA_NOP: 0, CHO_KIEM_TRA: 0, CAN_BO_SUNG: 0, MIEN: 0, CAN_KIEM_TRA: 0 },
          can_xac_nhan: !state.confirmed, du_lieu_hop_le: true, ma_ra_soat: 'a'.repeat(64),
          items: [{ id: 1, ten_loai: 'Hộ chiếu', nhom: 'DAT', ly_do: 'Đã đạt' }] } } })
      if (path.endsWith('/tien-do')) return send({ data: {
        ho_so: file, quyen: { can_cap_nhat: true, t2_san_sang: true }, canh_bao: [],
        tong_hop: { so_giai_doan_hoan_thanh: 0, so_giai_doan_ap_dung: 13, so_giai_doan_khong_ap_dung: 0, so_ban_ghi_da_khoi_tao: 18, phan_tram: null },
        items: [{ id: 1, ma_giai_doan: 'TIEP_NHAN_HO_SO', ten_giai_doan: 'Tiếp nhận hồ sơ', thu_tu: 1, cach_xac_dinh: 'THU_CONG',
          trang_thai_hieu_luc: 'NOT_STARTED', du_lieu_hop_le: true, can_cap_nhat: true, can_xem_lich_su: true, phien_ban: 0, canh_bao: [], buoc_con: [] }],
        giay_to: { tong_so: 1, so_ap_dung: 1, so_hoan_thanh: 1, so_mien: 0, da_xac_nhan: state.confirmed, items: [] }, dang_ky_truong: { items: [] },
      } })
      unexpected.push(path); return route.abort()
    })
    return { state, file, errors, unexpected,
      async page(query = '') { const page = await context.newPage(); await page.goto(origin + '/__hoso_test__' + query); return page },
      async close() { await browser.close(); await server.close() },
    }
  } catch (error) { await browser?.close(); await server.close(); throw error }
}

for (const field of ['notes', 'assignment']) {
  test(`Two Admin editors reject stale ${field} and require an explicit reload`, async () => {
    const h = await fixture()
    try {
      const a = await h.page('?edit=1'), b = await h.page('?edit=1')
      await a.getByLabel('Ghi chú tổng quát', { exact: true }).waitFor()
      await b.getByLabel('Ghi chú tổng quát', { exact: true }).waitFor()
      if (field === 'notes') {
        await a.getByLabel('Ghi chú tổng quát', { exact: true }).fill('Admin A')
        await b.getByLabel('Ghi chú tổng quát', { exact: true }).fill('Admin B')
      } else {
        await a.getByLabel('Nhân viên phụ trách *', { exact: true }).selectOption('2')
        await b.getByLabel('Nhân viên phụ trách *', { exact: true }).selectOption('2')
      }
      await a.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
      await a.getByRole('heading', { name: 'MOCK-2', exact: true }).waitFor()
      await b.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
      await b.getByRole('alert').getByText(/Thông tin hồ sơ đã thay đổi/).waitFor()
      assert.equal(await b.getByRole('button', { name: 'Lưu thay đổi', exact: true }).isEnabled(), false)
      assert.equal(h.state.saves, 2)
      assert.equal(field === 'notes' ? h.file.ghi_chu : h.file.nhan_vien_id, field === 'notes' ? 'Admin A' : 2)
      await b.getByRole('button', { name: 'Tải lại hồ sơ', exact: true }).click()
      await b.getByLabel('Ghi chú tổng quát', { exact: true }).waitFor()
      assert.equal(await b.getByLabel(field === 'notes' ? 'Ghi chú tổng quát' : 'Nhân viên phụ trách *', { exact: true }).inputValue(), field === 'notes' ? 'Admin A' : '2')
      await b.getByLabel('Ghi chú tổng quát', { exact: true }).fill('Đã kiểm tra lại')
      await b.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
      await b.getByRole('heading', { name: 'MOCK-2', exact: true }).waitFor()
      assert.equal(h.file.ghi_chu, 'Đã kiểm tra lại')
      assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, [])
    } finally { await h.close() }
  })
}

for (const failNotes of [false, true]) {
  test(`T3 refreshes Admin notes without remounting panels; notes failure=${failNotes}`, async () => {
    const h = await fixture()
    try {
      h.state.failNotes = failNotes
      const page = await h.page()
      let navigations = 0
      page.on('framenavigated', frame => { if (frame === page.mainFrame()) navigations++ })
      const stage = page.locator('.timeline-stage > details')
      await stage.locator(':scope > summary').click()
      await stage.getByRole('button', { name: 'Xem lịch sử', exact: true }).click()
      await stage.getByText(/Chưa có lịch sử cập nhật/).waitFor()
      await page.getByRole('button', { name: 'Lịch sử lựa chọn', exact: true }).click()
      await page.getByText('Chưa có lịch sử lựa chọn.', { exact: true }).waitFor()
      await page.getByLabel('Chuyển sang', { exact: true }).selectOption('TAM_DUNG')
      await page.getByLabel('Lý do thay đổi trạng thái *', { exact: true }).fill('Bản nháp cần giữ')
      const review = page.getByRole('region', { name: 'Rà soát giấy tờ', exact: true })
      await review.locator('summary').click()
      await review.getByRole('checkbox').check()
      await review.getByRole('button', { name: 'Xác nhận hoàn tất rà soát', exact: true }).click()
      const notes = page.getByRole('region', { name: 'Ghi chú hồ sơ', exact: true })
      if (failNotes) {
        await notes.getByRole('alert').waitFor()
        await review.getByText(/Đã hoàn tất rà soát giấy tờ bắt buộc/).waitFor()
        h.state.failNotes = false
        await notes.getByRole('button', { name: 'Tải lại ghi chú', exact: true }).click()
      }
      await notes.getByText('Hoàn tất rà soát: 1 giấy tờ bắt buộc đã đạt, 0 giấy tờ được miễn.', { exact: true }).waitFor()
      await stage.getByText(/Chưa có lịch sử cập nhật/).waitFor()
      assert.equal(await stage.getAttribute('open'), '')
      assert.equal(await page.getByRole('button', { name: 'Ẩn lịch sử lựa chọn', exact: true }).count(), 1)
      assert.equal(await page.getByLabel('Lý do thay đổi trạng thái *', { exact: true }).inputValue(), 'Bản nháp cần giữ')
      assert.equal(navigations, 0); assert.equal(h.state.confirmations, 1)
      assert.equal(h.state.detailReads, failNotes ? 3 : 2)
      assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, [])
    } finally { await h.close() }
  })
}

test('Uncertain Admin save blocks retry; Staff and Student cannot open Admin editor', async () => {
  const h = await fixture()
  try {
    const page = await h.page('?edit=1')
    await page.getByLabel('Ghi chú tổng quát', { exact: true }).fill('Bản nháp')
    h.state.failSave = true
    await page.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
    await page.getByRole('button', { name: 'Tải lại hồ sơ', exact: true }).waitFor()
    assert.equal(await page.getByRole('button', { name: 'Lưu thay đổi', exact: true }).isEnabled(), false)
    const reads = h.state.detailReads
    for (const role of ['STAFF', 'STUDENT']) {
      const restricted = await h.page('?edit=1&role=' + role)
      await restricted.getByText('Outside Admin', { exact: true }).waitFor()
      assert.equal(await restricted.locator('form').count(), 0)
    }
    assert.equal(h.state.detailReads, reads)
    assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, [])
  } finally { await h.close() }
})
