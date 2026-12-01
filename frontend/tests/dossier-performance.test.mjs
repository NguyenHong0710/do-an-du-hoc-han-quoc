import test from 'node:test'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
import { journeyHarness } from './support/school-journey-harness.mjs'

const documentList = url => /\/giay-to\?/.test(url)

test('dossier tabs load on demand, keep drafts, parallelize supplements and refresh progress', { timeout: 90000 }, async t => {
  const h = await journeyHarness({ adminDetail: true, scenario: 'blocked' })
  t.after(() => h.close())
  const browser = await chromium.launch({ channel: 'chrome', headless: true })
  t.after(() => browser.close())
  const errors = [], page = await h.session(browser, errors)
  // This harness has no school-supplement tables; keep its unrelated endpoint local and deterministic.
  const stubSupplements = page => page.route('**/giay-to-bo-sung?*', route => route.fulfill({ json: { data: { items: [], can_tao: false, truong_da_nop: [] } } }))
  await stubSupplements(page)
  const requests = []
  page.on('request', r => { if (r.url().includes('/api/')) requests.push(new URL(r.url()).pathname + new URL(r.url()).search) })
  await page.goto(h.origin + '/__journey__/1?role=ADMIN')
  await expect(page.getByRole('tab', { name: 'Tiến độ', exact: true })).toHaveAttribute('aria-selected', 'true')
  await page.waitForLoadState('networkidle')
  assert.equal(requests.filter(documentList).length, 0)
  assert.equal(requests.filter(url => /giay-to-bo-sung|quy-trinh-buoc-03|hop-dong/.test(url)).length, 0)

  let release, workflowFinished = false
  const gate = new Promise(resolve => { release = resolve })
  t.after(() => release())
  await page.route('**/giay-to/quy-trinh-buoc-03', async route => { await gate; await route.continue(); workflowFinished = true })
  await page.getByRole('tab', { name: 'Giấy tờ', exact: true }).click()
  await expect.poll(() => requests.some(url => url.includes('/giay-to-bo-sung?'))).toBe(true)
  assert.equal(workflowFinished, false, 'Supplements start without waiting for step 03')
  release()
  await expect(page.locator('[data-document-id]')).toHaveCount(10)
  await page.waitForLoadState('networkidle')
  await page.getByRole('button', { name: 'Chọn giấy tờ cần nộp', exact: true }).click()
  const checklist = page.getByLabel('Chọn CCCD', { exact: true })
  await checklist.uncheck()
  const beforeSwitch = requests.filter(documentList).length
  await page.getByRole('tab', { name: 'Tiến độ', exact: true }).click()
  await page.getByRole('tab', { name: 'Giấy tờ', exact: true }).click()
  await expect(checklist).not.toBeChecked()
  assert.equal(requests.filter(documentList).length, beforeSwitch, 'Tab switching does not refetch or discard the draft')

  const beforeProgress = requests.filter(url => url.endsWith('/tien-do')).length
  await page.evaluate(() => window.dispatchEvent(new CustomEvent('ho-so:nguon-thay-doi', { detail: '1' })))
  await expect.poll(() => requests.filter(documentList).length).toBeGreaterThan(beforeSwitch)
  await expect.poll(() => requests.filter(url => url.endsWith('/tien-do')).length).toBeGreaterThan(beforeProgress)
  await page.waitForLoadState('networkidle')
  assert.deepEqual(errors, [])
  assert.ok(h.requests.every(r => r.status < 400), JSON.stringify(h.requests.filter(r => r.status >= 400)))
  assert.ok(h.requests.every(r => r.method === 'GET'), 'UI regression test sends no mutations')

  const direct = await h.session(browser, errors), directRequests = []
  await stubSupplements(direct)
  direct.on('request', r => { if (r.url().includes('/api/')) directRequests.push(new URL(r.url()).pathname) })
  await direct.goto(h.origin + '/__journey__/1?role=ADMIN#giay-to-ho-so')
  await expect(direct.getByRole('tab', { name: 'Giấy tờ', exact: true })).toHaveAttribute('aria-selected', 'true')
  await expect(direct.locator('[data-document-id]')).toHaveCount(10)
  assert.equal(directRequests.some(url => url.endsWith('/dang-ky-truong/quy-trinh')), false, 'Unopened progress panel stays unmounted on a document deep link')
  await direct.evaluate(() => { location.hash = '' })
  await expect(direct.getByRole('tab', { name: 'Tiến độ', exact: true })).toHaveAttribute('aria-selected', 'true')
  await expect.poll(() => directRequests.some(url => url.endsWith('/dang-ky-truong/quy-trinh'))).toBe(true)
  assert.deepEqual(errors, [])
})