// Real React + Laravel; only SQLite :memory: and a unique temporary image disk.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mkdir } from 'node:fs/promises'
import { join } from 'node:path'
import { chromium, expect } from 'playwright/test'
import { contentHarness, password } from './support/content-harness.mjs'

async function fixture(t) {
  const h = await contentHarness()
  t.after(() => h.close())
  const browser = await chromium.launch({ channel: 'msedge', headless: true })
  t.after(() => browser.close())
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } })
  await context.route('**/*', route => new URL(route.request().url()).origin === h.origin ? route.continue() : route.abort())
  const page = await context.newPage()
  const errors = []
  context.on('page', p => p.on('pageerror', error => errors.push(error.message)))
  page.on('pageerror', error => errors.push(error.message))
  await page.goto(h.origin + '/dang-nhap')
  await page.getByLabel('Email', { exact: true }).fill('admin@content.test')
  await page.getByLabel('Mật khẩu', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click()
  await page.waitForURL(h.origin + '/admin')
  const token = (await h.api('POST', '/login', { email: 'admin@content.test', password })).data.data.token
  const api = (method, path, body) => h.api(method, path, body, token)
  // A synthetic illustration generated only for tests; no external or real photos.
  const png = Buffer.from(await page.evaluate(() => {
    const canvas = document.createElement('canvas'); canvas.width = 960; canvas.height = 720
    const c = canvas.getContext('2d')
    const g = c.createLinearGradient(0, 0, 960, 720); g.addColorStop(0, '#eaf6fc'); g.addColorStop(1, '#3d9bd1')
    c.fillStyle = g; c.fillRect(0, 0, 960, 720)
    c.fillStyle = '#ffffff'; c.beginPath(); c.arc(710, 180, 90, 0, Math.PI * 2); c.fill()
    c.fillStyle = '#8dcced'; c.beginPath(); c.moveTo(0, 620); c.lineTo(360, 270); c.lineTo(820, 720); c.lineTo(0, 720); c.fill()
    c.fillStyle = '#344f68'; c.font = 'bold 34px Arial'; c.fillText('ẢNH KIỂM THỬ', 62, 92)
    c.font = '24px Arial'; c.fillText('Chỉ dùng trong môi trường cô lập', 62, 135)
    return canvas.toDataURL('image/png').split(',')[1]
  }), 'base64')
  const upload = { name: 'isolated-test.png', mimeType: 'image/png', buffer: png }
  return { ...h, page, context, api, errors, upload }
}

async function fillImage(scope, upload, description) {
  await scope.getByLabel('Ảnh', { exact: true }).setInputFiles(upload)
  await scope.getByLabel('Mô tả ảnh *', { exact: true }).fill(description)
}

async function save(page) {
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('thành công')
}

