// Real React routes + real Laravel API + SQLite :memory:. No production DB or seeders.
import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import { test } from 'node:test'
import { contentHarness, password } from './support/content-harness.mjs'

const { chromium, expect } = createRequire(import.meta.url)('playwright/test')

async function fixture(t, { authenticated = true } = {}) {
  const h = await contentHarness()
  t.after(() => h.close())
  const browser = await chromium.launch({ channel: 'msedge', headless: true })
  t.after(() => browser.close())
  // A non-Vietnam device timezone catches accidental use of the browser timezone.
  const context = await browser.newContext({ timezoneId: 'America/New_York', viewport: { width: 1440, height: 900 } })
  const errors = []
  context.on('page', page => page.on('pageerror', error => errors.push(error.message)))
  await context.route('**/*', route => new URL(route.request().url()).origin === h.origin ? route.continue() : route.abort())
  const page = await context.newPage()
  if (authenticated) {
    await page.goto(h.origin + '/dang-nhap')
    await page.getByLabel('Email', { exact: true }).fill('admin@content.test')
    await page.getByLabel('Mật khẩu', { exact: true }).fill(password)
    await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click()
    await page.waitForURL(h.origin + '/admin')
  }
  const login = await h.api('POST', '/login', { email: 'admin@content.test', password })
  assert.equal(login.status, 200)
  const token = login.data.data.token
  const api = (method, path, body) => h.api(method, path, body, token)
  return { ...h, browser, context, page, errors, api }
}

test('Page editors create once, reload/update by code, handle null and block all failed lookups', { timeout: 120000 }, async t => {
  const h = await fixture(t)
  const { page } = h
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(page.getByLabel('Tiêu đề *', { exact: true })).toHaveValue('Giới thiệu')
  await page.getByLabel('Tiêu đề *', { exact: true }).fill('Giới thiệu kiểm thử')
  await page.getByLabel('Nội dung *', { exact: true }).fill('Nội dung giới thiệu')
  await page.getByLabel('Trạng thái *', { exact: true }).selectOption('CONG_KHAI')
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('status')).toHaveText('Tạo nội dung trang thành công.')
  // The create response has tom_tat=null. Saving it again must not throw TypeError.
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('status')).toHaveText('Cập nhật nội dung trang thành công.')
  await page.reload()
  await expect(page.getByLabel('Tiêu đề *', { exact: true })).toHaveValue('Giới thiệu kiểm thử')
  await page.getByLabel('Nội dung *', { exact: true }).fill('Giới thiệu đã cập nhật')
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('status')).toHaveText('Cập nhật nội dung trang thành công.')

  await page.getByRole('link', { name: 'Liên hệ', exact: true }).click()
  await expect(page.getByLabel('Tiêu đề *', { exact: true })).toHaveValue('Liên hệ')
  await expect(page.getByLabel('Nội dung *', { exact: true })).toHaveValue('')
  await page.getByLabel('Nội dung *', { exact: true }).fill('Nội dung liên hệ')
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('status')).toHaveText('Tạo nội dung trang thành công.')
  await page.getByRole('link', { name: 'Giới thiệu', exact: true }).click()
  await expect(page.getByLabel('Nội dung *', { exact: true })).toHaveValue('Giới thiệu đã cập nhật')

  for (const failure of [404, 500, 'network']) {
    await page.route('**/api/noi-dung/trang/theo-ma/GIOI_THIEU', route => failure === 'network' ? route.abort() : route.fulfill({ status: failure, json: { message: 'Lookup failed' } }))
    await page.reload()
    await expect(page.getByRole('button', { name: 'Tải lại nội dung', exact: true })).toBeVisible()
    await expect(page.locator('form')).toHaveCount(0)
    await page.unroute('**/api/noi-dung/trang/theo-ma/GIOI_THIEU')
    await page.getByRole('button', { name: 'Tải lại nội dung', exact: true }).click()
    await expect(page.getByLabel('Tiêu đề *', { exact: true })).toHaveValue('Giới thiệu kiểm thử')
  }
  assert.equal(h.requests.filter(r => r.method === 'POST' && r.url === '/api/noi-dung/trang').length, 2)
  const pages = (await h.api('GET', '/noi-dung/trang')).data.data.items
  assert.equal(pages.length, 2)
  assert.ok(pages.every(p => p.tom_tat === null))
  await page.goto(h.origin + '/gioi-thieu')
  await expect(page.getByRole('main')).toContainText('Giới thiệu đã cập nhật')
  assert.deepEqual(h.errors, [])
})

