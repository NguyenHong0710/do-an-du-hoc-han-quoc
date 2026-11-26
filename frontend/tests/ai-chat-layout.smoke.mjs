import fs from 'node:fs/promises'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
const output = new URL('../../work/ai-chat-gemini/', import.meta.url)
const saved = JSON.parse(await fs.readFile(new URL('counselor-live.json', output), 'utf8'))
const browser = await chromium.launch({ channel: 'msedge', headless: true })
try {
  const page = await browser.newPage({ viewport: { width: 1536, height: 864 } })
  const errors = []; page.on('pageerror', e => errors.push(e.message))
  let index = 0
  await page.route('**/api/public/ai/chat', async route => {
    const r = saved.results[Math.min(index++, 1)]
    await new Promise(resolve => setTimeout(resolve, 250))
    return route.fulfill({ json: { success: true, data: {
      text: index === 1 ? 'Dạ, với GPA 7.0/10, bạn có thể cân nhắc 3 trường sau nhé.' : 'Dạ, với GPA 7.0/10 và mong muốn học ở Busan, bạn có thể cân nhắc 2 trường sau nhé.',
      cards: r.cards, criteria: r.criteria, context: 'ui-fixture', provider: 'gemini',
      note: 'Thông tin mang tính tham khảo, điều kiện cụ thể có thể thay đổi theo kỳ tuyển sinh.',
      question: 'Bạn đang muốn học hệ tiếng D4-1 hay hệ chuyên ngành D2 ạ?',
    } } })
  })
  await page.goto('http://127.0.0.1:5173/')
  await page.getByRole('button', { name: 'Mở Trợ lý AI Du học HP', exact: true }).click()
  const input = page.getByRole('textbox', { name: 'Câu hỏi của bạn', exact: true })
  const outerY = await page.evaluate(() => scrollY)
  await input.fill('Em GPA 7.0 thì có trường nào phù hợp?'); await input.press('Enter')
  await expect(page.locator('.hp-ai-result')).toHaveCount(3)
  await expect.poll(() => page.evaluate(() => {
    const area = document.querySelector('.hp-ai-conversation').getBoundingClientRect()
    const answer = document.querySelector('.hp-ai-messages > article:last-child').getBoundingClientRect()
    return answer.top >= area.top && answer.top < area.top + 40
  })).toBe(true)
  assert.equal(await page.evaluate(() => scrollY), outerY)
  await expect(page.getByText('Chào bạn, HP đây!', { exact: true })).toHaveCount(0)
  await page.locator('.hp-ai-panel').screenshot({ path: fileURLToPath(new URL('chat-redesign-desktop.png', output)) })
  await input.fill('Em muốn học ở Busan'); await input.press('Enter')
  await expect(page.locator('.hp-ai-result')).toHaveCount(5)
  for (const [width,height] of [[390,844],[320,568],[768,1024],[844,390]]) {
    await page.setViewportSize({ width, height })
    await expect.poll(() => page.evaluate(() => {
      const panel = document.querySelector('.hp-ai-panel').getBoundingClientRect()
      const area = document.querySelector('.hp-ai-conversation').getBoundingClientRect()
      return panel.top >= 0 && panel.left >= 0 && panel.bottom <= innerHeight + 1 && panel.right <= innerWidth + 1 && area.height > 90
    })).toBe(true)
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false)
    await expect(page.getByRole('button', { name: 'Kết nối nhân viên HP', exact: true })).toBeVisible()
    await page.evaluate(() => {
      const area = document.querySelector('.hp-ai-conversation')
      const last = document.querySelector('.hp-ai-messages > article:last-child')
      area.scrollTop += last.getBoundingClientRect().top - area.getBoundingClientRect().top - 12
    })
    if (width === 390) await page.screenshot({ path: fileURLToPath(new URL('chat-redesign-mobile.png', output)) })
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await expect.poll(() => input.evaluate(el => {
    const style = getComputedStyle(el)
    const singleLine = parseFloat(style.lineHeight) + parseFloat(style.paddingTop) + parseFloat(style.paddingBottom)
    return Math.abs(el.getBoundingClientRect().height - singleLine) < 1
  })).toBe(true)
  const before = await input.evaluate(el => el.getBoundingClientRect().height)
  await input.fill('Một dòng\nDòng thứ hai\nDòng thứ ba\nDòng thứ tư')
  assert.ok(await input.evaluate(el => el.getBoundingClientRect().height) > before)
  await input.fill(Array(20).fill('Nội dung dài kiểm tra chiều cao').join('\n'))
  assert.ok(await input.evaluate(el => el.getBoundingClientRect().height <= 96 && el.scrollHeight > el.clientHeight))
  await input.fill('')
  await expect.poll(() => input.evaluate(el => el.getBoundingClientRect().height)).toBe(before)
  await page.getByText('Lưu ý quyền riêng tư', { exact: true }).click()
  await expect(page.locator('.hp-ai-privacy p')).toBeVisible()
  await page.getByRole('button', { name: 'Kết nối nhân viên HP', exact: true }).click()
  await expect.poll(() => page.evaluate(() => {
    const area = document.querySelector('.hp-ai-conversation').getBoundingClientRect()
    const field = document.querySelector('[name="hp-contact-name"]').getBoundingClientRect()
    return field.top >= area.top && field.bottom <= area.bottom
  })).toBe(true)
  assert.equal(await page.evaluate(() => scrollY), outerY)
  await page.getByRole('button', { name: 'Hủy', exact: true }).click()
  assert.deepEqual(errors, [])
  await fs.writeFile(new URL('chat-redesign-verification.json', output), JSON.stringify({ provider: 'replayed saved response; no live Gemini calls', scopedUiCheck: true, desktop: true, mobile: true, tablet: true, landscape: true, latestAnswerVisible: true, pageDidNotScroll: true, autoGrowingComposer: true, privacyNoticeAccessible: true, errors }, null, 2))
  console.log('PASS: desktop, mobile, tablet, landscape; response scrolling, compact composer, privacy notice. No Gemini calls or database writes.')
} finally { await browser.close() }