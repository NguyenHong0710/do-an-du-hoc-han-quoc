// Run with node --test tests/timeline-refresh.test.mjs. Requires Playwright + Edge.
// All API requests are fulfilled in memory; this test never contacts Laravel.
import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import { fileURLToPath } from 'node:url'
import { test } from 'node:test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

const { chromium } = createRequire(import.meta.url)('playwright')
const root = fileURLToPath(new URL('../', import.meta.url))
const entry = 'virtual:timeline-refresh-test'
const stage = (id, code, name, children = []) => ({
  id, ma_giai_doan: code, ten_giai_doan: name, thu_tu: id,
  cach_xac_dinh: children.length ? 'TU_BUOC_CON' : 'THU_CONG',
  trang_thai_hieu_luc: 'NOT_STARTED', du_lieu_hop_le: true,
  phien_ban: 0, can_cap_nhat: !children.length, can_xem_lich_su: !children.length,
  ngay_bat_dau: null, ngay_hoan_thanh: null, cap_nhat_luc: null,
  canh_bao: [], buoc_con: children,
})

test('Timeline preserves open steps and refreshes history without using a real API', async () => {
  const server = await createServer({
    root, configFile: false, cacheDir: root + '/node_modules/.vite-timeline-test', plugins: [react(), {
      name: 'timeline-refresh-fixture',
      resolveId(id) { if (id === entry) return '\0' + entry },
      load(id) {
        if (id !== '\0' + entry) return
        return `
          import React, { useState } from 'react';
          import { createRoot } from 'react-dom/client';
          import { BrowserRouter } from 'react-router-dom';
          import { AuthContext } from '/src/components/AuthContext.js';
          import api from '/src/api/client.js';
          import Panel from '/src/pages/timeline/TienDoHoSoPanel.jsx';
          api.defaults.baseURL = '/api';
          function Fixture() {
            const [id, setId] = useState(2);
            return React.createElement(BrowserRouter, null,
              React.createElement(AuthContext.Provider, { value: { user: { role: new URLSearchParams(location.search).get('role') || 'ADMIN' } } },
                React.createElement('button', { onClick: () => setId(3) }, 'Switch dossier'),
                React.createElement(Panel, { hoSoId: id })));
          }
          createRoot(document.getElementById('root')).render(React.createElement(Fixture));
        `
      },
      configureServer(vite) {
        vite.middlewares.use('/__timeline_test__', async (_req, res, next) => {
          try {
            res.setHeader('Content-Type', 'text/html')
            res.end(await vite.transformIndexHtml('/__timeline_test__',
              `<html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`))
          } catch (error) { next(error) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false },
  })
  let browser
  try {
    await server.listen()
    const origin = `http://127.0.0.1:${server.httpServer.address().port}`
    browser = await chromium.launch({ channel: 'msedge', headless: true })
    const page = await browser.newPage()
    const errors = []
    page.on('pageerror', (error) => errors.push(error.message))
    const nodes = [stage(1, 'TIEP_NHAN_HO_SO', 'Tiếp nhận hồ sơ'),
      stage(3, 'OTHER_PARENT', 'Chuẩn bị giấy tờ tổng', [stage(15, 'OTHER_CHILD', 'Dịch thuật hồ sơ')])]
    const child = nodes[1].buoc_con[0]
    const historyPages = []
    const payloadVersions = []
    let failTree = false
    let allowWrite = true
    let rejectStatus = null
    const unexpected = []
    await page.route('**/*', async (route) => {
      const request = route.request()
      const url = new URL(request.url())
      if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
      if (!url.pathname.startsWith('/api/')) return route.continue()
      const send = (data, status = 200) => route.fulfill({ status, json: data })
      if (url.pathname.endsWith('/nhat-ky')) {
        const currentPage = Number(url.searchParams.get('page') || 1)
        historyPages.push(currentPage)
        return send({ data: { items: [{key:'stage-'+child.phien_ban,noi_dung:`History version ${child.phien_ban}, page ${currentPage}`,nguoi_thuc_hien:'HP',ghi_chu:[]}],
        pagination: { current_page: currentPage, last_page: 2, total: 11 } } })
      }
      if (request.method() === 'PATCH' && url.pathname.endsWith('/tien-do/15')) {
        if (rejectStatus) return send({ message: rejectStatus === 422 ? 'Ngày chưa hợp lệ' : 'Phiên bản đã thay đổi' }, rejectStatus)
        const payload = request.postDataJSON()
        payloadVersions.push(payload.phien_ban)
        assert.equal(payload.phien_ban, child.phien_ban)
        Object.assign(child, payload, { phien_ban: child.phien_ban + 1, trang_thai_hieu_luc: payload.trang_thai })
        return send({ message: 'Đã lưu thử nghiệm', data: { id: child.id, phien_ban: child.phien_ban } })
      }
      if (request.method() === 'GET' && url.pathname.endsWith('/tien-do')) {
        if (failTree) return send({ message: 'Mock read failure' }, 503)
        return send({ data: {
          ho_so: { ma_ho_so: url.pathname.includes('/3/') ? 'MOCK-3' : 'MOCK-2', ho_ten: 'Mock student', trang_thai: 'DANG_XU_LY' },
          quyen: { can_cap_nhat: allowWrite, t2_san_sang: true },
          items: nodes.map((node) => ({ ...node, can_cap_nhat: allowWrite && node.can_cap_nhat,
            buoc_con: node.buoc_con.map((row) => ({ ...row, can_cap_nhat: allowWrite })) })),
          tong_hop: { so_giai_doan_hoan_thanh: 0, so_giai_doan_ap_dung: 13, so_giai_doan_khong_ap_dung: 0, so_ban_ghi_da_khoi_tao: 18, phan_tram: null },
          canh_bao: [], giay_to: { items: [], so_ap_dung: 0, so_hoan_thanh: 0, so_mien: 0 },
          dang_ky_truong: { items: [] },
        } })
      }
      unexpected.push(`${request.method()} ${url.pathname}`)
      return route.abort()
    })
    await page.goto(origin + '/__timeline_test__')
    const progress = page.getByRole('tabpanel', { name: 'Tiến độ', exact: true, includeHidden: true })
    const main = progress.locator('.timeline-journey > .timeline-list > .timeline-stage > details').nth(0)
    const parent = progress.locator('.timeline-journey > .timeline-list > .timeline-stage > details').nth(1)
    const detail = parent.locator('.timeline-children > .timeline-stage > details')
    const history = page.getByRole('region',{name:'Nhật ký hồ sơ',exact:true})
    const edit = page.locator('.timeline-form')
    const tab = async name => page.getByRole('tab', { name, exact: true }).click()
    await main.locator(':scope > summary').click()
    await parent.locator(':scope > summary').click()
    await detail.locator(':scope > summary').click()
    await tab('Nhật ký hồ sơ')
    await history.getByText('History version 0, page 1', { exact: true }).waitFor()
    assert.equal(await progress.isVisible(), false)
    await history.getByRole('button', { name: 'Sau', exact: true }).click()
    await history.getByText('History version 0, page 2', { exact: true }).waitFor()
    await tab('Tiến độ')
    await detail.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    assert.equal(await history.isVisible(), false)
    await edit.getByLabel('Trạng thái', { exact: true }).selectOption('PROCESSING')
    await edit.locator('input[type="datetime-local"]').fill('2026-01-01T10:00')
    await edit.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await page.getByText('Đã lưu thử nghiệm', { exact: true }).waitFor()
    await tab('Nhật ký hồ sơ')
    await history.getByText('History version 1, page 2', { exact: true }).waitFor()
    for (const openStep of [main, parent, detail]) assert.equal(await openStep.getAttribute('open'), '')
    assert.equal(await page.locator('.timeline-form').count(), 0)

    // A second update uses the new version; forms and history never share the visible workspace.
    await tab('Tiến độ')
    await detail.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    await edit.getByLabel('Nội dung học sinh được xem', { exact: true }).fill('Second edit')
    await edit.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await page.getByText('Chọn một giai đoạn ở trên để bắt đầu cập nhật.').waitFor()
    await tab('Nhật ký hồ sơ')
    await history.getByText('History version 2, page 2', { exact: true }).waitFor()
    assert.deepEqual(payloadVersions, [0, 1])
    assert.deepEqual(historyPages, [1, 2, 2, 2])

    // Validation remains editable, but an uncertain/stale write requires a reload.
    await tab('Tiến độ')
    await detail.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    await edit.getByLabel('Trạng thái', { exact: true }).selectOption('NEEDS_SUPPLEMENT')
    assert.equal(await edit.getByLabel('Nội dung cần bổ sung cho học sinh *', { exact: true }).getAttribute('required'), '')
    await edit.getByLabel('Trạng thái', { exact: true }).selectOption('NOT_APPLICABLE')
    assert.equal(await edit.getByLabel('Lý do không áp dụng (nội bộ) *', { exact: true }).getAttribute('required'), '')
    await edit.getByLabel('Trạng thái', { exact: true }).selectOption('PROCESSING')
    rejectStatus = 422
    await edit.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await edit.getByText('Ngày chưa hợp lệ', { exact: true }).waitFor()
    assert.equal(await edit.getByRole('button', { name: 'Lưu tiến độ', exact: true }).isEnabled(), true)
    rejectStatus = 409
    await edit.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await edit.getByText('Phiên bản đã thay đổi', { exact: true }).waitFor()
    assert.equal(await edit.getByRole('button', { name: 'Lưu tiến độ', exact: true }).isEnabled(), false)
    await edit.getByRole('button', { name: 'Tải lại tiến độ', exact: true }).click()
    await page.getByText('Chọn một giai đoạn ở trên để bắt đầu cập nhật.').waitFor()
    assert.equal(await page.locator('.timeline-form').count(), 0)
    rejectStatus = null
    await tab('Nhật ký hồ sơ')

    // A failed refresh hides stale controls, then restores the same open steps/history selection.
    failTree = true
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await page.getByRole('alert').waitFor()
    assert.equal(await page.locator('.timeline-stage').count(), 0)
    failTree = false
    allowWrite = false
    await page.getByRole('button', { name: 'Tải lại tiến độ', exact: true }).click()
    await history.getByText('History version 2, page 1', { exact: true }).waitFor()
    for (const openStep of [main, parent, detail]) assert.equal(await openStep.getAttribute('open'), '')
    assert.equal(await page.getByRole('tab', { name: 'Cập nhật tiến độ', exact: true }).count(), 0)
    await tab('Tiến độ')
    assert.equal(await page.getByRole('button', { name: 'Cập nhật', exact: true }).count(), 0)

    // Nested toggles are independent and survive refresh; switching dossiers clears view state.
    await detail.locator(':scope > summary').click()
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await page.getByText('MOCK-2', { exact: true }).waitFor()
    assert.equal(await parent.getAttribute('open'), '')
    assert.equal(await detail.getAttribute('open'), null)
    // Keyboard tabs support Arrow keys, Home and End.
    await page.getByRole('tab', { name: 'Tiến độ', exact: true }).focus()
    await page.keyboard.press('End')
    assert.equal(await page.getByRole('tab', { name: 'Nhật ký hồ sơ', exact: true }).getAttribute('aria-selected'), 'true')
    await page.keyboard.press('Home')
    assert.equal(await page.getByRole('tab', { name: 'Tiến độ', exact: true }).getAttribute('aria-selected'), 'true')
    await page.getByRole('button', { name: 'Switch dossier', exact: true }).click()
    await page.getByText('MOCK-3', { exact: true }).waitFor()
    assert.equal(await page.locator('.timeline-stage > details[open]').count(), 0)
    assert.equal(await page.locator('.timeline-history').count(), 0)
    for (const role of ['ADMIN','STAFF','STUDENT']) {
      for (const width of [1440,390]) {
        await page.setViewportSize({width,height:1000})
        await page.goto(origin + '/__timeline_test__?role='+role+'&tab=sources#sources')
        await page.getByRole('tabpanel',{name:'Tiến độ',exact:true}).waitFor()
        assert.equal(await page.getByRole('tab',{name:'Giấy tờ & trường',exact:true}).count(),0)
        assert.equal(await page.locator('.timeline-sources,.timeline-current-note,.timeline-registration').count(),0)
        assert.equal(await page.getByRole('tab',{name:'Tiến độ',exact:true}).getAttribute('aria-selected'),'true')
        await page.getByRole('tab',{name:'Nhật ký hồ sơ',exact:true}).click()
        await page.evaluate(()=>{location.hash='#giay-to-truong'})
        await page.getByRole('tabpanel',{name:'Tiến độ',exact:true}).waitFor()
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      }
    }
    assert.deepEqual(unexpected, [])
    assert.deepEqual(errors, [])
  } finally {
    await browser?.close()
    await server.close()
  }
})