test('Category, service and news forms create and switch two real records without stale values or null errors', { timeout: 120000 }, async t => {
  const h = await fixture(t)
  const { page } = h
  let categoryId
  for (const spec of [
    { path: 'danh-muc-tin', title: 'Danh mục', label: 'Tên danh mục *', field: 'ten_danh_muc', nullable: 'mo_ta', add: 'Thêm danh mục', save: 'Lưu danh mục' },
    { path: 'dich-vu', title: 'Dịch vụ', label: 'Tên dịch vụ *', field: 'ten_dich_vu', nullable: 'tom_tat', add: 'Thêm dịch vụ', save: 'Lưu dịch vụ' },
    { path: 'tin-tuc', title: 'Bài viết', label: 'Tiêu đề *', field: 'tieu_de', nullable: 'tom_tat', add: 'Thêm bài viết', save: 'Lưu bài viết' },
  ]) {
    await page.goto(h.origin + '/admin/noi-dung/' + spec.path)
    await expect(page.getByText(/Đang tải/)).toHaveCount(0)
    for (const suffix of ['A', 'B']) {
      await page.getByRole('button', { name: spec.add, exact: true }).click()
      await page.getByLabel(spec.label, { exact: true }).fill(`${spec.title} ${suffix}`)
      await page.getByLabel('Đường dẫn *', { exact: true }).fill(`${spec.path}-${suffix.toLowerCase()}`)
      if (spec.path !== 'danh-muc-tin') await page.getByLabel('Nội dung *', { exact: true }).fill(`Nội dung ${suffix}`)
      if (spec.path === 'tin-tuc') {
        await page.getByLabel('Danh mục *', { exact: true }).selectOption(String(categoryId))
        await page.getByLabel('Thời điểm xuất bản', { exact: true }).fill('2026-10-16T17:00:37')
      }
      await page.getByRole('button', { name: spec.save, exact: true }).click()
      await expect(page.locator('form')).toHaveCount(0)
      await expect(page.getByRole('heading', { name: `${spec.title} ${suffix}`, exact: true })).toBeVisible()
    }
    const rows = (await h.api('GET', '/noi-dung/' + spec.path)).data.data.items
    const a = rows.find(row => row[spec.field] === `${spec.title} A`)
    const b = rows.find(row => row[spec.field] === `${spec.title} B`)
    assert.equal(a[spec.nullable], null)
    assert.equal(b[spec.nullable], null)
    if (spec.path === 'danh-muc-tin') categoryId = a.id
    if (spec.path === 'tin-tuc') assert.equal(b.xuat_ban_luc, '2026-10-16T10:00:37.000000Z')
    const card = name => page.locator('article').filter({ has: page.getByRole('heading', { name, exact: true }) })
    await card(`${spec.title} A`).getByRole('button', { name: 'Sửa', exact: true }).click()
    await page.getByLabel(spec.label, { exact: true }).fill('Bản nháp A không được ghi vào B')
    await card(`${spec.title} B`).getByRole('button', { name: 'Sửa', exact: true }).click()
    await expect(page.getByLabel(spec.label, { exact: true })).toHaveValue(`${spec.title} B`)
    if (spec.path === 'tin-tuc') await expect(page.getByLabel('Thời điểm xuất bản', { exact: true })).toHaveValue('2026-10-16T17:00:37')
    await page.getByLabel(spec.label, { exact: true }).fill(`${spec.title} B đã sửa`)
    await page.getByRole('button', { name: spec.save, exact: true }).click()
    await expect(page.locator('form')).toHaveCount(0)
    const afterA = (await h.api('GET', `/noi-dung/${spec.path}/${a.id}`)).data.data
    const afterB = (await h.api('GET', `/noi-dung/${spec.path}/${b.id}`)).data.data
    assert.equal(afterA[spec.field], `${spec.title} A`)
    assert.equal(afterB[spec.field], `${spec.title} B đã sửa`)
    assert.equal(afterB[spec.nullable], null)
    if (spec.path === 'tin-tuc') assert.equal(afterB.xuat_ban_luc, b.xuat_ban_luc)
    // The new-record editor must also reset when an existing row is selected.
    await page.getByRole('button', { name: spec.add, exact: true }).click()
    await page.getByLabel(spec.label, { exact: true }).fill('Chưa lưu')
    await card(`${spec.title} A`).getByRole('button', { name: 'Sửa', exact: true }).click()
    await expect(page.getByLabel(spec.label, { exact: true })).toHaveValue(`${spec.title} A`)
    await page.getByRole('button', { name: 'Hủy', exact: true }).click()
    if (spec.path === 'danh-muc-tin') {
      await card('Danh mục B đã sửa').getByRole('button', { name: 'Sửa', exact: true }).click()
      await page.getByLabel(spec.label, { exact: true }).fill('Danh mục A')
      await page.getByRole('button', { name: spec.save, exact: true }).click()
      await expect(page.locator('form').getByRole('alert')).toBeVisible()
      await expect(page.locator('.invalid-feedback')).toContainText('Tên danh mục tin đã tồn tại.')
      await page.getByLabel(spec.label, { exact: true }).fill('Danh mục B đã sửa')
      await page.getByRole('button', { name: spec.save, exact: true }).click()
      await expect(page.locator('form')).toHaveCount(0)
    }
  }
  assert.deepEqual(h.errors, [])
})

