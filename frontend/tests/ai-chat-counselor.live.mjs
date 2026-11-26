// Opt-in, two real Gemini calls through the website. No database writes.
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
const out = new URL('../../work/ai-chat-gemini/', import.meta.url)
const browser = await chromium.launch({ channel: 'msedge', headless: true })
const results = []
try {
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.goto('http://127.0.0.1:5173/')
  await page.getByRole('button', { name: 'Mở Trợ lý AI Du học HP', exact: true }).click()
  const input = page.getByRole('textbox', { name: 'Câu hỏi của bạn', exact: true })
  for (const [index, message] of ['Em GPA 7.0 thì có trường nào phù hợp?', 'Em muốn học ở Busan'].entries()) {
    const start = Date.now()
    const pending = page.waitForResponse(r => r.url().endsWith('/api/public/ai/chat') && r.request().method() === 'POST', { timeout: 50000 })
    await input.fill(message); await input.press('Enter')
    const response = await pending, body = await response.json()
    assert.equal(response.status(), 200, JSON.stringify({ code: body.code, message: body.message }))
    const r = body.data
    assert.equal(r.provider, 'gemini')
    assert.equal(r.criteria.gpa, 7)
    assert.equal(r.criteria.scale, 10)
    assert.equal(r.cards.length, index ? 2 : 3)
    assert.equal(new Set(r.cards.map(c => c.school_id)).size, r.cards.length)
    if (index) {
      assert.equal(r.criteria.region, 'Busan')
      assert.deepEqual(r.cards.map(c => c.school_id), [5,6])
    }
    assert.match(r.text, /với GPA 7.0\/10/)
    assert.match(r.question, /D4-1.*D2/)
    assert.equal(r.offer_handoff, false)
    assert.equal(r.note, 'Thông tin mang tính tham khảo, điều kiện cụ thể có thể thay đổi theo kỳ tuyển sinh.')
    const prose = [r.text, ...r.cards.map(c => c.text), r.note, r.question].join('\n')
    assert.doesNotMatch(prose, /đang lưu|chưa xác nhận|đã đối chiếu|chưa xác minh đầy đủ|khoảng trống tối đa/i)
    await expect(page.locator('.hp-ai-result')).toHaveCount(index ? 5 : 3)
    await expect(page.locator('.hp-ai-result-status')).toHaveCount(0)
    await expect(page.locator('.hp-ai-reference-note')).toHaveCount(index + 1)
    for (const card of r.cards) assert.equal(card.url, '/truong-hoc/' + card.school_id)
    results.push({ question: message, milliseconds: Date.now() - start, provider: r.provider, criteria: r.criteria, answer: prose, cards: r.cards, passed: true })
  }
  for (const [label,width,height] of [['desktop',1440,1000],['mobile',390,844]]) {
    await page.setViewportSize({ width, height })
    await expect.poll(() => page.evaluate(() => {
      const r = document.querySelector('.hp-ai-panel').getBoundingClientRect()
      return r.left >= 0 && r.right <= innerWidth + 1 && r.top >= 0 && r.bottom <= innerHeight + 1
    })).toBe(true)
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false)
    await page.locator('.hp-ai-result').nth(3).scrollIntoViewIfNeeded()
    await page.screenshot({ path: fileURLToPath(new URL('counselor-' + label + '.png', out)) })
  }
  assert.deepEqual(errors, [])
  await fs.writeFile(new URL('counselor-live.json', out), JSON.stringify({ liveGemini: true, databaseWrites: 0, results }, null, 2))
  console.log(JSON.stringify(results, null, 2))
} finally { await browser.close() }