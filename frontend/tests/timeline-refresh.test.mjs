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
          import { MemoryRouter } from 'react-router-dom';
          import { AuthContext } from '/src/components/AuthContext.js';
          import api from '/src/api/client.js';
          import Panel from '/src/pages/timeline/TienDoHoSoPanel.jsx';
          api.defaults.baseURL = '/api';
          function Fixture() {
            const [id, setId] = useState(2);
            return React.createElement(MemoryRouter, null,
              React.createElement(AuthContext.Provider, { value: { user: { role: 'ADMIN' } } },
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
              `<html><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`))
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
      stage(3, 'CHUAN_BI_XU_LY_GIAY_TO', 'Chuẩn bị giấy tờ tổng', [stage(15, 'DICH_THUAT_HO_SO', 'Dịch thuật hồ sơ')])]
    const child = nodes[1].buoc_con[0]
    const historyPages = []
    const payloadVersions = []
    let failTree = false
    let allowWrite = true
    const unexpected = []
    await page.route('**/*', async (route) => {
      const request = route.request()
      const url = new URL(request.url())
      if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
      if (!url.pathname.startsWith('/api/')) return route.continue()
      const send = (data, status = 200) => route.fulfill({ status, json: data })
      if (/\/tien-do\/\d+\/lich-su$/.test(url.pathname)) {
        const currentPage = Number(url.searchParams.get('page') || 1)
        historyPages.push(currentPage)
        return send({ data: { items: [{ id: child.phien_ban + 1, trang_thai_truoc: 'NOT_STARTED', trang_thai_sau: child.trang_thai_hieu_luc,
          noi_dung_cong_khai_sau: `History version ${child.phien_ban}, page ${currentPage}` }],
        pagination: { current_page: currentPage, last_page: 2, total: 11 } } })
      }
      if (request.method() === 'PATCH' && url.pathname.endsWith('/tien-do/15')) {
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
    const main = page.locator('.timeline-panel > .timeline-list > .timeline-stage > details').nth(0)
    const parent = page.locator('.timeline-panel > .timeline-list > .timeline-stage > details').nth(1)
    const detail = parent.locator('.timeline-children > .timeline-stage > details')
    const history = detail.locator('.timeline-history')
    await main.locator(':scope > summary').click()
    await parent.locator(':scope > summary').click()
    await detail.locator(':scope > summary').click()
    await detail.getByRole('button', { name: 'Xem lịch sử', exact: true }).click()
    await history.getByText('Sau: History version 0, page 1', { exact: true }).waitFor()
    await history.getByRole('button', { name: 'Sau', exact: true }).click()
    await history.getByText('Sau: History version 0, page 2', { exact: true }).waitFor()
    await detail.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    await detail.getByLabel('Trạng thái', { exact: true }).selectOption('PROCESSING')
    await detail.locator('input[type="datetime-local"]').fill('2026-01-01T10:00')
    await detail.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await history.getByText('Sau: History version 1, page 1', { exact: true }).waitFor()
    for (const openStep of [main, parent, detail]) assert.equal(await openStep.getAttribute('open'), '')
    assert.equal(await detail.locator('form').count(), 0)
    assert.equal(await main.getByRole('button', { name: 'Ẩn lịch sử', exact: true }).count(), 0)

    // The next edit must use the newly fetched version; do not retain the old form.
    await detail.getByRole('button', { name: 'Cập nhật', exact: true }).click()
    await detail.getByLabel('Nội dung học sinh được xem', { exact: true }).fill('Second edit')
    await detail.getByRole('button', { name: 'Lưu tiến độ', exact: true }).click()
    await history.getByText('Sau: History version 2, page 1', { exact: true }).waitFor()
    assert.deepEqual(payloadVersions, [0, 1])
    assert.deepEqual(historyPages, [1, 2, 1, 1])

    // A failed refresh hides stale controls, then restores the same open steps.
    failTree = true
    await page.getByRole('button', { name: 'Tải lại tiến độ', exact: true }).click()
    await page.getByRole('alert').waitFor()
    assert.equal(await page.locator('.timeline-stage').count(), 0)
    failTree = false
    allowWrite = false
    await page.getByRole('button', { name: 'Tải lại tiến độ', exact: true }).click()
    await history.getByText('Sau: History version 2, page 1', { exact: true }).waitFor()
    for (const openStep of [main, parent, detail]) assert.equal(await openStep.getAttribute('open'), '')
    assert.equal(await page.getByRole('button', { name: 'Cập nhật', exact: true }).count(), 0)

    // Closing a nested step must leave its parent open; another dossier starts closed.
    await detail.locator(':scope > summary').click()
    await page.getByRole('button', { name: 'Tải lại tiến độ', exact: true }).click()
    await page.getByText(/MOCK-2 · Mock student/).waitFor()
    assert.equal(await parent.getAttribute('open'), '')
    assert.equal(await detail.getAttribute('open'), null)
    await page.getByRole('button', { name: 'Switch dossier', exact: true }).click()
    await page.getByText(/MOCK-3 · Mock student/).waitFor()
    assert.equal(await page.locator('.timeline-stage > details[open]').count(), 0)
    assert.equal(await page.locator('.timeline-history').count(), 0)
    assert.deepEqual(unexpected, [])
    assert.deepEqual(errors, [])
  } finally {
    await browser?.close()
    await server.close()
  }
})
