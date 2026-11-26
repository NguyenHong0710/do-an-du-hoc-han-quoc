import { test } from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
test('Live contact page: real HP image, guest form and responsive layout, no writes', { timeout: 60000 }, async t => {
  const origin = 'http://127.0.0.1:5173', browser = await chromium.launch({ channel: 'msedge', headless: true }); t.after(() => browser.close())
  const context = await browser.newContext()
  await context.route('**/*', r => new URL(r.request().url()).origin === origin && r.request().method() === 'GET' ? r.continue() : r.abort())
  const page = await context.newPage(), errors = [], results = []
  page.on('pageerror', e => errors.push(e.message))
  const out = new URL('../../work/contact-form/', import.meta.url); await fs.mkdir(out, { recursive: true })
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({ width, height: 1000 }); await page.goto(origin + '/lien-he')
    await expect(page.getByRole('heading', { level: 1 })).toContainText('ĐĂNG KÝ TƯ VẤN')
    await expect(page.getByRole('button', { name: 'Đăng ký tư vấn miễn phí', exact: true })).toBeVisible()
    const photo = page.locator('.hp-contact-photo img'); await expect(photo).toBeVisible()
    await expect(photo).toHaveJSProperty('naturalWidth', 1050)
    const metrics = await page.evaluate(() => { const f = document.querySelector('.hp-contact-form-card').getBoundingClientRect(), p = document.querySelector('.hp-contact-story').getBoundingClientRect(); return { overflow: document.documentElement.scrollWidth > innerWidth, formFirst: f.top < p.top, twoColumns: p.left < f.left } })
    assert.equal(metrics.overflow, false); assert.equal(width <= 760 ? metrics.formFirst : metrics.twoColumns, true)
    await page.locator('.hp-contact').screenshot({ path: fileURLToPath(new URL(`live-${width}.png`, out)) }); results.push({ width, ...metrics })
  }
  await page.getByRole('button', { name: 'Đăng ký tư vấn miễn phí', exact: true }).click()
  await expect(page.locator('#hp-contact-name-error')).toBeVisible(); await expect(page.locator('#hp-contact-phone-error')).toBeVisible()
  assert.deepEqual(errors, []); await fs.writeFile(new URL('live-layout.json', out), JSON.stringify({ results, errors, writes: 0 }, null, 2))
})