test('Service/news pagination reaches page two, edits there, recovers failures and clamps after deletion', { timeout: 120000 }, async t => {
  const h = await fixture(t)
  const { page } = h
  const category = await h.api('POST', '/noi-dung/danh-muc-tin', { ten_danh_muc: 'Phân trang', duong_dan: 'phan-trang' })
  for (const module of ['dich-vu', 'tin-tuc']) {
    for (let i = 1; i <= 16; i++) {
      const fields = module === 'dich-vu' ? { ten_dich_vu: 'Nội dung ' + i } : { tieu_de: 'Nội dung ' + i, danh_muc_tin_id: category.data.data.id }
      assert.equal((await h.api('POST', '/noi-dung/' + module, { ...fields, duong_dan: 'noi-dung-' + i, noi_dung: 'Chi tiết', tom_tat: null })).status, 201)
    }
    await page.goto(h.origin + '/admin/noi-dung/' + module)
    await expect(page.getByText('Trang 1 / 2', { exact: true })).toBeVisible()
    await expect(page.locator('article')).toHaveCount(15)
    await expect(page.getByRole('button', { name: 'Trang trước', exact: true })).toBeDisabled()
    // The failed second page must not look like an empty database.
    await page.route(`**/api/noi-dung/${module}?page=2`, route => route.fulfill({ status: 500, json: { message: 'Test failure' } }))
    await page.getByRole('button', { name: 'Trang sau', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Tải lại danh sách', exact: true })).toBeVisible()
    await page.unroute(`**/api/noi-dung/${module}?page=2`)
    await page.getByRole('button', { name: 'Tải lại danh sách', exact: true }).click()
    await expect(page.getByText('Trang 2 / 2', { exact: true })).toBeVisible()
    await expect(page.locator('article')).toHaveCount(1)
    await expect(page.getByRole('button', { name: 'Trang sau', exact: true })).toBeDisabled()
    await page.getByRole('button', { name: 'Sửa', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Trang trước', exact: true })).toBeDisabled()
    await page.getByLabel('Nội dung *', { exact: true }).fill('Sửa tại trang hai')
    await page.getByRole('button', { name: module === 'dich-vu' ? 'Lưu dịch vụ' : 'Lưu bài viết', exact: true }).click()
    await expect(page.locator('form')).toHaveCount(0)
    await expect(page.getByText('Trang 2 / 2', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Trang trước', exact: true }).click()
    await expect(page.getByText('Trang 1 / 2', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Trang sau', exact: true }).click()
    await expect(page.locator('article')).toHaveCount(1)
    page.once('dialog', dialog => dialog.accept())
    await page.getByRole('button', { name: 'Xóa', exact: true }).click()
    await expect(page.locator('article')).toHaveCount(15)
    await expect(page.getByRole('navigation', { name: 'Phân trang nội dung', exact: true })).toHaveCount(0)
    assert.equal((await h.api('GET', '/noi-dung/' + module)).data.data.pagination.total, 15)
  }
  assert.deepEqual(h.errors, [])
})

test('Guest routes, empty public states and Admin mobile routes remain usable', { timeout: 120000 }, async t => {
  const h = await fixture(t, { authenticated: false })
  const { page } = h
  for (const route of ['gioi-thieu', 'lien-he', 'dich-vu', 'danh-muc-tin', 'tin-tuc', 'banner']) {
    await page.goto(h.origin + '/admin/noi-dung/' + route)
    await page.waitForURL(h.origin + '/dang-nhap')
  }
  await page.setViewportSize({ width: 390, height: 844 })
  for (const [route, message] of [['gioi-thieu', 'Nội dung đang được cập nhật.'], ['lien-he', 'Thông tin liên hệ đang được cập nhật.'], ['dich-vu', 'Dịch vụ đang được cập nhật.'], ['tin-tuc', 'Chưa có bài viết công khai.']]) {
    await page.goto(h.origin + '/' + route)
    await expect(page.getByRole('main')).toContainText(message)
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
  }
  await page.goto(h.origin + '/dang-nhap')
  await page.getByLabel('Email', { exact: true }).fill('admin@content.test')
  await page.getByLabel('Mật khẩu', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click()
  await page.waitForURL(h.origin + '/admin')
  for (const [route, heading, add] of [
    ['', 'Nội dung website'], ['/gioi-thieu', 'Giới thiệu'], ['/lien-he', 'Liên hệ'],
    ['/dich-vu', 'Quản lý dịch vụ', 'Thêm dịch vụ'], ['/danh-muc-tin', 'Danh mục tin tức', 'Thêm danh mục'], ['/tin-tuc', 'Quản lý tin tức', 'Thêm bài viết'],
  ]) {
    await page.goto(h.origin + '/admin/noi-dung' + route)
    await expect(page.getByRole('heading', { name: heading, exact: true, level: 1 })).toBeVisible()
    await expect(page.getByText(/Đang tải/)).toHaveCount(0)
    if (add) await page.getByRole('button', { name: add, exact: true }).click()
    if (route) await expect(page.locator('form')).toBeVisible()
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
  }
  assert.deepEqual(h.errors, [])
})