test('About editor uploads, previews, reorders, hides and renders all layouts on desktop/mobile', { timeout: 180000 }, async t => {
  const h = await fixture(t)
  const { page } = h
  const legacy = 'Nội dung kiểm thử được giữ nguyên.\n\nDữ liệu này chỉ tồn tại trong SQLite cô lập.'
  const created = await h.api('POST', '/noi-dung/trang', { ma_trang: 'GIOI_THIEU', tieu_de: 'Một hành trình, nhiều góc nhìn', tom_tat: 'Bản xem thử bố cục Giới thiệu. Toàn bộ chữ và hình trong bản này là dữ liệu kiểm thử.', noi_dung: legacy, trang_thai: 'CONG_KHAI' })
  assert.equal(created.status, 201)
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(page.getByLabel('Nội dung *', { exact: true })).toHaveValue(legacy)
  await page.getByRole('button', { name: 'Thiết kế bằng các khối', exact: true }).click()
  await fillImage(page.locator('.about-editor-panel').filter({ has: page.getByRole('heading', { name: 'Phần mở đầu', exact: true }) }), h.upload, 'Ảnh mở đầu kiểm thử')

  await page.getByRole('button', { name: 'Thêm khối', exact: true }).click()
  let block = page.locator('.about-block-editor').nth(0)
  await block.getByLabel('Tiêu đề khối', { exact: true }).fill('Không gian cho câu chuyện của bạn')
  await block.getByLabel('Nội dung khối', { exact: true }).fill('Khối ảnh và nội dung có thể dùng cho hoạt động, con người hoặc cơ sở vật chất.\n\nĐây là văn bản kiểm thử, không phải thông tin thật của trung tâm.')
  await block.getByLabel('Vị trí ảnh trên desktop').selectOption('trai')
  await fillImage(block, h.upload, 'Ảnh khối kiểm thử')
  await block.getByLabel('Chú thích dưới ảnh').fill('Chú thích ảnh kiểm thử')

  await page.getByLabel('Kiểu khối', { exact: true }).selectOption('luoi_the')
  await page.getByRole('button', { name: 'Thêm khối', exact: true }).click()
  block = page.locator('.about-block-editor').nth(1)
  await block.getByLabel('Tiêu đề khối', { exact: true }).fill('Những góc nhìn được lựa chọn')
  for (const title of ['Không gian học tập', 'Hoạt động kết nối', 'Câu chuyện của bạn']) {
    await block.getByRole('button', { name: 'Thêm thẻ', exact: true }).click()
    const card = block.locator('.about-card-editor').last()
    await card.getByLabel('Tiêu đề thẻ').fill(title)
    await card.getByLabel('Nội dung thẻ').fill('Thẻ nội dung thử nghiệm. Bạn tự nhập thông tin và ảnh khi sử dụng.')
    await fillImage(card, h.upload, 'Ảnh thẻ kiểm thử ' + title)
  }
  await block.locator('.about-card-editor').last().getByRole('button', { name: 'Đưa thẻ lên', exact: true }).click()

  await page.getByLabel('Kiểu khối', { exact: true }).selectOption('van_ban')
  await page.getByRole('button', { name: 'Thêm khối', exact: true }).click()
  block = page.locator('.about-block-editor').nth(2)
  await block.getByLabel('Tiêu đề khối').fill('Một thông điệp nổi bật')
  await block.getByLabel('Nội dung khối').fill('Khối văn bản có thể dành cho định hướng, giá trị hoặc bất kỳ thông điệp nào bạn muốn chia sẻ.')
  await page.getByRole('button', { name: 'Thêm khối', exact: true }).click()
  block = page.locator('.about-block-editor').nth(3)
  await block.getByLabel('Nội dung khối').fill('NỘI DUNG ẨN KHÔNG ĐƯỢC CÔNG KHAI')
  await block.getByLabel('Hiển thị khối').uncheck()
  await page.getByRole('button', { name: 'Đưa khối 4 lên', exact: true }).click()

  const writes = () => h.requests.filter(r => r.url.startsWith('/api/noi-dung/trang') && r.method !== 'GET').length
  const beforePreview = writes()
  await page.getByRole('button', { name: 'Xem trước', exact: true }).click()
  await expect(page.getByRole('region', { name: 'Xem trước Giới thiệu' })).toContainText('Không gian cho câu chuyện của bạn')
  assert.equal(writes(), beforePreview)
  assert.equal((await h.api('GET', '/noi-dung/trang/' + created.data.data.id)).data.data.cau_truc, null)
  await save(page)
  await page.getByRole('button', { name: 'Đóng xem trước', exact: true }).click()
  const stored = (await h.api('GET', '/noi-dung/trang/' + created.data.data.id)).data.data
  assert.equal(stored.noi_dung, legacy)
  assert.equal(stored.cau_truc.cac_khoi.length, 4)
  assert.equal(stored.cau_truc.cac_khoi[1].cac_the[1].tieu_de, 'Câu chuyện của bạn')
  assert.equal(stored.cau_truc.cac_khoi[2].hien, false)
  assert.ok(stored.cau_truc.mo_dau.anh.url.startsWith('/__content_test_image/'))
  await page.reload()
  await expect(page.getByLabel('Nội dung giới thiệu', { exact: true })).toHaveValue(legacy)
  const shotDir = process.env.ABOUT_SCREENSHOT_DIR
  if (shotDir) {
    await mkdir(shotDir, { recursive: true })
    await page.screenshot({ path: join(shotDir, 'about-admin-desktop.png'), fullPage: true })
  }
  await page.setViewportSize({ width: 390, height: 844 })
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
  if (shotDir) await page.screenshot({ path: join(shotDir, 'about-admin-mobile.png'), fullPage: true })

  const publicData = (await h.api('GET', '/public/noi-dung/GIOI_THIEU')).data.data
  assert.equal(publicData.cau_truc.cac_khoi.length, 3)
  assert.ok(!JSON.stringify(publicData).includes('NỘI DUNG ẨN'))
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({ width, height: width > 1000 ? 1000 : 844 })
    await page.goto(h.origin + '/gioi-thieu')
    await expect(page.locator('.hp-about h1')).toHaveText('Một hành trình, nhiều góc nhìn')
    await expect(page.locator('.about-card')).toHaveCount(3)
    await expect(page.locator('.hp-about')).not.toContainText('NỘI DUNG ẨN')
    // Exercise native lazy loading by bringing each image into view first.
    for (const image of await page.locator('.hp-about img').all()) await image.scrollIntoViewIfNeeded()
    await expect.poll(() => page.locator('.hp-about img').evaluateAll(imgs => imgs.every(img => img.complete && img.naturalWidth > 0))).toBe(true)
    await page.evaluate(() => window.scrollTo(0, 0))
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No overflow at ' + width)
    const columns = await page.locator('.about-intro').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length)
    assert.equal(columns, width >= 992 ? 2 : 1)
    if (shotDir && [1440, 390].includes(width)) await page.screenshot({ path: join(shotDir, width === 1440 ? 'about-desktop.png' : 'about-mobile.png'), fullPage: true })
  }
  await page.route('**/__content_test_image/**', route => route.abort())
  await page.reload()
  await expect(page.locator('.hp-about')).toBeVisible()
  for (const photo of await page.locator('.about-photo').all()) await photo.scrollIntoViewIfNeeded()
  await expect(page.locator('.about-photo-fallback')).toHaveCount(5)
  assert.deepEqual(h.errors, [])
})

