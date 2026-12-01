import assert from 'node:assert/strict'
import { mkdir, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'

// Real frontend routes with intercepted API fixtures; no application data is changed.
const before = process.argv.includes('--before')
const output = fileURLToPath(new URL('../../audits/overview-layout-20261129/', import.meta.url))
await mkdir(output, { recursive: true })
const server = await createServer({ root: fileURLToPath(new URL('../', import.meta.url)), configFile: false, plugins: [react()], define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api') }, server: { host: '127.0.0.1', port: 0, hmr: false } })
await server.listen()
const origin = 'http://127.0.0.1:' + server.httpServer.address().port
const browser = await chromium.launch({ channel: 'msedge', headless: true })
const errors = [], unexpected = [], results = []
async function sidebarSpacing(page) {
  await expect(page.locator('.admin-sidebar-bottom > p')).toHaveCount(0)
  await expect(page.locator('.admin-sidebar-bottom > a')).toHaveAttribute('href', '/')
  await expect(page.locator('.admin-sidebar-bottom').getByRole('button', { name: 'Đăng xuất', exact: true })).toBeEnabled()
  const gap = await page.evaluate(() => document.querySelector('.admin-sidebar-bottom > a').getBoundingClientRect().top - document.querySelector('.admin-nav').getBoundingClientRect().bottom)
  assert.ok(Math.abs(gap - 24) < 1, 'Menu groups stay 24px apart')
}
const totals = { students: 28, active_staff: 6, dossiers: 24, active_schools: 12 }
const dashboard = { totals, consultation_requests: { pending: 5, in_progress: 3 }, chat_threads: { waiting: 2, human: 4 }, dossier_statuses: { DANG_XU_LY: 16, TAM_DUNG: 2, DA_DONG: 5, DA_HUY: 1 }, needs_documents: 3, updated_at: '2026-11-29T03:00:00Z' }
try {
  for (const role of ['ADMIN', 'STAFF']) {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
    page.on('pageerror', e => errors.push(e.message))
    await page.addInitScript(() => sessionStorage.setItem('hp_token', 'isolated-overview'))
    let reads = 0
    await page.route('**/*', route => {
      const url = new URL(route.request().url()), path = url.pathname
      if (url.origin !== origin) return route.abort()
      if (!path.startsWith('/api/')) return route.continue()
      assert.equal(route.request().method(), 'GET')
      const send = data => route.fulfill({ json: { success: true, data } })
      if (path === '/api/me') return send({ nguoi_dung: { id: 1, email: role.toLowerCase() + '@fixture.test', role, trang_thai: 'HOAT_DONG' } })
      if (path === '/api/thong-bao') return send({ items: [], chua_doc: 0, pagination: { current_page: 1, last_page: 1 } })
      if (path === '/api/admin/dashboard') { reads++; return send(dashboard) }
      if (path === '/api/ho-so-dang-ky') { reads++; return send({ items: [{ id: 1, ma_ho_so: 'HS20260001', ho_ten: 'Nguyễn Minh Anh', trang_thai: 'DANG_XU_LY', cho_duyet: 2, giay_to: 3, bo_sung: 1 }], tong_quan: { ho_so: 8, cho_duyet: 2, giay_to: 3, bo_sung: 1 }, pagination: { current_page: 1, last_page: 1, total: 1 } }) }
      if (path === '/api/ho-so-du-hoc/1/tien-do') return send({ items: [{ ma_giai_doan: 'CHUAN_BI_XU_LY_GIAY_TO', ten_giai_doan: 'Chuẩn bị hồ sơ', trang_thai_hieu_luc: 'PROCESSING' }], tong_hop: { phan_tram: 25, so_giai_doan_hoan_thanh: 3, so_giai_doan_ap_dung: 13 } })
      unexpected.push(path); return route.fulfill({ status: 503, json: {} })
    })
    await page.goto(origin + (role === 'ADMIN' ? '/admin' : '/staff'))
    const root = page.locator(role === 'ADMIN' ? '.hp-dashboard' : '.hp-workspace')
    await expect(root).toHaveAttribute('aria-busy', 'false')
    if (role === 'STAFF') await expect(page.locator('.hp-progress-summary')).toBeVisible()
    if (role === 'ADMIN') for (const [key, value] of Object.entries(totals)) await expect(page.locator(`[data-metric="${key}"]`)).toHaveText(String(value))
    for (const width of before ? [1440] : [1440, 1280, 1024, 820, 390, 320]) {
      await page.setViewportSize({ width, height: 900 })
      await page.evaluate(() => scrollTo(0, 0))
      const layout = await page.evaluate(() => {
        const box = selector => { const el = document.querySelector(selector); if (!el) return null; const r = el.getBoundingClientRect(); return { top: r.top, bottom: r.bottom, height: r.height } }
        return { width: innerWidth, scrollWidth: document.documentElement.scrollWidth, height: document.documentElement.scrollHeight, sidebar: box('.admin-sidebar'), shell: box('.admin-shell'), welcome: box('.hp-dashboard-heading'), card: box('.hp-dashboard-card'), channel: box('.hp-dashboard-channel'), panels: [...document.querySelectorAll('.hp-dashboard-bottom > section')].map(el => el.getBoundingClientRect().height) }
      })
      assert.ok(layout.scrollWidth <= width + 1, role + ' overflow at ' + width)
      if (!before && role === 'ADMIN' && width >= 1024) {
        assert.ok(Math.abs(layout.sidebar.bottom - layout.shell.bottom) < 1, 'Full-height sidebar')
        await sidebarSpacing(page)
        if (width >= 1200) {
          assert.ok(Math.abs(layout.panels[0] - layout.panels[1]) < 1, 'Equal bottom panels')
          assert.ok(layout.welcome.height <= 90 && layout.card.height <= 130 && layout.channel.height <= 180, 'Compact overview cards')
        }
      }
      results.push({ role, ...layout })
      await page.screenshot({ path: output + `${before ? 'before' : 'after'}-${role}-${width}.png`, fullPage: true })
    }
    const priorReads = reads
    await page.getByRole('button', { name: role === 'ADMIN' ? 'Làm mới' : 'Tải lại tổng quan', exact: true }).click()
    await expect.poll(() => reads).toBe(priorReads + 1)
    await expect(root).toHaveAttribute('aria-busy', 'false')
    if (role === 'STAFF') {
      await page.getByRole('button', { name: /Trường chờ duyệt/ }).click()
      await expect(page.getByRole('combobox', { name: 'Công việc', exact: true })).toHaveValue('cho_duyet')
    } else if (!before) {
      await page.getByRole('button', { name: 'Mở menu quản trị', exact: true }).click()
      await expect(page.locator('.admin-sidebar')).toBeVisible()
      await sidebarSpacing(page)
      await page.getByRole('button', { name: 'Đóng menu quản trị', exact: true }).click()
      await expect(page.locator('.admin-sidebar')).not.toBeVisible()
    }
    await page.close()
  }
  assert.deepEqual(errors, []); assert.deepEqual(unexpected, [])
  await writeFile(output + (before ? 'before' : 'after') + '-results.json', JSON.stringify({ results, errors, unexpected }, null, 2))
  console.log(JSON.stringify({ passed: true, results }, null, 2))
} finally { await browser.close(); await server.close() }
