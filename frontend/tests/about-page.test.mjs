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
  await expect(page.locator('.about-admin > .alert-success')).toContainText('thành công')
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

test('Partner preset saves four fixed image slots through the existing Admin and public page', { timeout: 180000 }, async t => {
  const h = await fixture(t)
  const { page } = h
  const created = await h.api('POST', '/noi-dung/trang', {
    ma_trang: 'GIOI_THIEU', tieu_de: 'Giới thiệu HP · kiểm thử', tom_tat: 'Tóm tắt được giữ nguyên.',
    noi_dung: 'Nội dung gốc cần giữ nguyên.', trang_thai: 'CONG_KHAI',
    cau_truc: { phien_ban: 1, mo_dau: { anh: null }, cac_khoi: [
      { id: 'gioi-thieu-trung-tam', loai: 'anh_noi_dung', hien: true, tieu_de: 'Về trung tâm HP', noi_dung: 'Giới thiệu gốc.', vi_tri_anh: 'trai', anh: null, cac_the: [] },
      { id: 'dinh-huong', loai: 'van_ban', hien: true, tieu_de: 'Định hướng của trung tâm', noi_dung: 'Định hướng gốc.', anh: null, cac_the: [] },
      { id: 'thong-tin-lien-he', loai: 'van_ban', hien: true, tieu_de: 'Thông tin liên hệ', noi_dung: 'Liên hệ chỉ lưu trong nguồn.', anh: null, cac_the: [] },
    ] },
  })
  assert.equal(created.status, 201)
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  const overview = page.locator('[data-block-id="gioi-thieu-trung-tam"]')
  await fillImage(overview, h.upload, 'Ảnh gốc của khối khác')
  await save(page)
  const baseline = (await h.api('GET', '/noi-dung/trang/' + created.data.data.id)).data.data
  const block = page.locator('[data-block-id="doi-tac-tuyen-sinh"]')
  await page.getByRole('button', { name: 'Thêm khối Đối tác tuyển sinh', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Thêm khối Đối tác tuyển sinh', exact: true })).toHaveCount(0)
  await expect(block.locator('.about-card-editor')).toHaveCount(4)
  await expect(block.getByRole('button', { name: 'Thêm thẻ', exact: true })).toHaveCount(0)
  await block.getByLabel('Tiêu đề khối', { exact: true }).fill('ĐỐI TÁC · NỘI DUNG KIỂM THỬ')
  await block.getByLabel('Nội dung khối', { exact: true }).fill('Mô tả hợp tác kiểm thử, không phải thông tin thực tế.')
  for (let i = 0; i < 4; i++) await fillImage(block.locator('.about-card-editor').nth(i), { ...h.upload, name: 'slot-' + i + '.png' }, 'Ảnh hợp tác vị trí ' + i)
  const writes = () => h.requests.filter(r => r.url.startsWith('/api/noi-dung/trang') && r.method !== 'GET').length
  const beforePreview = writes()
  await page.getByRole('button', { name: 'Xem trước', exact: true }).click()
  const preview = page.getByRole('region', { name: 'Xem trước Giới thiệu' })
  await expect(preview.locator('.about-b-partner-main img')).toHaveAttribute('alt', 'Ảnh hợp tác vị trí 0')
  await expect(preview.locator('.about-b-partner-small img')).toHaveCount(3)
  assert.equal(writes(), beforePreview)
  await save(page)
  await page.getByRole('button', { name: 'Đóng xem trước', exact: true }).click()
  const stored = (await h.api('GET', '/noi-dung/trang/' + baseline.id)).data.data
  const getPartner = data => data.cau_truc.cac_khoi.find(b => b.id === 'doi-tac-tuyen-sinh')
  const unchanged = data => {
    assert.deepEqual(data.cau_truc.cac_khoi.filter(b => b.id !== 'doi-tac-tuyen-sinh'), baseline.cau_truc.cac_khoi)
    for (const key of ['tieu_de', 'tom_tat', 'noi_dung', 'trang_thai']) assert.equal(data[key], baseline[key])
    assert.deepEqual(data.cau_truc.mo_dau, baseline.cau_truc.mo_dau)
  }
  unchanged(stored)
  assert.deepEqual(stored.cau_truc.cac_khoi.map(b => b.id), ['gioi-thieu-trung-tam', 'doi-tac-tuyen-sinh', 'dinh-huong', 'thong-tin-lien-he'])
  assert.equal(getPartner(stored).loai, 'luoi_the')
  assert.equal(getPartner(stored).cac_the.length, 4)
  await page.reload()
  await expect(block.getByLabel('Tiêu đề khối', { exact: true })).toHaveValue('ĐỐI TÁC · NỘI DUNG KIỂM THỬ')
  await expect(block.locator('.about-image-preview img')).toHaveCount(4)
  const shotDir = process.env.ABOUT_SCREENSHOT_DIR
  if (shotDir) {
    await mkdir(shotDir, { recursive: true })
    await block.screenshot({ path: join(shotDir, 'partner-admin-desktop.png') })
  }
  for (const width of [1440, 768, 390]) {
    await page.setViewportSize({ width, height: 1000 })
    await page.goto(h.origin + '/gioi-thieu')
    const partners = page.locator('.about-b-partners')
    await expect(partners).toContainText('ĐỐI TÁC · NỘI DUNG KIỂM THỬ')
    await expect(partners).toContainText('Mô tả hợp tác kiểm thử, không phải thông tin thực tế.')
    await expect(partners.locator('img')).toHaveCount(4)
    assert.deepEqual(await partners.locator('img').evaluateAll(xs => xs.map(x => x.getAttribute('src'))), getPartner(stored).cac_the.map(c => c.anh.url))
    for (const image of await partners.locator('img').all()) await image.scrollIntoViewIfNeeded()
    await expect.poll(() => partners.locator('img').evaluateAll(xs => xs.every(x => x.complete && x.naturalWidth > 0))).toBe(true)
    const geometry = await partners.evaluate(el => {
      const big = el.querySelector('.about-b-partner-main').getBoundingClientRect()
      const small = [...el.querySelectorAll('.about-b-partner-small')].map(e => e.getBoundingClientRect())
      return { bigWidth: big.width, smallWidths: small.map(e => e.width), smallTop: small.map(e => e.top), bigBottom: big.bottom, columns: getComputedStyle(el).gridTemplateColumns.split(' ').length }
    })
    assert.ok(geometry.smallWidths.every(width => geometry.bigWidth > width * 2.5))
    assert.ok(geometry.smallTop.every(top => top > geometry.bigBottom))
    assert.ok(geometry.smallTop.every(top => Math.abs(top - geometry.smallTop[0]) < 1))
    assert.equal(geometry.columns, width <= 700 ? 1 : 2)
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    await expect(page.locator('.hp-about-b')).not.toContainText('Liên hệ chỉ lưu trong nguồn.')
    if (shotDir) {
      await page.evaluate(() => window.scrollTo(0, 0))
      await page.screenshot({ path: join(shotDir, 'partner-public-' + width + '.png'), fullPage: true })
    }
  }
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(block).toBeVisible()
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
  if (shotDir) await block.screenshot({ path: join(shotDir, 'partner-admin-mobile.png') })
  // Replace the large image, clear only the middle small image, and edit copy.
  await fillImage(block.locator('.about-card-editor').nth(0), { ...h.upload, name: 'replacement.png' }, 'Ảnh lớn thay thế')
  await block.locator('.about-card-editor').nth(2).getByRole('button', { name: 'Gỡ ảnh', exact: true }).click()
  await block.getByLabel('Tiêu đề khối', { exact: true }).fill('Đối tác sau chỉnh sửa')
  await block.getByLabel('Nội dung khối', { exact: true }).fill('Mô tả sau chỉnh sửa.')
  await page.route('**/api/noi-dung/trang/' + baseline.id, route => route.request().method() === 'POST' ? route.fulfill({ status: 500, json: { message: 'Lỗi lưu kiểm thử' } }) : route.continue())
  await page.getByRole('button', { name: 'Lưu nội dung', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Lỗi lưu kiểm thử')
  await expect(block.locator('.about-image-preview img')).toHaveCount(3)
  await page.unroute('**/api/noi-dung/trang/' + baseline.id)
  await save(page)
  const changed = (await h.api('GET', '/noi-dung/trang/' + baseline.id)).data.data
  unchanged(changed)
  const cards = getPartner(changed).cac_the
  assert.notEqual(cards[0].anh.duong_dan, getPartner(stored).cac_the[0].anh.duong_dan)
  assert.equal(cards[2].anh, null)
  for (const i of [1, 3]) assert.deepEqual(cards[i], getPartner(stored).cac_the[i])
  await page.goto(h.origin + '/gioi-thieu')
  await expect(page.locator('.about-b-partner-main img')).toHaveAttribute('alt', 'Ảnh lớn thay thế')
  await expect(page.locator('.about-b-partner-small').nth(1).locator('.about-b-missing-photo')).toHaveCount(1)
  await expect(page.locator('.about-b-partner-small').nth(2).locator('img')).toHaveAttribute('alt', 'Ảnh hợp tác vị trí 3')
  await expect(page.locator('.about-b-partners')).toContainText('Đối tác sau chỉnh sửa')
  await expect(page.locator('.about-b-partners')).toContainText('Mô tả sau chỉnh sửa.')
  // Hiding/deleting must not resurrect the old hardcoded placeholder.
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await block.getByLabel('Hiển thị khối', { exact: true }).uncheck()
  await save(page)
  await page.goto(h.origin + '/gioi-thieu')
  await expect(page.locator('.about-b-overview')).toBeVisible()
  await expect(page.locator('.about-b-partners')).toHaveCount(0)
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await block.getByLabel('Hiển thị khối', { exact: true }).check()
  await save(page)
  await page.goto(h.origin + '/gioi-thieu')
  await expect(page.locator('.about-b-partners')).toContainText('Đối tác sau chỉnh sửa')
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  page.once('dialog', dialog => dialog.accept())
  await block.getByRole('button', { name: 'Xóa khối', exact: true }).click()
  await save(page)
  unchanged((await h.api('GET', '/noi-dung/trang/' + baseline.id)).data.data)
  await page.goto(h.origin + '/gioi-thieu')
  await expect(page.locator('.about-b-overview')).toBeVisible()
  await expect(page.locator('.about-b-partners')).toHaveCount(0)
  assert.deepEqual(h.errors, [])
})

test('Visa gallery saves more than four images, saves without repeated confirmation and preserves existing blocks', { timeout: 180000 }, async t => {
  const h = await fixture(t), { page } = h
  await page.emulateMedia({ reducedMotion: 'reduce' })
  const created = await h.api('POST', '/noi-dung/trang', {
    ma_trang: 'GIOI_THIEU', tieu_de: 'Giới thiệu HP · kiểm thử', tom_tat: 'Tóm tắt cũ', noi_dung: 'Nội dung cũ', trang_thai: 'CONG_KHAI',
    cau_truc: { phien_ban: 1, mo_dau: { anh: null }, cac_khoi: [
      { id: 'doi-tac-tuyen-sinh', loai: 'luoi_the', hien: true, tieu_de: 'Đối tác tuyển sinh', noi_dung: 'Đối tác cũ', vi_tri_anh: 'phai', anh: null, cac_the: [] },
      { id: 'dinh-huong', loai: 'van_ban', hien: true, tieu_de: 'Định hướng của trung tâm', noi_dung: 'Định hướng cũ', vi_tri_anh: 'phai', anh: null, cac_the: [] },
    ] },
  })
  assert.equal(created.status, 201)
  const baseline = created.data.data
  const getSaved = async () => (await h.api('GET', '/noi-dung/trang/' + baseline.id)).data.data
  const visa = data => data.cau_truc.cac_khoi.find(b => b.id === 'vinh-danh-visa')
  const unchanged = data => {
    assert.deepEqual(data.cau_truc.cac_khoi.filter(b => b.id !== 'vinh-danh-visa'), baseline.cau_truc.cac_khoi)
    for (const key of ['tieu_de', 'tom_tat', 'noi_dung', 'trang_thai']) assert.equal(data[key], baseline[key])
    assert.deepEqual(data.cau_truc.mo_dau, baseline.cau_truc.mo_dau)
  }
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await page.getByRole('button', { name: 'Thêm khối Vinh danh học viên đậu visa', exact: true }).click()
  const block = page.locator('[data-block-id="vinh-danh-visa"]')
  await save(page)
  unchanged(await getSaved())
  await page.goto(h.origin + '/gioi-thieu')
  const gallery = page.locator('.about-b-visa')
  await expect(gallery.locator('.about-visa-empty')).toBeVisible()
  assert.deepEqual(await gallery.evaluate(el => [el.previousElementSibling.className, el.nextElementSibling.className]), ['about-b-partners', 'about-b-direction'])
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  const writes = () => h.requests.filter(r => r.url.startsWith('/api/noi-dung/trang') && r.method !== 'GET').length
  for (let i = 0; i < 6; i++) {
    await block.getByRole('button', { name: 'Thêm ảnh visa', exact: true }).click()
    const card = block.locator('.about-card-editor').last()
    await fillImage(card, { ...h.upload, name: `visa-test-${i}.png` }, `Ảnh visa kiểm thử ${i}`)
    await expect(card.getByRole('checkbox')).toHaveCount(0)
  }
  const before = writes()
  assert.equal(writes(), before, 'Choosing images must not upload or publish automatically')
  await block.getByLabel('Tiêu đề khối', { exact: true }).fill('TIN VUI VISA · KIỂM THỬ')
  await block.getByLabel('Nội dung khối', { exact: true }).fill('Thư viện thử nghiệm cô lập.')
  await page.getByRole('button', { name: 'Xem trước', exact: true }).click()
  await expect(page.locator('.about-preview .about-visa-slide')).toHaveCount(6)
  assert.equal(writes(), before)
  await save(page)
  const uploaded = await getSaved()
  unchanged(uploaded)
  assert.equal(visa(uploaded).cac_the.length, 6)
  for (const card of visa(uploaded).cac_the) {
    const response = await h.context.request.get(new URL(card.anh.url, h.origin).href)
    assert.equal(response.status(), 200)
    assert.ok((await response.body()).equals(h.upload.buffer), 'Stored image bytes must survive reload unchanged')
  }
  await page.reload()
  await expect(block.locator('.about-image-preview img')).toHaveCount(6)
  for (const width of [1440, 768, 390, 320]) {
    await page.setViewportSize({ width, height: 1000 })
    await page.goto(h.origin + '/gioi-thieu')
    await expect(gallery).toContainText('TIN VUI VISA · KIỂM THỬ')
    await expect(gallery).toContainText('Thư viện thử nghiệm cô lập.')
    await expect(gallery.locator('.about-visa-slide img')).toHaveCount(6)
    await page.addStyleTag({ content: 'html { scroll-behavior: auto !important; }' })
    const visible = width > 991 ? 4 : width > 575 ? 2 : 1
    await expect(gallery.getByRole('status')).toHaveText(`1–${visible} / 6 ảnh`)
    if (process.env.VISA_SCREENSHOT_DIR) {
      await mkdir(process.env.VISA_SCREENSHOT_DIR, { recursive: true })
      await gallery.evaluate(el => el.scrollIntoView({ behavior: 'instant', block: 'center' }))
      await gallery.screenshot({ path: join(process.env.VISA_SCREENSHOT_DIR, 'test-visa-' + width + '.png') })
    }
    const track = gallery.locator('.about-visa-track')
    const geometry = await track.evaluate(el => ({ width: el.clientWidth, slide: el.firstElementChild.getBoundingClientRect().width, gap: parseFloat(getComputedStyle(el).columnGap) }))
    assert.ok(Math.abs(geometry.slide * visible + geometry.gap * (visible - 1) - geometry.width) < 2)
    await gallery.getByRole('button', { name: 'Ảnh visa tiếp theo' }).click()
    await expect.poll(() => track.evaluate(el => el.scrollLeft)).toBeGreaterThan(20)
    await expect(gallery.getByRole('status')).not.toHaveText(`1–${visible} / 6 ảnh`)
    await gallery.getByRole('button', { name: 'Ảnh visa trước' }).click()
    await expect.poll(() => track.evaluate(el => el.scrollLeft)).toBeLessThan(2)
    await track.focus()
    await page.keyboard.press('ArrowRight')
    await expect.poll(() => track.evaluate(el => el.scrollLeft)).toBeGreaterThan(20)
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    assert.deepEqual(await gallery.locator('.about-visa-slide img').evaluateAll(imgs => imgs.map(img => getComputedStyle(img).objectFit)), Array(6).fill('contain'))
  }
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await block.locator('.about-card-editor').last().getByRole('button', { name: 'Đưa ảnh lên' }).click()
  const first = block.locator('.about-card-editor').first()
  await fillImage(first, { ...h.upload, name: 'replacement.png' }, 'Ảnh visa thay thế')
  await expect(first.getByRole('checkbox')).toHaveCount(0)
  await block.locator('.about-card-editor').nth(1).getByRole('button', { name: 'Xóa ảnh', exact: true }).click()
  await save(page)
  const changed = await getSaved(), oldCards = visa(uploaded).cac_the, cards = visa(changed).cac_the
  unchanged(changed)
  assert.deepEqual(cards.map(c => c.id), [0, 2, 3, 5, 4].map(i => oldCards[i].id))
  assert.notEqual(cards[0].anh.duong_dan, oldCards[0].anh.duong_dan)
  await page.reload()
  await expect(block.locator('.about-image-preview img')).toHaveCount(5)
  await page.goto(h.origin + '/gioi-thieu')
  await expect(gallery.locator('.about-visa-slide img').first()).toHaveAttribute('alt', 'Ảnh visa thay thế')
  assert.deepEqual(await gallery.locator('.about-visa-slide img').evaluateAll(xs => xs.map(x => x.getAttribute('src'))), cards.map(c => c.anh.url))
  await page.goto(h.origin + '/admin/noi-dung/gioi-thieu')
  await expect(block.locator('.about-card-editor')).toHaveCount(5)
  for (const card of await block.locator('.about-card-editor').all()) await card.getByRole('button', { name: 'Gỡ ảnh', exact: true }).click()
  await save(page)
  unchanged(await getSaved())
  await page.goto(h.origin + '/gioi-thieu')
  await expect(gallery.locator('.about-visa-empty')).toBeVisible()
  await expect(page.locator('.about-b-partners')).toBeVisible()
  assert.deepEqual(h.errors, [])
})

test('Visa autoplay handles 1, 4 and 6 images, looping, pauses and reduced motion', { timeout: 240000 }, async t => {
  const h = await fixture(t), { page } = h
  let count = 1
  const cards = Array.from({ length: 6 }, (_, i) => ({ id: `test-visa-${i}`, tieu_de: '', noi_dung: '', anh: { url: `data:image/png;base64,${h.upload.buffer.toString('base64')}`, mo_ta: `Ảnh kiểm thử ${i + 1}`, chu_thich: `Chú thích ${i + 1}`, hien_thi: 'contain' } }))
  await page.route('**/api/public/noi-dung/GIOI_THIEU', route => route.fulfill({ json: { success: true, data: {
    tieu_de: 'Giới thiệu HP kiểm thử', tom_tat: '', noi_dung: '', cau_truc: { phien_ban: 1, mo_dau: { anh: null }, cac_khoi: [
      { id: 'vinh-danh-visa', loai: 'luoi_the', hien: true, tieu_de: 'Visa kiểm thử', noi_dung: 'Không dùng dữ liệu thật', cac_the: cards.slice(0, count) },
    ] },
  } } }))
  const gallery = page.locator('.about-b-visa'), track = gallery.locator('.about-visa-track')
  const status = gallery.getByRole('status')
  async function open(width, amount) {
    count = amount
    await page.setViewportSize({ width, height: 1100 })
    await page.mouse.move(0, 0)
    await page.goto(h.origin + '/gioi-thieu')
    await expect(gallery.locator('.about-visa-slide')).toHaveCount(count)
    await page.addStyleTag({ content: 'html { scroll-behavior: auto !important; }' })
    await gallery.evaluate(el => el.scrollIntoView({ behavior: 'instant', block: 'center' }))
    const visible = width > 991 ? 4 : width > 575 ? 2 : 1
    await expect(status).toHaveText(`1–${Math.min(count, visible)} / ${count} ảnh`)
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    return visible
  }
  // No timer or duplicate slides when every photo already fits.
  for (const [width, amount] of [[1440, 1], [768, 1], [390, 1], [1440, 4]]) {
    const visible = await open(width, amount)
    await expect(gallery.getByRole('button', { name: 'Ảnh visa tiếp theo' })).toBeDisabled()
    await expect(gallery.locator('.about-visa-clone')).toHaveCount(0)
    await page.waitForTimeout(4300)
    await expect(status).toHaveText(`1–${Math.min(amount, visible)} / ${amount} ảnh`)
    assert.equal(await track.evaluate(el => el.scrollLeft), 0)
  }
  // Four photos still autoplay on smaller screens; six work at every breakpoint.
  for (const [width, amount] of [[768, 4], [390, 4], [1440, 6], [768, 6], [390, 6]]) {
    const visible = await open(width, amount)
    await page.waitForTimeout(3000)
    await expect(status).toHaveText(`1–${visible} / ${amount} ảnh`)
    await expect(status).toHaveText(`2–${visible + 1} / ${amount} ảnh`, { timeout: 2500 })
    await expect(gallery.locator('.about-visa-slide figcaption')).toHaveText(cards.slice(0, amount).map(c => c.anh.chu_thich))
  }
  await open(1440, 6)
  // Record real scroll frames to check smooth forward travel and the seamless wrap.
  await track.evaluate(el => { window.visaScrollFrames = []; el.addEventListener('scroll', () => window.visaScrollFrames.push(el.scrollLeft)) })
  await expect(status).toHaveText('2–5 / 6 ảnh', { timeout: 5500 })
  assert.ok(await page.evaluate(() => window.visaScrollFrames.filter(x => x > 0).length > 3))
  await gallery.hover()
  await page.waitForTimeout(600) // Let the already-started smooth transition finish.
  const pausedAt = await track.evaluate(el => el.scrollLeft)
  await page.waitForTimeout(4300)
  assert.equal(await track.evaluate(el => el.scrollLeft), pausedAt)
  await page.mouse.move(0, 0)
  await expect(status).toHaveText('3–6 / 6 ảnh', { timeout: 5500 })
  await track.focus()
  await page.waitForTimeout(600)
  const focusedAt = await track.evaluate(el => el.scrollLeft)
  await page.waitForTimeout(4300)
  assert.equal(await track.evaluate(el => el.scrollLeft), focusedAt)
  await gallery.getByRole('button', { name: 'Ảnh visa tiếp theo' }).click()
  await expect(status).toHaveText('4–1 / 6 ảnh')
  await gallery.getByRole('button', { name: 'Ảnh visa trước' }).click()
  await expect(status).toHaveText('3–6 / 6 ảnh')
  // Resume fresh, then put the real track on its last original image.
  await open(1440, 6)
  await track.evaluate(el => {
    const step = el.firstElementChild.getBoundingClientRect().width + parseFloat(getComputedStyle(el).columnGap)
    el.scrollTo({ left: 5 * step, behavior: 'instant' })
    window.visaScrollFrames = []; el.addEventListener('scroll', () => window.visaScrollFrames.push(el.scrollLeft))
  })
  await expect(status).toHaveText('6–3 / 6 ảnh')
  await expect.poll(() => track.evaluate(el => el.scrollLeft), { timeout: 6000 }).toBeLessThan(2)
  await expect(status).toHaveText('1–4 / 6 ảnh')
  const frames = await page.evaluate(() => window.visaScrollFrames)
  const forwardFrames = frames.filter(x => x > 2)
  assert.ok(forwardFrames.length > 3)
  assert.ok(forwardFrames.every((x, i) => i === 0 || x >= forwardFrames[i - 1] - 1), 'Wrap must travel forward until its invisible reset')
  // Reverse manual navigation wraps too.
  await gallery.getByRole('button', { name: 'Ảnh visa trước' }).click()
  await expect(status).toHaveText('6–3 / 6 ảnh')
  await gallery.getByRole('button', { name: 'Ảnh visa tiếp theo' }).click()
  await expect.poll(() => track.evaluate(el => el.scrollLeft)).toBeLessThan(2)
  // Touch/drag pauses while held and briefly after the interaction.
  await open(390, 6)
  await track.dispatchEvent('pointerdown', { pointerType: 'touch' })
  await page.waitForTimeout(4300)
  await expect(status).toHaveText('1–1 / 6 ảnh')
  await track.dispatchEvent('pointerup', { pointerType: 'touch' })
  await page.waitForTimeout(1500)
  await expect(status).toHaveText('1–1 / 6 ảnh')
  await expect(status).toHaveText('2–2 / 6 ảnh', { timeout: 7500 })
  // Changes to the device preference take effect without reloading.
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await page.waitForTimeout(600)
  const reducedAt = await track.evaluate(el => el.scrollLeft)
  await page.waitForTimeout(4300)
  assert.equal(await track.evaluate(el => el.scrollLeft), reducedAt)
  await gallery.getByRole('button', { name: 'Ảnh visa tiếp theo' }).click()
  await expect(status).toHaveText('3–3 / 6 ảnh')
  await track.focus()
  await page.keyboard.press('ArrowLeft')
  await expect(status).toHaveText('2–2 / 6 ảnh')
  assert.deepEqual(h.errors, [])
})
