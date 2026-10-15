// Isolated browser test: every API response is mocked; never contacts Laravel.
import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import { fileURLToPath } from 'node:url'
import { test } from 'node:test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

const { chromium } = createRequire(import.meta.url)('playwright')
const root = fileURLToPath(new URL('../', import.meta.url))
const entry = 'virtual:timeline-sources-test'

test('T3 reviews all groups, blocks incomplete lists and refreshes Timeline', async () => {
  const server = await createServer({ root, configFile: false, cacheDir: root + '/node_modules/.vite-t3-test',
    plugins: [react(), {
      name: 'timeline-sources-test',
      resolveId(id) { if (id === entry) return '\0' + entry },
      load(id) {
        if (id !== '\0' + entry) return
        return `import React,{useState} from 'react';import {createRoot} from 'react-dom/client';
          import {MemoryRouter} from 'react-router-dom';import {AuthContext} from '/src/components/AuthContext.js';
          import api from '/src/api/client.js';import Timeline from '/src/pages/timeline/TienDoHoSoPanel.jsx';
          import Documents from '/src/pages/documents/GiayToHoSoPanel.jsx';api.defaults.baseURL='/api';
          function App(){const [role,setRole]=useState('ADMIN');const [done,setDone]=useState('');
          const actions={Document:'/ho-so-du-hoc/2/giay-to/1/thao-tac',Registration:'/ho-so-du-hoc/2/dang-ky-truong/1/ghi-nhan',
          Other:'/ho-so-du-hoc/3/giay-to/1/thao-tac',Failed:'/ho-so-du-hoc/2/dang-ky-truong/999/ghi-nhan'};
          return React.createElement(MemoryRouter,null,React.createElement(AuthContext.Provider,{value:{user:{role}}},
          React.createElement('button',{onClick:()=>setRole('STUDENT')},'Student'),
          Object.entries(actions).map(([name,url])=>React.createElement('button',{key:name,onClick:async()=>{try{await api.patch(url,{});}catch{}setDone(name+' done');}},name)),
          React.createElement('p',{'data-testid':'done'},done),
          React.createElement(Timeline,{key:'t'+role,hoSoId:2}),React.createElement(Documents,{key:'d'+role,hoSoId:2})));}
          createRoot(document.getElementById('root')).render(React.createElement(App));`
      },
      configureServer(vite) {
        vite.middlewares.use('/__t3_test__', async (_req, res, next) => {
          try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__t3_test__',
            `<html><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) } catch (e) { next(e) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try {
    await server.listen()
    const origin = `http://127.0.0.1:${server.httpServer.address().port}`
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const page = await browser.newPage()
    let confirmed = false, completed = false, registration = false, student = false, ready = false, waived = false
    let version = 1, treeRequests = 0, confirmations = 0, historyRequests = 0
    const errors = [], unexpected = []
    page.on('pageerror', e => errors.push(e.message))
    const docs = [1, 2, 3, 4, 5, 6].map(id => ({ id, loai_giay_to: { ten_loai: 'Giấy ' + id }, trang_thai: 'NOT_SUBMITTED', trang_thai_ban_giay: 'CHUA_XAC_NHAN' }))
    await page.route('**/*', async route => {
      const r = route.request(), url = new URL(r.url())
      if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
      if (!url.pathname.startsWith('/api/')) return route.continue()
      const send = (json, status = 200) => route.fulfill({ status, json })
      if (r.method() === 'POST' && url.pathname.endsWith('/xac-nhan-danh-sach')) {
        assert.equal(ready, true)
        confirmations++
        const payload = r.postDataJSON()
        assert.equal(payload.da_ra_soat, true)
        if (payload.ma_ra_soat !== String(version).repeat(64)) return send({ message: 'Danh sách đã thay đổi. Hãy tải lại.' }, 409)
        confirmed = true
        return send({ success: true, message: 'Đã xác nhận danh sách giấy tờ.' })
      }
      if (r.method() === 'PATCH') {
        if (url.pathname.includes('/999/')) return send({ message: 'Bị từ chối' }, 403)
        if (url.pathname.includes('/2/giay-to/')) completed = true
        if (url.pathname.includes('/2/dang-ky-truong/')) registration = true
        return send({ success: true })
      }
      if (url.pathname.endsWith('/lich-su')) { historyRequests++; return send({ data: { items: [], pagination: { total: 0, current_page: 1, last_page: 1 } } }) }
      if (url.pathname.endsWith('/giay-to/6')) return send({data: {...docs[5], phien_ban_hien_tai:null, phien_ban_cap_nhat:0}})
      if (url.pathname.endsWith('/phien-ban')) return send({data:{items:[],pagination:{total:0,current_page:1,last_page:1}}})
      if (url.pathname.endsWith('/giay-to')) return send({ data: {
        ho_so: { ma_ho_so: 'T3-2', ho_ten: 'Test', trang_thai: 'DANG_XU_LY' }, items: docs.slice(0, 1),
        pagination: { total: 6, current_page: 1, last_page: 6 },
        xac_nhan_danh_sach: { da_xac_nhan: confirmed, xac_nhan_luc: confirmed ? '2026-01-01T00:00:00Z' : null,
          tong_so: 6, so_ap_dung: waived ? 0 : (ready ? 6 : 5), so_mien: waived ? 6 : (ready ? 0 : 1), so_chua_dat: ready || waived ? 0 : 4, toan_bo_mien: waived,
          trang_thai_ra_soat: confirmed ? (waived ? 'TOAN_BO_MIEN' : 'HOAN_TAT') : 'CHUA_HOAN_TAT',
          thong_ke: ready ? {DAT:waived ? 0 : 6,CHUA_NOP:0,CHO_KIEM_TRA:0,CAN_BO_SUNG:0,MIEN:waived ? 6 : 0,CAN_KIEM_TRA:0} : {DAT:1,CHUA_NOP:1,CHO_KIEM_TRA:1,CAN_BO_SUNG:1,MIEN:1,CAN_KIEM_TRA:1},
          can_xac_nhan: ready && !student && !confirmed, du_lieu_hop_le: ready,
          ...(!student ? { ma_ra_soat: String(version).repeat(64), items: docs.map(d => ({ id: d.id, ten_loai: d.loai_giay_to.ten_loai, trang_thai: d.trang_thai, nhom: ready ? (waived ? 'MIEN' : 'DAT') : ['DAT','CHUA_NOP','CHO_KIEM_TRA','CAN_BO_SUNG','MIEN','CAN_KIEM_TRA'][d.id-1], ly_do:'Chi tiết giấy '+d.id })) } : {}) },
      } })
      if (url.pathname.endsWith('/tien-do')) {
        treeRequests++
        return send({ data: {
          ho_so: { ma_ho_so: 'T3-2', ho_ten: 'Test', trang_thai: 'DANG_XU_LY' }, quyen: { can_cap_nhat: !student, t2_san_sang: true },
          tong_hop: { so_giai_doan_hoan_thanh: 0, so_giai_doan_ap_dung: 13, so_giai_doan_khong_ap_dung: 0, so_ban_ghi_da_khoi_tao: 18, phan_tram: confirmed ? (completed ? 20 : 0) : null },
          canh_bao: [], items: [{ id: 19, ma_giai_doan: 'TIEP_NHAN_HO_SO', ten_giai_doan: 'Tiếp nhận hồ sơ', thu_tu: 1, cach_xac_dinh: 'THU_CONG',
            trang_thai_hieu_luc: 'NOT_STARTED', can_cap_nhat: !student, can_xem_lich_su: true, phien_ban: 0, canh_bao: [], buoc_con: [] }],
          giay_to: { tong_so: 2, so_ap_dung: 2, so_hoan_thanh: completed ? 2 : 0, so_mien: 0, da_xac_nhan: confirmed, phan_tram_tam_tinh: completed ? 100 : 0, items: [] },
          dang_ky_truong: { items: registration ? [{ id: 1, ten_truong: 'Trường đã cập nhật', ten_chuong_trinh: 'Chương trình', trang_thai: 'DA_NOP', ngay_nop: '2026-01-01T00:00:00Z' }] : [] },
        } })
      }
      unexpected.push(r.method() + ' ' + url.pathname)
      return route.abort()
    })
    await page.goto(origin + '/__t3_test__')
    const stage = page.locator('.timeline-stage > details')
    const review = page.getByRole('region', { name: 'Rà soát giấy tờ', exact: true })
    await stage.locator(':scope > summary').click()
    await stage.getByRole('button', { name: 'Xem lịch sử', exact: true }).click()
    await stage.getByText(/Chưa có lịch sử cập nhật/).waitFor()
    await review.locator('summary').click()
    assert.equal(await review.locator('tbody tr').count(), 6)
    for (const label of ['Đã đạt', 'Chưa nộp', 'Chờ kiểm tra', 'Cần bổ sung', 'Được miễn', 'Dữ liệu cần kiểm tra']) {
      await review.getByRole('cell', {name: label, exact: true}).waitFor()
    }
    assert.equal(await review.getByRole('button', {name:'Xác nhận hoàn tất rà soát', exact:true}).isEnabled(), false)
    await review.getByText('Chưa thể hoàn tất. Những giấy tờ cần xử lý:', {exact:true}).waitFor()
    assert.equal(confirmations, 0)
    await review.getByRole('button', {name:'Xem giấy tờ Giấy 6',exact:true}).click()
    const detail = page.getByRole('region', {name:'Chi tiết giấy tờ',exact:true})
    await detail.getByRole('heading', {name:'Giấy 6',exact:true}).waitFor()
    await detail.getByRole('button', {name:'Đóng chi tiết',exact:true}).click()
    ready = true
    await page.getByRole('button', {name:'Tải lại giấy tờ', exact:true}).click()
    await review.locator('summary').click()
    await review.getByRole('checkbox').check()
    version = 2 // Another user changes the source after this review was loaded.
    await review.getByRole('button', { name: 'Xác nhận hoàn tất rà soát', exact: true }).click()
    await review.getByRole('alert').waitFor()
    assert.equal(await review.getByRole('button', { name: 'Xác nhận hoàn tất rà soát', exact: true }).isEnabled(), false)
    assert.equal(confirmations, 1)
    await review.getByRole('button', { name: 'Tải lại danh sách', exact: true }).click()
    await review.locator('summary').click()
    await review.getByRole('checkbox').check()
    const oldHistory = historyRequests
    await review.getByRole('button', { name: 'Xác nhận hoàn tất rà soát', exact: true }).click()
    await page.locator('.timeline-overview').getByText('Tiến độ tổng: 0%', { exact: true }).waitFor()
    await stage.getByText(/Chưa có lịch sử cập nhật/).waitFor()
    assert.equal(confirmations, 2)
    assert.equal(await stage.getAttribute('open'), '')
    assert.ok(historyRequests > oldHistory)
    await page.getByRole('button', { name: 'Document', exact: true }).click()
    await page.locator('.timeline-overview').getByText('Tiến độ tổng: 20%', { exact: true }).waitFor()
    await page.getByRole('button', { name: 'Registration', exact: true }).click()
    await page.locator('.timeline-registration').getByText(/Trường đã cập nhật/).waitFor()
    assert.equal(await stage.getAttribute('open'), '')
    await stage.getByText('Chưa bắt đầu', { exact: true }).waitFor()
    const previous = treeRequests
    await page.getByRole('button', { name: 'Other', exact: true }).click()
    await page.getByTestId('done').getByText('Other done').waitFor()
    await page.getByRole('button', { name: 'Failed', exact: true }).click()
    await page.getByTestId('done').getByText('Failed done').waitFor()
    assert.equal(treeRequests, previous)
    // A return from another tab/window obtains fresh sources without polling.
    completed = false
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await page.locator('.timeline-overview').getByText('Tiến độ tổng: 0%', { exact: true }).waitFor()
    waived = true; confirmed = true
    await page.getByRole('button', {name:'Tải lại giấy tờ', exact:true}).click()
    await review.getByText(/Đã rà soát — toàn bộ giấy tờ được miễn/).waitFor()
    await review.locator('summary').click()
    assert.equal(await review.locator('tbody tr').count(), 6)
    assert.equal(await review.getByRole('cell', {name:'Được miễn',exact:true}).count(), 6)
    assert.equal(await review.getByRole('button', {name:'Xác nhận hoàn tất rà soát',exact:true}).count(), 0)
    student = true; confirmed = false
    await page.getByRole('button', { name: 'Student', exact: true }).click()
    await review.getByText('Chưa hoàn tất rà soát giấy tờ.', { exact: true }).waitFor()
    assert.equal(await review.getByRole('button', { name: 'Xác nhận hoàn tất rà soát', exact: true }).count(), 0)
    assert.deepEqual(errors, [])
    assert.deepEqual(unexpected, [])
  } finally { await browser?.close(); await server.close() }
})
