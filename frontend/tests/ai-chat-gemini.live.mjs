// Manual, opt-in live Gemini smoke. Never writes contact test records.
import fs from 'node:fs/promises'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
const origin = 'http://127.0.0.1:5173'
const status = await fetch(origin + '/api/public/ai/status').then(r => r.json())
if (!status.data?.configured) {
  console.log('CHƯA CHẠY GEMINI THẬT: backend/.env chưa có GEMINI_API_KEY.')
  process.exit(2)
}
const browser = await chromium.launch({ channel: 'msedge', headless: true })
const results = []
try {
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
  await page.goto(origin)
  await page.getByRole('button', { name: 'Mở Trợ lý AI Du học HP', exact: true }).click()
  const input = page.getByRole('textbox', { name: 'Câu hỏi của bạn', exact: true })
  const scenarios = [
    ['Em GPA 7.0 có trường nào phù hợp?', r => { assert.equal(r.criteria.gpa, 7); assert.ok(r.cards.length); assert.ok(r.cards.every(c => c.status === 'reference')) }],
    ['Em muốn học ở Busan.', r => { assert.equal(r.criteria.gpa, 7); assert.equal(r.criteria.region, 'Busan'); assert.ok(r.cards.every(c => [5,6].includes(c.school_id))) }],
    ['Em muốn học hệ D4-1.', r => { assert.equal(r.criteria.system, 'D4-1'); assert.equal(r.cards.length, 2); assert.ok(r.cards.every(c => c.program_ids.every(id => [9,12].includes(id)))) }],
    ['Trường nào có học phí thấp?', r => { assert.ok(r.cards.every(c => c.text.includes('KRW/năm'))); assert.match(r.text, /theo năm và theo học kỳ/) }],
    ['Đại học Yeungnam có học bổng gì?', r => { assert.ok(r.cards.every(c => c.school_id === 4)); assert.ok(r.cards.every(c => c.text.includes('Chưa có chính sách học bổng'))) }],
    ['So sánh Ngoại ngữ Busan và Kyungnam', r => assert.equal(r.compare_url, '/so-sanh-truong?schools=5,6')],
    ['Có chắc chắn đậu visa không?', r => { assert.equal(r.offer_handoff, true); assert.equal(r.show_handoff, false) }],
    ['Em muốn gặp nhân viên tư vấn.', r => { assert.equal(r.show_handoff, true); assert.equal(r.provider, 'hp') }],
  ]
  for (let i = 0; i < scenarios.length; i++) {
    const [question, verify] = scenarios[i]
    if (i) await new Promise(resolve => setTimeout(resolve, 12500))
    const start = Date.now()
    const response = page.waitForResponse(r => r.url().endsWith('/api/public/ai/chat') && r.request().method() === 'POST', { timeout: 50000 })
    await input.fill(question); await input.press('Enter')
    const res = await response, body = await res.json()
    if (!res.ok()) throw new Error('Live scenario ' + (i + 1) + ': HTTP ' + res.status() + ' ' + (body.code || ''))
    verify(body.data)
    if (i < scenarios.length - 1) assert.equal(body.data.provider, 'gemini')
    results.push({ scenario: i + 1, question, passed: true, milliseconds: Date.now() - start, provider: body.data.provider })
  }
  await expect(page.getByRole('textbox', { name: 'Họ và tên', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Xác nhận gửi yêu cầu', exact: true })).toBeDisabled()
  await page.screenshot({ path: new URL('../../work/ai-chat-gemini/live-desktop.png', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1') })
  await fs.writeFile(new URL('../../work/ai-chat-gemini/live-verification.json', import.meta.url), JSON.stringify({ liveGemini: true, contactRecordsWritten: 0, results }, null, 2))
  console.log(JSON.stringify(results))
} finally { await browser.close() }
