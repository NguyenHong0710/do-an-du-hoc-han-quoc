import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { contactHarness } from './support/contact-harness.mjs'

const output = new URL('../../audits/consultation-ui-20261128/', import.meta.url)

test('Consultation table: complete metrics/search, no duplicate reads, modal, errors and responsive roles', { timeout: 120000 }, async t => {
  const h = await contactHarness(); t.after(() => h.close())
  const browser = await chromium.launch({ channel: 'chrome', headless: true }); t.after(() => browser.close())
  await fs.mkdir(output, { recursive: true })
  const names = ['Nguyễn Minh Anh', 'Trần Hoàng Nam', 'Lê Ngọc Hân', 'Phạm Gia Huy', 'Võ Khánh Linh', 'Bùi Đức Minh', 'Đỗ Phương Thảo']
  let records = Array.from({ length: 45 }, (_, i) => ({ id: 45 - i, name: i === 44 ? 'Đặng Thị Mỹ Linh' : names[i % names.length], phone: i === 44 ? '0987654321' : String(912345600 + i).padStart(10, '0'), birth_year: 2004 + i % 5, program: ['Du học tiếng Hàn (D4-1)', 'Du học chuyên ngành (D2)', 'Chưa xác định, cần HP tư vấn'][i % 3], source: i % 5 === 0 ? 'Yêu cầu tư vấn trước đây' : 'Form Liên hệ', content: 'Em muốn tìm hiểu điều kiện nhập học, học phí và các chương trình học bổng.\nHP tư vấn giúp em lộ trình chuẩn bị hồ sơ phù hợp.', status: ['PENDING', 'IN_PROGRESS', 'COMPLETED'][i % 3], created_at: '2026-11-28T02:30:00+00:00' }))
  const errors = [], reads = [], writes = []
  let mode = 'normal', failPatch = true
  async function session(role) {
    const login = await h.api('POST', '/login', { email: role + '@contact.test', password: 'test12345' }); assert.equal(login.status, 200)
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } }); t.after(() => context.close())
    await context.addInitScript(token => sessionStorage.setItem('hp_token', token), login.data.data.token)
    await context.route('**/*', route => new URL(route.request().url()).origin === h.origin ? route.continue() : route.abort())
    await context.route('**/api/yeu-cau-tu-van*', async route => {
      const r = route.request(), url = new URL(r.url())
      if (r.method() !== 'GET') return route.continue()
      reads.push({ role, page: Number(url.searchParams.get('page') || 1) })
      await new Promise(resolve => setTimeout(resolve, 180))
      if (mode === 'error') return route.fulfill({ status: 503, json: { message: 'Kết nối tạm gián đoạn.' } })
      const items = mode === 'empty' ? [] : records, page = Number(url.searchParams.get('page') || 1)
      return route.fulfill({ json: { success: true, data: { items: items.slice((page - 1) * 20, page * 20), page, last_page: Math.max(1, Math.ceil(items.length / 20)), total: items.length } } })
    })
    await context.route('**/api/yeu-cau-tu-van/*', async route => {
      assert.equal(route.request().method(), 'PATCH')
      const data = route.request().postDataJSON(), id = Number(new URL(route.request().url()).pathname.split('/').at(-1)); writes.push({ id, ...data })
      await new Promise(resolve => setTimeout(resolve, 250))
      if (failPatch) { failPatch = false; return route.fulfill({ status: 503, json: { message: 'Chưa lưu được thay đổi. Hãy thử lại.' } }) }
      records = records.map(item => item.id === id ? { ...item, status: data.status } : item)
      return route.fulfill({ json: { success: true, data: records.find(item => item.id === id) } })
    })
    const page = await context.newPage(); page.on('pageerror', error => errors.push(error.message)); return page
  }
  const page = await session('admin')
  await page.goto(h.origin + '/admin/yeu-cau-tu-van?status=PENDING')
  await expect(page.getByText('Đang tải yêu cầu tư vấn…', { exact: true })).toBeVisible()
  await expect(page.locator('.hp-intake-table tbody tr')).toHaveCount(15)
  await expect(page.locator('.hp-intake-stat strong')).toHaveText(['45', '15', '15', '15'])
  assert.deepEqual(reads.map(r => r.page).sort(), [1, 2, 3])
  await page.screenshot({ path: new URL('desktop.png', output).pathname.replace(/^\/(\w:)/, '$1') })
  const opener = page.getByRole('button', { name: /Xem chi tiết yêu cầu của/ }).first()
  await opener.click()
  const dialog = page.getByRole('dialog'), select = dialog.getByRole('combobox')
  await expect(dialog).toContainText('Nguyễn Minh Anh')
  await expect(dialog).toContainText('2004')
  await expect(dialog).toContainText('học bổng')
  await dialog.screenshot({ path: new URL('modal-desktop.png', output).pathname.replace(/^\/(\w:)/, '$1') })
  await select.selectOption('COMPLETED'); await expect(select).toBeDisabled()
  await expect(dialog.getByRole('alert')).toContainText('Chưa lưu được thay đổi')
  await expect(select).toHaveValue('PENDING')
  await select.selectOption('COMPLETED')
  await expect(dialog.getByRole('status')).toContainText('Đã cập nhật: Đã hoàn thành.')
  await expect(page.locator('.hp-intake-stat strong')).toHaveText(['45', '14', '15', '16'])
  await expect(page.locator('.hp-intake-table tbody tr')).toHaveCount(14)
  await page.keyboard.press('Escape'); await expect(dialog).toHaveCount(0)
  assert.equal(reads.length, 3, 'Detail and PATCH do not refetch the list')

  await page.locator('#hp-intake-filter').selectOption('')
  await page.getByRole('button', { name: 'Trang sau', exact: true }).click()
  await expect(page.locator('.hp-intake-index').first()).toHaveText('21')
  await page.locator('#hp-intake-search').fill('dang thi my linh')
  await expect(page.locator('.hp-intake-table tbody tr')).toHaveCount(1)
  await expect(page.locator('.hp-intake-table')).toContainText('Đặng Thị Mỹ Linh')
  await page.locator('#hp-intake-search').fill('+84 987 654 321')
  await expect(page.locator('.hp-intake-table tbody tr')).toHaveCount(1)
  await page.locator('#hp-intake-search').fill('khong-co-khach-hang')
  await expect(page.getByRole('heading', { name: 'Không tìm thấy yêu cầu phù hợp' })).toBeVisible()
  assert.equal(reads.length, 3, 'Search, status filters and pagination use the loaded data')
  await page.getByRole('button', { name: 'Đặt lại bộ lọc', exact: true }).click()

  const layouts = []
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({ width, height: 960 })
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `Page overflow at ${width}`)
    const boxes = await page.locator('.hp-intake-stat').evaluateAll(nodes => nodes.map(el => ({ top: el.getBoundingClientRect().top, left: el.getBoundingClientRect().left })))
    if (width >= 768) assert.equal(new Set(boxes.map(b => b.top)).size, 1)
    else assert.equal(new Set(boxes.map(b => b.top)).size, 2)
    layouts.push({ width, boxes })
    await page.screenshot({ path: new URL(`admin-${width}.png`, output).pathname.replace(/^\/(\w:)/, '$1') })
  }
  await page.getByRole('button', { name: /Xem chi tiết yêu cầu của/ }).first().click()
  await expect(page.getByRole('dialog')).toBeVisible()
  assert.equal(await page.getByRole('dialog').evaluate(el => el.scrollWidth > el.clientWidth), false)
  await page.screenshot({ path: new URL('modal-mobile.png', output).pathname.replace(/^\/(\w:)/, '$1') })
  await page.keyboard.press('Escape')

  mode = 'error'; await page.getByRole('button', { name: 'Làm mới', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Kết nối tạm gián đoạn')
  await expect(page.locator('.hp-intake-stat strong')).toHaveText(['—', '—', '—', '—'])
  mode = 'empty'; await page.getByRole('button', { name: 'Thử lại', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Chưa có yêu cầu tư vấn', exact: true })).toBeVisible()
  await expect(page.locator('.hp-intake-stat strong')).toHaveText(['0', '0', '0', '0'])
  mode = 'normal'
  const staff = await session('staff'); await staff.setViewportSize({ width: 390, height: 844 })
  await staff.goto(h.origin + '/staff/yeu-cau-tu-van')
  await expect(staff.locator('.hp-intake-table tbody tr')).toHaveCount(20)
  await expect(staff.locator('.hp-intake-stat strong')).toHaveText(['45', '14', '15', '16'])
  await staff.screenshot({ path: new URL('staff-mobile.png', output).pathname.replace(/^\/(\w:)/, '$1') })
  assert.equal(await staff.evaluate(() => document.documentElement.scrollWidth > innerWidth), false)
  assert.deepEqual(errors, [])
  await fs.writeFile(new URL('ui-verification.json', output), JSON.stringify({ fixture: '45 mock requests; isolated Laravel authentication', layouts, reads, writes, errors, passed: true }, null, 2))
})