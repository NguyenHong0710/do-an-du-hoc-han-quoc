import assert from 'node:assert/strict'
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect as baseExpect } from 'playwright/test'

// Browser-only response fixtures. Real dashboard rendering is also checked through a READ ONLY database proxy.
const expect = baseExpect.configure({ timeout: 10000 })
const output = new URL('../../work/admin-overview-20261122/', import.meta.url)
await fs.mkdir(new URL('screenshots/', output), { recursive: true })
const live = JSON.parse(await fs.readFile(new URL('live-counts.json', output), 'utf8'))
const empty = structuredClone(live)
for (const group of ['totals', 'consultation_requests', 'chat_threads', 'dossier_statuses']) for (const key of Object.keys(empty.data[group])) empty.data[group][key] = 0
empty.data.needs_documents = 0
const attention = structuredClone(live)
attention.data.chat_threads.waiting = 2
attention.data.needs_documents = 1
const server = await createServer({ root: fileURLToPath(new URL('../', import.meta.url)), configFile: false,
  cacheDir: 'node_modules/.vite-dashboard-test', plugins: [react()],
  define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api') }, server: { host: '127.0.0.1', port: 0, hmr: false } })
await server.listen()
const origin = 'http://127.0.0.1:' + server.httpServer.address().port
const browser = await chromium.launch({ channel: 'msedge', headless: true })
const errors = [], checks = []
try {
  let mode = 'live', calls = 0, release = null, logoutCalls = 0
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1 })
  page.on('pageerror', error => errors.push(error.message))
  await page.addInitScript(() => sessionStorage.setItem('hp_token', 'isolated-dashboard-test'))
  await page.route('**/*', async route => {
    const url = new URL(route.request().url()), path = url.pathname
    if (url.origin !== origin) return route.abort()
    if (!path.startsWith('/api/')) return route.continue()
    const json = value => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(value) })
    if (path === '/api/logout') { assert.equal(route.request().method(), 'POST'); logoutCalls++; return json({ success: true }) }
    assert.equal(route.request().method(), 'GET', 'Dashboard never writes through APIs')
    if (path === '/api/me') return json({ success: true, data: { nguoi_dung: { id: 1, email: 'admin@dashboard.test', role: 'ADMIN', trang_thai: 'HOAT_DONG' } } })
    if (path.startsWith('/api/thong-bao')) return json({ success: true, data: { items: [], chua_doc: 8, pagination: { current_page: 1, last_page: 1 } } })
    if (path === '/api/admin/dashboard') {
      calls++
      if (mode === 'hold') await new Promise(resolve => { release = resolve })
      if (mode === 'error') return route.fulfill({ status: 503, contentType: 'application/json', body: '{"success":false}' })
      if (mode === 'invalid') return json({ success: true, data: { totals: {} } })
      return json(mode === 'empty' ? empty : mode === 'attention' ? attention : live)
    }
    // Login/public-shell responses after the mocked logout never reach a real server.
    return route.fulfill({ status: 503, contentType: 'application/json', body: '{"message":"Isolated test"}' })
  })
  await page.goto(origin + '/admin')
  for (const [key, count] of Object.entries(live.data.totals)) await expect(page.locator(`[data-metric="${key}"]`)).toHaveText(String(count))
  await expect(page.getByRole('heading', { name: 'Tổng quan', exact: true })).toHaveCount(1)
  await expect(page.locator('.hp-dashboard-track,.hp-dashboard-card-link')).toHaveCount(0)
  assert.equal(calls, 1, 'One aggregate request per initial view')
  const hrefs = await page.locator('.hp-dashboard a').evaluateAll(links => links.map(link => link.getAttribute('href')))
  for (const path of ['/admin/hoc-sinh', '/admin/nhan-vien', '/admin/ho-so', '/admin/truong-chuong-trinh', '/admin/yeu-cau-tu-van?status=PENDING', '/admin/yeu-cau-tu-van?status=IN_PROGRESS', '/admin/hoi-thoai?status=WAITING', '/admin/hoi-thoai?status=HUMAN']) assert(hrefs.includes(path), path)
  for (const status of ['DANG_XU_LY', 'TAM_DUNG', 'DA_DONG', 'DA_HUY']) assert(hrefs.includes('/admin/ho-so?trang_thai=' + status))
  checks.push('API counts, one title, supported links, no artificial progress bars')

  for (const [width, columns] of [[1440, 4], [820, 2], [390, 1], [320, 1]]) {
    await page.setViewportSize({ width, height: 1000 })
    assert.equal(await page.locator('.hp-dashboard-cards').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length), columns)
    assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'No overflow at ' + width)
    for (const link of await page.locator('.hp-dashboard a').all()) await expect(link).toBeVisible()
    const sizes = await page.locator('.hp-dashboard').evaluate(el => [...el.querySelectorAll('p,small,h2,h3,a,button,time')].filter(e=>e.getClientRects().length).map(e=>parseFloat(getComputedStyle(e).fontSize)))
    assert(sizes.every(size => size >= 14), 'Readable type at ' + width)
  }
  checks.push('Responsive 1440/820/390/320, all visible content at least 14px')
  await page.setViewportSize({ width: 1440, height: 1000 })
  mode = 'hold'
  await page.getByRole('button', { name: 'Làm mới', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Đang tải số liệu')
  await expect(page.getByRole('button', { name: 'Đang tải…', exact: true })).toBeDisabled()
  await expect(page.locator('[data-metric]')).toHaveCount(0)
  await expect.poll(() => typeof release).toBe('function')
  await page.screenshot({ path: fileURLToPath(new URL('screenshots/loading.png', output)), fullPage: true })
  mode = 'live'; release()
  await expect(page.locator('[data-metric="students"]')).toHaveText(String(live.data.totals.students))
  mode = 'error'
  await page.getByRole('button', { name: 'Làm mới', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Chưa thể tải số liệu tổng quan')
  await expect(page.locator('[data-metric]')).toHaveCount(0)
  await page.screenshot({ path: fileURLToPath(new URL('screenshots/error.png', output)), fullPage: true })
  mode = 'invalid'
  await page.getByRole('button', { name: 'Thử lại', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Chưa thể tải số liệu tổng quan')
  mode = 'empty'
  await page.getByRole('button', { name: 'Thử lại', exact: true }).click()
  for (const key of Object.keys(live.data.totals)) await expect(page.locator(`[data-metric="${key}"]`)).toHaveText('0')
  await expect(page.locator('.hp-dashboard-empty')).toContainText('Không có công việc cần chú ý')
  await expect(page.locator('.hp-dashboard-zero')).toContainText('Chưa có hồ sơ du học')
  await page.screenshot({ path: fileURLToPath(new URL('screenshots/empty.png', output)), fullPage: true })
  mode = 'attention'
  await page.getByRole('button', { name: 'Làm mới', exact: true }).click()
  await expect(page.locator('.hp-dashboard-attention a')).toHaveCount(3)
  await expect(page.locator('.hp-dashboard-attention a').first()).toHaveAttribute('href', '/admin/yeu-cau-tu-van?status=PENDING')
  await expect(page.locator('.hp-dashboard-attention a').nth(1)).toHaveAttribute('href', '/admin/hoi-thoai?status=WAITING')
  await expect(page.locator('.hp-dashboard-attention a').last()).toHaveAttribute('href', '/admin/ho-so?trang_thai=DANG_XU_LY')
  await page.screenshot({ path: fileURLToPath(new URL('screenshots/all-attention.png', output)), fullPage: true })
  checks.push('Loading guard, 503/retry, malformed-response error, genuine zero state, attention priority')
  await expect(page.locator('.notification-badge')).toHaveText('8')
  await page.locator('.admin-account summary').click()
  await expect(page.locator('.admin-account-menu')).toBeVisible()
  await page.locator('h1').click()
  await expect(page.locator('.admin-account-menu')).not.toBeVisible()
  await page.locator('.admin-account summary').click()
  await page.locator('.admin-account-menu').getByRole('button', { name: 'Đăng xuất', exact: true }).click()
  await expect(page).toHaveURL(origin + '/dang-nhap')
  assert.equal(await page.evaluate(() => sessionStorage.getItem('hp_token')), null)
  assert.equal(logoutCalls, 1)
  checks.push('Notification badge, account outside-click, existing logout clears session (mocked only)')
  assert.deepEqual(errors, [])
  const result = { passed: true, checks, page_errors: errors }
  await fs.writeFile(new URL('fixture-ui-results.json', output), JSON.stringify(result, null, 2))
  console.log(JSON.stringify(result, null, 2))
} finally { await browser.close(); await server.close() }
