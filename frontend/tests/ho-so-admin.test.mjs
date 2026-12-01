// Real Admin components; all APIs are fulfilled in memory. No Laravel/database access.
import assert from 'node:assert/strict'
import { expect } from 'playwright/test'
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
          import 'bootstrap/dist/css/bootstrap.min.css'; import '/src/index.css';
          import {AuthContext} from '/src/components/AuthContext.js';
          import Guard from '/src/routes/ProtectedRoute.jsx';
          import Editor from '/src/pages/admin/HoSoChinhSua.jsx';
          import Detail from '/src/pages/admin/HoSoChiTiet.jsx'; import List from '/src/pages/admin/HoSoDanhSach.jsx';
          import api from '/src/api/client.js'; api.defaults.baseURL='/api';
          const query=new URLSearchParams(location.search), role=query.get('role')||'ADMIN';
          const el=React.createElement;
          createRoot(document.getElementById('root')).render(
            el(AuthContext.Provider,{value:{user:{role},status:'ready'}},
              el(MemoryRouter,{initialEntries:[query.get('list') ? '/admin/ho-so' : query.get('edit') ? '/admin/ho-so/2/sua' : '/admin/ho-so/2']},
                el(Routes,null,el(Route,{element:el(Guard,{role:'ADMIN'})},
                  el(Route,{path:'/admin/ho-so',element:el(List)}), el(Route,{path:'/admin/ho-so/:id/sua',element:el(Editor)}),
                  el(Route,{path:'/admin/ho-so/:id',element:el(Detail)})),
                  el(Route,{path:'*',element:el('p',null,'Outside Admin')})))));`
      },
      configureServer(vite) {
        vite.middlewares.use('/__hoso_test__', async (_req, res, next) => {
          try {
            res.setHeader('Content-Type', 'text/html')
            res.end(await vite.transformIndexHtml('/__hoso_test__',
              `<html lang="vi"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`))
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
      if (path === '/api/ho-so-du-hoc/2/giay-to-bo-sung') return send({data:{san_sang:true,can_tao:false,ho_so:file,truong_da_nop:[],items:[],pagination:{current_page:1,last_page:1,total:0}}})
      if (path.endsWith('/nhat-ky')) { state.historyReads++; if(state.confirmed && state.failNotes)return send({message:'Mock journal failure'},503);return send({data:{items:file.ghi_chu_ho_so.map(note=>({key:'note-'+note.id,noi_dung:note.noi_dung,nguoi_thuc_hien:'HP',ghi_chu:[]})),pagination}}) }
      if (path.endsWith('/quy-trinh-buoc-03')) return send({ data: { san_sang: false } })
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
      async page(query = '', configure) { const page = await context.newPage(); if (configure) await configure(page); await page.goto(origin + '/__hoso_test__' + query); return page },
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
        await a.getByRole('combobox', { name: 'Nhân viên phụ trách *', exact: true }).click()
        await a.getByRole('option', { name: /Nhân viên 2/ }).click()
        await b.getByRole('combobox', { name: 'Nhân viên phụ trách *', exact: true }).click()
        await b.getByRole('option', { name: /Nhân viên 2/ }).click()
      }
      await a.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
      await a.getByRole('heading', { name: h.file.hoc_sinh.ho_ten, exact: true }).waitFor()
      await b.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
      await b.getByRole('alert').getByText(/Thông tin hồ sơ đã thay đổi/).waitFor()
      assert.equal(await b.getByRole('button', { name: 'Lưu thay đổi', exact: true }).isEnabled(), false)
      assert.equal(h.state.saves, 2)
      assert.equal(field === 'notes' ? h.file.ghi_chu : h.file.nhan_vien_id, field === 'notes' ? 'Admin A' : 2)
      await b.getByRole('button', { name: 'Tải lại hồ sơ', exact: true }).click()
      await b.getByLabel('Ghi chú tổng quát', { exact: true }).waitFor()
      assert.equal(await b.getByLabel(field === 'notes' ? 'Ghi chú tổng quát' : 'Nhân viên phụ trách *', { exact: true }).inputValue(), field === 'notes' ? 'Admin A' : 'Nhân viên 2 — NV2')
      await b.getByLabel('Ghi chú tổng quát', { exact: true }).fill('Đã kiểm tra lại')
      await b.getByRole('button', { name: 'Lưu thay đổi', exact: true }).click()
      await b.getByRole('heading', { name: h.file.hoc_sinh.ho_ten, exact: true }).waitFor()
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
      await page.getByRole('tab', { name: 'Nhật ký hồ sơ', exact: true }).click()
      await page.getByRole('region',{name:'Nhật ký hồ sơ',exact:true}).getByText('Chưa có hoạt động được ghi nhận.',{exact:true}).waitFor()
      await page.getByRole('tab', { name: 'Đăng ký trường', exact: true }).click()
      await page.getByRole('button', { name: 'Lịch sử lựa chọn', exact: true }).click()
      await page.getByText('Chưa có lịch sử lựa chọn.', { exact: true }).waitFor()
      await page.getByRole('tab', { name: 'Thông tin & trạng thái', exact: true }).click()
      await page.getByLabel('Chuyển sang', { exact: true }).selectOption('TAM_DUNG')
      await page.getByLabel('Lý do thay đổi trạng thái *', { exact: true }).fill('Bản nháp cần giữ')
      await page.getByRole('tab', { name: 'Giấy tờ', exact: true }).click()
      const review = page.getByRole('region', { name: 'Rà soát giấy tờ', exact: true })
      assert.equal(await review.count(), 0)
      h.state.confirmed = true
      h.file.ghi_chu_ho_so = [{ id: 10, noi_dung: 'HP đã cập nhật danh sách giấy tờ.', cho_hoc_sinh_xem: false }]
      await page.evaluate(() => window.dispatchEvent(new CustomEvent('ho-so:nguon-thay-doi', { detail: '2' })))
      await page.getByRole('tab', { name: 'Nhật ký hồ sơ', exact: true }).click()
      const notes = page.getByRole('region', { name: 'Nhật ký hồ sơ', exact: true })
      if (failNotes) {
        await notes.getByRole('alert').waitFor()
        h.state.failNotes = false
        await notes.getByRole('button', { name: 'Tải lại', exact: true }).click()
      }
      await notes.getByText('HP đã cập nhật danh sách giấy tờ.', { exact: true }).waitFor()
      assert.equal(await stage.getAttribute('open'), '')
      await page.getByRole('tab', { name: 'Đăng ký trường', exact: true }).click()
      assert.equal(await page.getByRole('button', { name: 'Ẩn lịch sử lựa chọn', exact: true }).count(), 1)
      assert.equal(await page.getByLabel('Lý do thay đổi trạng thái *', { exact: true }).inputValue(), 'Bản nháp cần giữ')
      assert.equal(navigations, 0); assert.equal(h.state.confirmations, 0)
      assert.equal(h.state.detailReads, 1)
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

test('Dashboard keeps 13 stages and 18 steps, edits inline, paginates history and respects read-only status', async () => {
  const h = await fixture()
  try {
    const stages = Array.from({ length: 18 }, (_, i) => ({ id: i + 1, ma_giai_doan: `STEP_${i + 1}`, ten_giai_doan: `Giai đoạn ${i + 1}`, thu_tu: i + 1,
      cach_xac_dinh: i === 2 ? 'TU_BUOC_CON' : i === 13 ? 'TU_GIAY_TO' : 'THU_CONG', trang_thai_hieu_luc: i === 0 ? 'PROCESSING' : 'NOT_STARTED',
      ngay_bat_dau: i === 0 ? '2026-01-01T00:00:00Z' : null, can_cap_nhat: ![2, 13].includes(i), can_xem_lich_su: ![2, 13].includes(i), phien_ban: 3, canh_bao: [], buoc_con: [] }))
    stages[2].ma_giai_doan='CHUAN_BI_XU_LY_GIAY_TO'
    ;['CHUAN_BI_GIAY_TO','DICH_THUAT_HO_SO','XIN_TEM_TIM','XIN_TEM_VANG','HOAN_THIEN_HO_SO'].forEach((code,i)=>{stages[13+i].ma_giai_doan=code;stages[13+i].quy_trinh_buoc03=true})
    stages[2].buoc_con = stages.slice(13)
    let conflict = false, saves = 0, backendPercent = null, treeReads = 0
    const historyPages = []
    const page = await h.page('', async page => {
      page.on('dialog', d => d.accept())
      await page.route('**/api/ho-so-du-hoc/2/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname
        const send = (data, status = 200) => route.fulfill({ status, json: data })
        if (path.endsWith('/tien-do')) { treeReads++; return send({ data: { ho_so: h.file, quyen: { can_cap_nhat: h.file.trang_thai === 'DANG_XU_LY', t2_san_sang: true }, canh_bao: [],
          items: stages.slice(0, 13).map(s => ({ ...s, can_cap_nhat: s.can_cap_nhat && h.file.trang_thai === 'DANG_XU_LY' })),
          tong_hop: { so_giai_doan_hoan_thanh: 0, so_giai_doan_ap_dung: 13, so_ban_ghi_da_khoi_tao: 18, phan_tram: backendPercent },
          giay_to: { so_hoan_thanh: 1, so_ap_dung: 10, da_xac_nhan: false } } }) }
        if (path.endsWith('/tien-do/1') && req.method() === 'PATCH') {
          saves++; const payload = req.postDataJSON(); assert.equal(payload.phien_ban, stages[0].phien_ban)
          if (conflict) return send({ message: 'Phiên bản đã thay đổi. Hãy tải lại tiến độ.' }, 409)
          stages[0].noi_dung_cong_khai = payload.noi_dung_cong_khai; stages[0].phien_ban++
          return send({ message: 'Đã lưu bước đang thực hiện.' })
        }
        if (path.endsWith('/nhat-ky')) {
          const n = Number(url.searchParams.get('page')); historyPages.push(n)
          return send({ data: { items: [{ key: 'stage-'+n, noi_dung: `Lịch sử trang ${n}`, nguoi_thuc_hien:'HP', ghi_chu:[] }], pagination: { current_page: n, last_page: 2 } } })
        }
        if (path.endsWith('/trang-thai')) {
          assert.deepEqual(req.postDataJSON(), { trang_thai: 'TAM_DUNG', trang_thai_hien_tai: 'DANG_XU_LY', ly_do: 'Chờ giấy tờ' })
          h.file.trang_thai = 'TAM_DUNG'; return send({ data: h.file })
        }
        return route.fallback()
      })
    })
    await page.locator('.timeline-list').first().waitFor()
    assert.deepEqual(await page.getByRole('tab').allTextContents(), ['Tiến độ', 'Giấy tờ', 'Hợp đồng & Thanh toán', 'Đăng ký trường', 'Nhật ký hồ sơ', 'Thông tin & trạng thái'])
    assert.equal(await page.locator('.dossier-tab-content:visible').count(), 1)
    assert.equal(await page.locator('.dossier-timeline > .timeline-list > li').count(), 13)
    assert.equal(await page.locator('.timeline-stage').count(), 13)
    assert.equal(await page.getByText('5 bước chi tiết',{exact:true}).count(),0)
    assert.deepEqual((await page.locator('.timeline-children .b03-stage-line > strong').allTextContents()).map(text=>text.trim()),['Chuẩn bị giấy tờ','Dịch thuật công chứng','Xin tem vàng','Xin tem tím','Hoàn thiện hồ sơ'])
    assert.equal(await page.locator('.timeline-stage > details[open]').count(), 1)
    assert.equal(await page.locator('.dossier-overview progress').count(), 0)
    await page.getByText('Chưa đủ dữ liệu tính tỷ lệ', { exact: true }).waitFor()
    if (process.env.B03_VISUAL_DIR) {
      const step03=page.locator('.dossier-timeline > .timeline-list > li').nth(2).locator(':scope > details > summary');
      await step03.click();
      for(const width of [1440,390]) {
        await page.setViewportSize({width,height:1000});
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
        await page.screenshot({path:process.env.B03_VISUAL_DIR+'/admin-progress-'+width+'.png',fullPage:true});
      }
      await page.setViewportSize({width:1440,height:1000});
    }
    backendPercent = 37.5
    await page.getByRole('tab', { name: 'Thông tin & trạng thái', exact: true }).click()
    await page.getByRole('button', { name: 'Tải lại hồ sơ', exact: true }).click()
    await page.getByRole('tab', { name: 'Tiến độ', exact: true }).click()
    await page.getByText('37,5%', { exact: true }).waitFor()
    assert.equal(await page.getByRole('progressbar', { name: 'Tiến độ tổng', exact: true }).getAttribute('value'), '37.5')
    const active = page.locator('.timeline-stage').first()
    await active.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    assert.equal(await active.locator('.timeline-form').count(), 1)
    await active.getByLabel('Nội dung học sinh được xem', { exact: true }).fill('Cần kiểm tra giấy tờ')
    const readsBeforeTabs=treeReads
    await page.getByRole('tab', { name: 'Giấy tờ', exact: true }).click()
    await page.getByRole('tab', { name: 'Tiến độ', exact: true }).click()
    assert.equal(treeReads,readsBeforeTabs,'Tab switching must not refetch progress')
    assert.equal(await active.getByLabel('Nội dung học sinh được xem', { exact: true }).inputValue(), 'Cần kiểm tra giấy tờ')
    await active.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await page.getByText('Đã lưu bước đang thực hiện.', { exact: true }).waitFor()
    assert.equal(await page.locator('.timeline-form').count(), 0)
    await active.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    conflict = true
    await active.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await active.getByRole('alert').waitFor()
    assert.equal(await active.getByRole('button', { name: 'Lưu tiến độ', exact: true }).isEnabled(), false)
    await active.getByRole('button', { name: 'Tải lại tiến độ', exact: true }).click()
    await page.getByRole('tab', { name: 'Nhật ký hồ sơ', exact: true }).click()
    await page.getByText('Lịch sử trang 1', { exact: true }).waitFor()
    await page.getByRole('region',{name:'Nhật ký hồ sơ',exact:true}).getByRole('button', { name: 'Sau', exact: true }).click()
    await page.getByText('Lịch sử trang 2', { exact: true }).waitFor()
    assert.deepEqual(historyPages, [1, 2]); assert.equal(saves, 2)
    if (process.env.B03_VISUAL_DIR) for(const width of [1440,390]) {
      await page.setViewportSize({width,height:1000});
      await page.screenshot({path:process.env.B03_VISUAL_DIR+'/admin-journal-'+width+'.png',fullPage:true});
    }
    await page.setViewportSize({width:1440,height:1000});
    await page.getByRole('tab', { name: 'Tiến độ', exact: true }).focus()
    await page.keyboard.press('End')
    assert.equal(await page.getByRole('tab', { name: 'Thông tin & trạng thái', exact: true }).getAttribute('aria-selected'), 'true')
    await page.getByLabel('Chuyển sang', { exact: true }).selectOption('TAM_DUNG')
    await page.getByLabel('Lý do thay đổi trạng thái *', { exact: true }).fill('Chờ giấy tờ')
    await page.getByRole('button', { name: 'Cập nhật trạng thái', exact: true }).click()
    await page.getByText('Đã chuyển hồ sơ sang “Tạm dừng”.', { exact: true }).waitFor()
    await page.getByRole('tab', { name: 'Tiến độ', exact: true }).click()
    await page.getByText('Tiến độ hiện chỉ được xem.', { exact: true }).waitFor()
    assert.equal(await page.getByRole('button', { name: 'Cập nhật', exact: true }).count(), 0)
    await page.getByRole('tab', { name: 'Đăng ký trường', exact: true }).click()
    assert.equal(await page.getByRole('button', { name: 'Thêm đăng ký', exact: true }).count(), 0)
    assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, [])
  } finally { await h.close() }
})

test('Compact document rows preserve upload, preview, download and scan approval without legacy actions', async () => {
  const h = await fixture()
  try {
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jSxkAAAAASUVORK5CYII=', 'base64')
    const doc = { id: 1, can_tai_file: true, tiep_nhan: {scan_da_duyet:false,so_ban_can_nop:3,huong_dan_nop:'Nộp 3 bản sao'}, yeu_cau_nop: true, checklist_san_sang: true, loai_giay_to: { ten_loai: 'Hộ chiếu', mo_ta: 'Bản hộ chiếu' }, trang_thai: 'NOT_SUBMITTED', trang_thai_ban_giay: 'CHUA_NHAN', phien_ban_cap_nhat: 1, phien_ban_hien_tai: null }
    const actions = []
    const page = await h.page('', async page => page.route('**/api/ho-so-du-hoc/2/giay-to**', async route => {
      const req = route.request(), path = new URL(req.url()).pathname, base = '/api/ho-so-du-hoc/2/giay-to'
      const send = data => route.fulfill({ json: { data } })
      if (path === base + '-bo-sung') return send({san_sang:true,can_tao:false,ho_so:h.file,truong_da_nop:[],items:[],pagination:{current_page:1,last_page:1,total:0}})
      if (path.endsWith('/quy-trinh-buoc-03')) return send({san_sang:true,checklist_san_sang:true,can_cap_nhat:true,items:[{id:doc.id,phien_ban_cap_nhat:doc.phien_ban_cap_nhat,thieu:[],ban_cu:[]}],thieu:[],buoc:{}})
      if (path === base) return send({ ho_so: h.file, items: [doc], pagination })
      if (path === base + '/1') return send(doc)
      if (path.endsWith('/file')) return route.fulfill({ contentType: 'image/png', body: png })
      if (path.endsWith('/duyet-theo-lo')) {
        const {items}=req.postDataJSON();assert.equal(items.length,1)
        const item=items[0];assert.equal(item.id,1);assert.equal(item.phien_ban_cap_nhat,doc.phien_ban_cap_nhat);assert.equal(item.phien_ban_giay_to_id,3);assert.equal(item.thao_tac,'DUYET')
        actions.push('DUYET');doc.trang_thai='COMPLETED';doc.phien_ban_hien_tai.trang_thai_duyet='CHAP_NHAN';doc.tiep_nhan.scan_da_duyet=true;doc.phien_ban_cap_nhat++
        return send(doc)
      }
      if (path.endsWith('/phien-ban') && req.method() === 'POST') {
        assert.match(req.postData(), /passport.png/); actions.push('TAI_LEN'); doc.trang_thai = 'SUBMITTED'; doc.phien_ban_cap_nhat++
        doc.phien_ban_hien_tai = { id: 3, so_phien_ban: 1, ten_file_goc: 'passport.png', mime_type: 'image/png', trang_thai_duyet: 'CHO_DUYET', kich_thuoc: png.length }
        return send(doc)
      }
      if (path.endsWith('/phien-ban')) return send({ items: doc.phien_ban_hien_tai ? [doc.phien_ban_hien_tai] : [], pagination })
      if (path.endsWith('/lich-su')) return send({ items: [], pagination })
      return route.fallback()
    }))
    await page.getByRole('tab', { name: 'Giấy tờ', exact: true }).click()
    assert.equal(await page.getByRole('button', { name: 'Xem giấy tờ', exact: true }).count(), 0)
    await page.getByRole('button', { name: 'Mở Hộ chiếu', exact: true }).click()
    const detail = page.getByRole('region', { name: 'Chi tiết giấy tờ', exact: true })
    await detail.getByRole('button', { name: 'Tải file lên', exact: true }).click()
    await detail.getByLabel('JPG/JPEG, PNG hoặc PDF · tối đa 10 MB').setInputFiles({ name: 'passport.png', mimeType: 'image/png', buffer: png })
    await detail.getByRole('button', { name: 'Tải lên', exact: true }).click()
    await expect(detail.getByRole('status')).toContainText('Đã tải phiên bản mới')
    await expect(detail.getByRole('heading',{name:'File hiện hành',exact:true})).toBeVisible()
    await detail.getByRole('button', { name: 'Xem file', exact: true }).first().click()
    await detail.getByRole('img', { name: 'passport.png', exact: true }).waitFor()
    await detail.getByRole('button', { name: 'Đóng xem file', exact: true }).click()
    const downloaded = page.waitForEvent('download')
    await detail.getByRole('button', { name: 'Tải file', exact: true }).first().click()
    assert.equal((await downloaded).suggestedFilename(), 'passport.png')
    await page.getByRole('dialog').getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
    await page.locator('[data-document-id="1"]').getByRole('checkbox').check()
    await page.getByRole('region',{name:'Thao tác giấy tờ đã chọn'}).getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click()
    await page.getByRole('dialog').getByRole('button',{name:'Lưu kết quả 1 giấy tờ',exact:true}).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    assert.deepEqual(actions, ['TAI_LEN', 'DUYET'])
    await page.locator('.b03-document-table').getByText('Hợp lệ', { exact: true }).waitFor()
    assert.equal(await detail.count(), 0)
    assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, [])
  } finally { await h.close() }
})

test('School tab preserves add, result, official selection, history and withdrawal workflows', async () => {
  const h = await fixture()
  try {
    const program = id => ({ id, truong: { ten_truong: `Trường ${id}` }, ten_chuong_trinh: `Chương trình ${id}`, he_du_hoc: { ma_he: 'D4-1' }, thang_nhap_hoc: 12, nam_tuyen_sinh: 2026 })
    const registrations = [1, 2].map(id => ({ id, chuong_trinh_truong_id: id, chuong_trinh: program(id), trang_thai: 'CHUAN_BI', phien_ban_cap_nhat: 1 }))
    const selection = { chuong_trinh_hien_tai_id: null, dang_ky_chinh_thuc_id: null, phien_ban_lua_chon: 0, items: [], pagination }
    const mutations = [], historyPages = []
    const page = await h.page('', async page => {
      page.on('dialog', dialog => dialog.accept())
      await page.route('**/api/ho-so-du-hoc/2/dang-ky-truong**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname, base = '/api/ho-so-du-hoc/2/dang-ky-truong'
        const send = (data, message = '') => route.fulfill({ json: { data, message } })
        if (path === base) {
          if (req.method() === 'POST') {
            assert.deepEqual(req.postDataJSON(), { chuong_trinh_truong_id: 3, ghi_chu: 'Đã trao đổi' }); mutations.push('ADD')
            registrations.push({ id: 3, chuong_trinh_truong_id: 3, chuong_trinh: program(3), trang_thai: 'CHUAN_BI', phien_ban_cap_nhat: 1 })
            return send({}, 'Đã thêm đăng ký.')
          }
          return send({ ho_so: h.file, items: registrations, pagination })
        }
        if (path.endsWith('/chuong-trinh')) return send({ items: [{ ...program(3), truong: 'Trường 3', he_du_hoc: 'D4-1', can_xac_minh_han_nop: true }], pagination })
        if (path.endsWith('/lua-chon-chinh-thuc')) {
          if (req.method() === 'PATCH') {
            const data = req.postDataJSON(); assert.equal(data.phien_ban_lua_chon, selection.phien_ban_lua_chon)
            assert.equal(data.chuong_trinh_hien_tai_id, selection.chuong_trinh_hien_tai_id)
            mutations.push(data.dang_ky_truong_id ? 'CHOOSE' : 'CLEAR')
            selection.dang_ky_chinh_thuc_id = data.dang_ky_truong_id
            selection.chuong_trinh_hien_tai_id = data.dang_ky_truong_id
            selection.chuong_trinh_hien_tai = data.dang_ky_truong_id ? program(data.dang_ky_truong_id) : null
            selection.phien_ban_lua_chon++
            return send({}, 'Đã lưu lựa chọn.')
          }
          return send(selection)
        }
        if (path.endsWith('/ghi-nhan')) {
          const data = req.postDataJSON(); assert.equal(data.phien_ban_cap_nhat, 1); assert.equal(data.trang_thai_hien_tai, 'CHUAN_BI')
          assert.equal(data.trang_thai, 'DAU'); assert.ok(data.ngay_nop); assert.ok(data.ngay_ket_qua)
          Object.assign(registrations[0], data); registrations[0].phien_ban_cap_nhat++; mutations.push('RESULT')
          return send({}, 'Đã lưu kết quả.')
        }
        if (path.endsWith('/rut')) { assert.equal(req.postDataJSON().ly_do, 'Thay đổi nguyện vọng'); registrations[1].trang_thai = 'RUT'; mutations.push('WITHDRAW'); return send({}, 'Đã rút đăng ký.') }
        if (path.endsWith('/lich-su')) {
          const n = Number(url.searchParams.get('page')); historyPages.push(n)
          return send({ items: [{ id: n, su_kien: 'TAO', trang_thai_sau: 'CHUAN_BI', ly_do: `Sự kiện trang ${n}` }], pagination: { total: 2, last_page: 2, current_page: n } })
        }
        const row = registrations.find(r => path === base + '/' + r.id)
        if (row) return send(row)
        return route.fallback()
      })
    })
    await page.getByRole('tab', { name: 'Đăng ký trường', exact: true }).click()
    await page.getByRole('button', { name: 'Thêm đăng ký', exact: true }).click()
    await page.getByRole('radio').check()
    await page.getByLabel('Ghi chú nội bộ (không hiển thị cho học sinh)', { exact: true }).fill('Đã trao đổi')
    await page.getByRole('button', { name: 'Lưu đăng ký', exact: true }).click()
    await page.getByText('Đã thêm đăng ký.', { exact: true }).waitFor()
    const first = page.locator('.dk-table tbody tr').filter({ hasText: 'Trường 1' })
    const detail = page.getByRole('region', { name: 'Thông tin đăng ký', exact: true })
    await first.getByRole('button', { name: 'Cập nhật thông tin', exact: true }).click()
    await detail.getByLabel('Ngày giờ thực tế đã nộp hồ sơ cho trường * (múi giờ thiết bị)', { exact: true }).fill('2026-01-01T09:00')
    await detail.getByLabel('Thông tin cần ghi nhận *', { exact: true }).selectOption('DAU')
    await detail.getByLabel('Ngày kết quả * (múi giờ thiết bị)', { exact: true }).fill('2026-01-02T09:00')
    await detail.getByLabel('Nội dung kết quả * — học sinh được xem', { exact: true }).fill('Đã có xác nhận từ trường')
    await detail.getByRole('button', { name: 'Lưu thông tin', exact: true }).click()
    await first.getByRole('button', { name: 'Chọn chính thức', exact: true }).click()
    await detail.getByRole('button', { name: 'Xác nhận chọn trường chính thức', exact: true }).click()
    const official = page.getByRole('region', { name: 'Trường chính thức', exact: true })
    await official.getByText('Chương trình 1', { exact: true }).waitFor()
    await official.getByRole('button', { name: 'Lịch sử lựa chọn', exact: true }).click()
    await official.getByText('Chưa có lịch sử lựa chọn.', { exact: true }).waitFor()
    await official.getByRole('button', { name: 'Bỏ lựa chọn hiện tại', exact: true }).click()
    await official.getByLabel('Lý do (nội bộ) *', { exact: true }).fill('Cần xác nhận lại')
    await official.getByRole('button', { name: 'Xác nhận bỏ lựa chọn', exact: true }).click()
    await official.getByText(/Chưa chọn trường chính thức/).waitFor()
    await first.getByRole('button', { name: 'Chi tiết & lịch sử', exact: true }).click()
    await detail.getByText('Sự kiện trang 1', { exact: true }).waitFor()
    await detail.getByRole('button', { name: 'Sau', exact: true }).click()
    await detail.getByText('Sự kiện trang 2', { exact: true }).waitFor()
    await page.locator('.dk-table tbody tr').filter({ hasText: 'Trường 2' }).getByRole('button', { name: 'Rút đăng ký', exact: true }).click()
    await detail.getByLabel('Lý do rút đăng ký * (nội bộ)', { exact: true }).fill('Thay đổi nguyện vọng')
    await detail.getByRole('button', { name: 'Xác nhận rút', exact: true }).click()
    await page.getByText('Đã rút đăng ký.', { exact: true }).waitFor()
    assert.deepEqual(mutations, ['ADD', 'RESULT', 'CHOOSE', 'CLEAR', 'WITHDRAW'])
    assert.deepEqual(historyPages, [1, 2])
    assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, [])
  } finally { await h.close() }
})


test('Dossier list statistics and status controls preserve transition rules', async()=>{
 const h=await fixture();
 try {
  const writes=[];let reject=false;
  const page=await h.page('?list=1',async p=>{
   p.on('dialog',d=>d.accept());
   await p.route('**/api/ho-so-du-hoc*',r=>r.fulfill({json:{data:{items:[h.file],pagination}}}));
   await p.route('**/api/ho-so-du-hoc/2/trang-thai',r=>{
    writes.push(r.request().postDataJSON());
    if(reject)return r.fulfill({status:409,json:{message:'Hồ sơ đã thay đổi. Hãy tải lại.'}});
    h.file.trang_thai=r.request().postDataJSON().trang_thai;return r.fulfill({json:{data:h.file}});
   });
  });
  await expect(page.locator('[data-dossier-metric]')).toHaveText(['1','1','1','1','1']);
  for(const width of [1440,1280,1180,820,390,320]) {
   await page.setViewportSize({width,height:900});
   const cards=await page.locator('.hp-dossier-stat').evaluateAll(es=>es.map(e=>({height:e.getBoundingClientRect().height,overflow:e.scrollWidth>e.clientWidth,label:getComputedStyle(e.querySelector('h2')).fontSize,wrap:getComputedStyle(e.querySelector('h2')).whiteSpace,value:getComputedStyle(e.querySelector('strong')).fontSize})));
   assert(cards.every(c=>!c.overflow&&c.wrap==='nowrap'&&parseFloat(c.label)<=16&&parseFloat(c.value)>=30));
   assert(cards.every(c=>Math.abs(c.height-cards[0].height)<1));
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
   await page.screenshot({path:'../work/dossier-list/stats-'+width+'.png',fullPage:true});
  }
  await page.getByTitle('Xem chi tiết và quản lý trạng thái hồ sơ').click();
  await page.getByRole('tab',{name:'Thông tin & trạng thái',exact:true}).click();
  const select=page.getByLabel('Chuyển sang',{exact:true}),save=page.getByRole('button',{name:'Cập nhật trạng thái',exact:true});
  await expect(select.locator('option')).toHaveText(['Chọn trạng thái','Tạm dừng','Đã đóng','Đã hủy']);
  await select.selectOption('TAM_DUNG');await save.click();assert.equal(writes.length,0);
  await page.getByLabel('Lý do thay đổi trạng thái *',{exact:true}).fill('Chờ giấy tờ');await save.click();
  await expect(page.getByText('Đã chuyển hồ sơ sang “Tạm dừng”.',{exact:true})).toBeVisible();
  assert.deepEqual(writes[0],{trang_thai:'TAM_DUNG',trang_thai_hien_tai:'DANG_XU_LY',ly_do:'Chờ giấy tờ'});
  await expect(select.locator('option')).toHaveText(['Chọn trạng thái','Đang xử lý','Đã đóng','Đã hủy']);
  reject=true;await select.selectOption('DANG_XU_LY');await save.click();await expect(page.getByRole('alert')).toContainText('Hồ sơ đã thay đổi');await expect(save).toBeDisabled();
  reject=false;h.file.trang_thai='DA_DONG';await page.getByRole('button',{name:'Tải lại hồ sơ',exact:true}).click();
  await expect(select.locator('option')).toHaveText(['Chọn trạng thái','Đang xử lý']);
  h.file.trang_thai='DA_HUY';await page.getByRole('button',{name:'Tải lại hồ sơ',exact:true}).click();
  await expect(page.getByText('Hồ sơ đã hủy chỉ được tra cứu, không thể mở lại.',{exact:true})).toBeVisible();await expect(select).toHaveCount(0);
  assert.deepEqual(h.errors,[]);assert.deepEqual(h.unexpected,[]);
 }finally{await h.close()}
})


test('Admin detail tab opens status controls and confirms before saving',async()=>{
 const h=await fixture();try{
  const writes=[],dialogs=[];let accept=false;
  const page=await h.page('?list=1',async p=>{
   p.on('dialog',async d=>{dialogs.push(d.message());if(accept)await d.accept();else await d.dismiss()});
   await p.route('**/api/ho-so-du-hoc*',r=>r.fulfill({json:{data:{items:[h.file],pagination}}}));
   await p.route('**/api/ho-so-du-hoc/2/trang-thai',r=>{writes.push(r.request().postDataJSON());h.file.trang_thai=writes.at(-1).trang_thai;return r.fulfill({json:{data:h.file}})});
  });
  await expect(page.getByRole('link',{name:/Đổi trạng thái/})).toHaveCount(0);
  const shortcut=page.getByRole('link',{name:'Chi tiết',exact:true});await expect(shortcut).toHaveAttribute('href','/admin/ho-so/2');
  await expect(page.getByRole('link',{name:'Sửa',exact:true})).toHaveAttribute('href','/admin/ho-so/2/sua');
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await shortcut.scrollIntoViewIfNeeded();await expect(shortcut).toBeInViewport();assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);await page.screenshot({path:'../work/dossier-status/list-'+width+'.png',fullPage:true})}
  await shortcut.click();await page.getByRole('tab',{name:'Thông tin & trạng thái',exact:true}).click();await expect(page.getByRole('tab',{name:'Thông tin & trạng thái',exact:true})).toHaveAttribute('aria-selected','true');
  const select=page.getByLabel('Chuyển sang',{exact:true}),save=page.getByRole('button',{name:'Cập nhật trạng thái',exact:true});
  await expect(page.locator('.hp-info-tab .hp-info-card').first()).toHaveClass(/hp-info-status/);
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await select.scrollIntoViewIfNeeded();assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);await page.screenshot({path:'../work/dossier-status/detail-'+width+'.png',fullPage:true})}
  await expect(select.locator('option')).toHaveText(['Chọn trạng thái','Tạm dừng','Đã đóng','Đã hủy']);
  await select.selectOption('TAM_DUNG');await save.click();assert.equal(dialogs.length,0);assert.equal(writes.length,0);
  await page.getByLabel('Lý do thay đổi trạng thái *',{exact:true}).fill('Chờ giấy tờ');await save.click();assert.equal(writes.length,0);assert.match(dialogs.at(-1),/Chuyển hồ sơ MOCK-2 sang “Tạm dừng”/);
  accept=true;await save.click();await expect(page.getByText('Đã chuyển hồ sơ sang “Tạm dừng”.',{exact:true})).toBeVisible();assert.deepEqual(writes[0],{trang_thai:'TAM_DUNG',trang_thai_hien_tai:'DANG_XU_LY',ly_do:'Chờ giấy tờ'});
  await select.selectOption('DA_HUY');await page.getByLabel('Lý do thay đổi trạng thái *',{exact:true}).fill('Kiểm tra cảnh báo');accept=false;await save.click();assert.match(dialogs.at(-1),/Hồ sơ đã hủy không thể mở lại/);assert.equal(writes.length,1);
  assert.deepEqual(h.errors,[]);assert.deepEqual(h.unexpected,[]);
 }finally{await h.close()}
})
