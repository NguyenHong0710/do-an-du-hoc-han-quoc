import assert from 'node:assert/strict'
import { test } from 'node:test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'
import { fileURLToPath } from 'node:url'

test('Contact and footer render phone/email as plain text with responsive cards and empty/error states without writes', { timeout: 90000 }, async (t) => {
  const server = await createServer({
    root: fileURLToPath(new URL('../', import.meta.url)), configFile: false,
    cacheDir: 'node_modules/.vite-contact-test', plugins: [react()],
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api') },
    server: { host: '127.0.0.1', port: 0, hmr: false },
  })
  await server.listen()
  t.after(() => server.close())
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await chromium.launch({ channel: 'msedge', headless: true })
  t.after(() => browser.close())
  const page = await browser.newPage()
  const writes = [], errors = []
  page.on('pageerror', error => errors.push(error.message))
  page.on('request', request => { if (!['GET', 'HEAD', 'OPTIONS'].includes(request.method())) writes.push(request.url()) })
  await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
  let status = 200
  let data = {
    tieu_de: 'Liên hệ Trung tâm Du học Hàn Quốc HP',
    tom_tat: 'Kết nối với HP để được tư vấn về kế hoạch du học Hàn Quốc.',
    noi_dung: 'Điện thoại\n0399 993 602\n0969 839 841\n\nEmail\ntrungtamduhochp@gmail.com\n\nVăn phòng Hải Phòng\nTDP Tân Dương 1, phường Thủy Nguyên, Hải Phòng, Việt Nam.',
  }
  await page.route('**/api/public/noi-dung/LIEN_HE', route => route.fulfill({ status, json: { success: status === 200, data } }))
  for (const width of [1440, 768, 390]) {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(origin + '/lien-he')
    await expect(page.locator('.hp-contact h1')).toHaveText(data.tieu_de)
    await expect(page.locator('.hp-contact-card')).toHaveCount(3)
    await expect(page.locator('.hp-contact-lead')).toHaveText(data.tom_tat)
    await expect(page.locator('a[href^="tel:"], a[href^="mailto:"]')).toHaveCount(0)
    await expect(page.locator('.hp-contact-value')).toHaveText(['0399 993 602', '0969 839 841', 'trungtamduhochp@gmail.com'])
    await expect(page.locator('.hp-footer-phone-value')).toHaveText(['(+84) 399 993 602', '(+84) 969 839 841'])
    await expect(page.getByRole('link', { name: 'Đăng ký tư vấn', exact: true })).toHaveAttribute('href', '/lien-he')
    assert.equal(await page.locator('.hp-contact-grid').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length), width > 575 ? 2 : 1)
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth === innerWidth))
    await expect(page.locator('.hp-footer-offices > div').nth(1)).toBeHidden()
    await expect(page.locator('.hp-footer-offices > div').nth(2)).toBeHidden()
    await expect(page.locator('.hp-contact form')).toHaveCount(0)
  }
  data = { ...data, noi_dung: 'Ghi chú\r\n<script>alert(1)</script>\r\njavascript:alert(1)\r\n\r\nEmail\r\nuser+test@example.com' }
  await page.reload()
  await expect(page.locator('.hp-contact-card')).toHaveCount(2)
  await expect(page.locator('.hp-contact')).toContainText('<script>alert(1)</script>')
  await expect(page.locator('.hp-contact script')).toHaveCount(0)
  await expect(page.locator('.hp-contact a')).toHaveCount(0)
  await expect(page.locator('.hp-contact-value')).toHaveText('user+test@example.com')
  status = 404
  await page.reload()
  await expect(page.locator('.hp-contact')).toContainText('Thông tin liên hệ đang được cập nhật.')
  await expect(page.locator('.hp-contact-card')).toHaveCount(0)
  status = 500
  await page.reload()
  await expect(page.getByRole('alert')).toContainText('Chưa tải được thông tin liên hệ.')
  status = 200; data = null
  await page.reload()
  await expect(page.getByRole('alert')).toBeVisible()
  assert.deepEqual(errors, [])
  assert.deepEqual(writes, [])
})