test('About editor preserves failed drafts, cancels changes, removes photos, accepts caption-only and escapes text', { timeout: 120000 }, async t => {
  const h = await fixture(t)
  const { page } = h
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(page.getByLabel('Tiêu đề *', { exact: true })).toHaveValue('Giới thiệu')
  await page.getByRole('button', { name: 'Thiết kế bằng các khối' }).click()
  await page.getByLabel('Trạng thái *').selectOption('CONG_KHAI')
  await page.getByRole('button', { name: 'Thêm khối', exact: true }).click()
  let block = page.locator('.about-block-editor').first()
  await fillImage(block, h.upload, 'Ảnh chỉ có chú thích')
  await block.getByLabel('Chú thích dưới ảnh').fill('Ảnh kèm chú thích, không có tiêu đề hoặc đoạn văn')
  await page.route('**/api/noi-dung/trang', route => route.request().method() === 'POST' ? route.fulfill({ status: 500, json: { message: 'Lỗi lưu thử nghiệm' } }) : route.continue())
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Lỗi lưu thử nghiệm')
  await expect(block.getByLabel('Chú thích dưới ảnh')).toHaveValue('Ảnh kèm chú thích, không có tiêu đề hoặc đoạn văn')
  await page.unroute('**/api/noi-dung/trang')
  await save(page)
  await page.reload()
  block = page.locator('.about-block-editor').first()
  await expect(block.locator('img')).toBeVisible()
  await block.getByLabel('Tiêu đề khối').fill('Bản chưa lưu')
  page.once('dialog', dialog => dialog.dismiss())
  await page.getByRole('link', { name: 'Liên hệ', exact: true }).click()
  await page.waitForURL(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(block.getByLabel('Tiêu đề khối')).toHaveValue('Bản chưa lưu')
  page.once('dialog', dialog => dialog.accept())
  await page.getByRole('button', { name: 'Hủy thay đổi' }).click()
  await expect(block.getByLabel('Tiêu đề khối')).toHaveValue('')
  await block.getByRole('button', { name: 'Gỡ ảnh' }).click()
  await block.getByLabel('Nội dung khối').fill('<script>window.__aboutInjected=true</script>\nVăn bản thuần')
  await save(page)
  await page.goto(h.origin + '/gioi-thieu')
  await expect(page.locator('.hp-about')).toContainText('<script>window.__aboutInjected=true</script>')
  assert.equal(await page.evaluate(() => window.__aboutInjected), undefined)
  await expect(page.locator('.hp-about img')).toHaveCount(0)
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(page.locator('.about-block-editor')).toHaveCount(1)
  await page.getByLabel('Nội dung giới thiệu', { exact: true }).fill('Nội dung còn lại sau khi xóa khối')
  page.once('dialog', dialog => dialog.accept())
  await page.getByRole('button', { name: 'Xóa khối' }).click()
  await save(page)
  await page.reload()
  await expect(page.locator('.about-block-editor')).toHaveCount(0)
  assert.deepEqual(h.errors, [])
})
