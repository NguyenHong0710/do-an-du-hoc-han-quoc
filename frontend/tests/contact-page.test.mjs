import assert from 'node:assert/strict'
import { test } from 'node:test'
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect as baseExpect } from 'playwright/test'
import { contactHarness } from './support/contact-harness.mjs'
const expect = baseExpect.configure({ timeout: 10000 })
test('Contact form, isolated Laravel intake, staff/admin states and responsive layout', { timeout: 120000 }, async t => {
  const harness = await contactHarness(); t.after(() => harness.close())
  const browser = await chromium.launch({ channel: 'msedge', headless: true }); t.after(() => browser.close())
  const page = await browser.newPage(), errors = [], output = new URL('../../work/contact-form/', import.meta.url)
  await fs.mkdir(output, { recursive: true })
  page.on('pageerror', e => errors.push(e.message))
  const writes = []
  page.on('request', r => { if (r.method() === 'POST' && r.url().includes('/public/yeu-cau-tu-van')) writes.push(r.postDataJSON()) })
  await page.goto(harness.origin + '/lien-he')
  const send = page.getByRole('button', { name: 'Đăng ký tư vấn miễn phí', exact: true })
  await send.click(); await expect(page.locator('#hp-contact-name-error')).toBeVisible(); await expect(page.locator('#hp-contact-phone-error')).toBeVisible(); assert.equal(writes.length, 0)
  await page.getByLabel('Họ và tên').fill('Nguyễn Minh Anh')
  await page.getByLabel('Số điện thoại/Zalo').fill('0123456789'); await send.click(); assert.equal(writes.length, 0)
  await page.getByLabel('Số điện thoại/Zalo').fill('0912 345 678')
  await page.getByLabel('Năm sinh').fill('2007'); await page.getByLabel('Chương trình quan tâm').selectOption('D4-1')
  await page.getByLabel('Nội dung cần tư vấn').fill('Em muốn tìm hiểu học phí và điều kiện du học.')
  let intercept = true
  await page.route('**/api/public/yeu-cau-tu-van', async route => {
    if (intercept) { intercept = false; return route.fulfill({ status: 503, json: { message: 'Kết nối tạm gián đoạn.' } }) }
    await new Promise(resolve => setTimeout(resolve, 350)); await route.continue()
  })
  await send.click(); await expect(page.getByRole('alert')).toContainText('Kết nối tạm gián đoạn.')
  await expect(page.getByLabel('Họ và tên')).toHaveValue('Nguyễn Minh Anh'); await expect(page.getByLabel('Năm sinh')).toHaveValue('2007')
  await send.click(); await expect(page.getByRole('button', { name: /Đang gửi thông tin/ })).toBeDisabled()
  await expect(page.locator('.hp-contact-success')).toContainText('HP đã nhận được thông tin của bạn!')
  assert.equal(writes.length, 2); assert.equal(writes[0].submission_id, writes[1].submission_id)
  const tokens = {}
  for (const role of ['admin', 'staff', 'staff2']) { const r = await harness.api('POST', '/login', { email: role + '@contact.test', password: 'test12345' }); assert.equal(r.status, 200); tokens[role] = r.data.data.token }
  let r = await harness.api('GET', '/yeu-cau-tu-van', undefined, tokens.admin)
  assert.equal(r.data.data.total, 1); const id = r.data.data.items[0].id
  assert.equal(r.data.data.items[0].status, 'PENDING'); assert.equal(r.data.data.items[0].source, 'Form Liên hệ')
  const repeated = await Promise.all(Array.from({ length: 3 }, () => harness.api('POST', '/public/yeu-cau-tu-van', { ...writes[1], submission_id: crypto.randomUUID() })))
  assert.ok(repeated.every(r => r.status === 201)); r = await harness.api('GET', '/yeu-cau-tu-van', undefined, tokens.admin); assert.equal(r.data.data.total, 1)
  const staff = await browser.newPage({ viewport: { width: 1440, height: 1000 } }); staff.on('pageerror', e => errors.push(e.message))
  await staff.addInitScript(token => sessionStorage.setItem('hp_token', token), tokens.staff)
  await staff.goto(harness.origin + '/staff/yeu-cau-tu-van')
  await staff.getByRole('button', { name: 'Xem chi tiết yêu cầu của Nguyễn Minh Anh', exact: true }).click(); await expect(staff.getByRole('dialog')).toContainText('2007'); await expect(staff.getByRole('dialog')).toContainText('Du học tiếng Hàn (D4-1)')
  await staff.getByLabel('Trạng thái của Nguyễn Minh Anh').selectOption('IN_PROGRESS'); await expect(staff.locator('.hp-intake-notice')).toContainText('Đã cập nhật: Đang xử lý.')
  const admin = await browser.newPage({ viewport: { width: 1440, height: 1000 } }); admin.on('pageerror', e => errors.push(e.message))
  await admin.addInitScript(token => sessionStorage.setItem('hp_token', token), tokens.admin)
  await admin.goto(harness.origin + '/admin/yeu-cau-tu-van')
  await admin.getByRole('button', { name: 'Xem chi tiết yêu cầu của Nguyễn Minh Anh', exact: true }).click()
  await expect(admin.getByLabel('Trạng thái của Nguyễn Minh Anh')).toHaveValue('IN_PROGRESS')
  await admin.getByLabel('Trạng thái của Nguyễn Minh Anh').selectOption('COMPLETED'); await expect(admin.locator('.hp-intake-notice')).toContainText('Đã cập nhật: Đã hoàn thành.')
  await admin.getByRole('button', { name: 'Đóng chi tiết', exact: true }).click()
  await admin.screenshot({ path: fileURLToPath(new URL('admin.png', output)), fullPage: true })
  r = await harness.api('GET', '/yeu-cau-tu-van', undefined, tokens.staff2); assert.equal(r.data.data.items[0].status, 'COMPLETED')
  assert.equal((await harness.api('GET', '/yeu-cau-tu-van')).status, 401)
  const metrics = []
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({ width, height: 1000 }); await page.goto(harness.origin + '/lien-he')
    await expect(page.locator('.hp-contact-photo img')).toBeVisible()
    assert.ok(await page.locator('.hp-contact-photo img').evaluate(el => el.complete && el.naturalWidth === 1050))
    const bounds = await page.evaluate(() => { const form = document.querySelector('.hp-contact-form-card').getBoundingClientRect(), photo = document.querySelector('.hp-contact-story').getBoundingClientRect(); return { overflow: document.documentElement.scrollWidth > innerWidth, formTop: form.top, photoTop: photo.top, formLeft: form.left, photoLeft: photo.left } })
    assert.equal(bounds.overflow, false)
    if (width <= 760) assert.ok(bounds.formTop < bounds.photoTop); else assert.ok(bounds.photoLeft < bounds.formLeft)
    await page.screenshot({ path: fileURLToPath(new URL(`contact-${width}.png`, output)), fullPage: true }); metrics.push({ width, ...bounds })
  }
  await staff.setViewportSize({ width: 320, height: 800 }); await staff.reload(); await expect(staff.locator('.hp-intake-table')).toBeVisible()
  assert.equal(await staff.evaluate(() => document.documentElement.scrollWidth > innerWidth), false)
  await staff.screenshot({ path: fileURLToPath(new URL('staff-mobile.png', output)), fullPage: true })
  assert.deepEqual(errors, [])
  await fs.writeFile(new URL('verification.json', output), JSON.stringify({ metrics, errors, isolatedDatabase: true, duplicateCount: 1, statusFlow: ['PENDING', 'IN_PROGRESS', 'COMPLETED'], adminAndAllStaff: true }, null, 2))
})
