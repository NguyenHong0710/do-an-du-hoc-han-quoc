import { test } from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect as baseExpect } from 'playwright/test'
const expect = baseExpect.configure({ timeout: 12000 })
const origin = 'http://127.0.0.1:5173'
const output = new URL('../../work/ai-chat-gemini/', import.meta.url)

test('Chat UI: nối API, ngữ cảnh, lỗi, tư vấn có đồng ý và responsive (provider fixture)', { timeout: 120000 }, async t => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true })
  t.after(() => browser.close())
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } })
  const requests = [], errors = [], chats = [], contacts = []
  let simulateFailure = false
  await context.route('**/*', async route => {
    const r = route.request(), url = new URL(r.url())
    requests.push({ method: r.method(), url: r.url() })
    if (url.origin !== origin) return route.abort()
    if (url.pathname === '/api/public/ai/status') return route.fulfill({ json: { success: true, data: { configured: true } } })
    if (url.pathname === '/api/public/ai/chat') {
      chats.push(r.postDataJSON())
      await new Promise(resolve => setTimeout(resolve, 600))
      if (simulateFailure) return route.fulfill({ status: 503, json: { message: 'Gemini tạm thời chưa phản hồi.' } })
      const school = { school_id: 5, program_ids: [9], title: 'ĐẠI HỌC NGOẠI NGỮ BUSAN', url: '/truong-hoc/5', text: 'Busan · D4-1\nHọc phí tham khảo: 4,000,000 KRW/năm.', status: 'reference', reason: 'Chưa xác minh đầy đủ.' }
      return route.fulfill({ json: { success: true, data: {
        text: 'Dạ, với GPA 7.0/10, bạn có thể cân nhắc trường sau nhé.', cards: [school], note: 'Thông tin mang tính tham khảo, điều kiện cụ thể có thể thay đổi theo kỳ tuyển sinh.',
        question: 'Bạn dự kiến dành bao nhiêu cho học phí mỗi năm ạ?', criteria: { gpa: 7, scale: 10, region: 'Busan', system: 'D4-1' },
        context: 'fixture-context-' + chats.length, offer_handoff: true, show_handoff: false,
        provider: 'gemini', elapsed_ms: 600,
      } } })
    }
    if (url.pathname === '/api/public/ai/consultations') {
      contacts.push(r.postDataJSON())
      return route.fulfill({ status: 201, json: { success: true, message: 'HP đã tiếp nhận yêu cầu tư vấn.' } })
    }
    return r.method() === 'GET' ? route.continue() : route.abort()
  })
  const page = await context.newPage()
  page.on('pageerror', e => errors.push(e.message))
  await page.goto(origin)
  const launcher = page.getByRole('button', { name: 'Mở Trợ lý AI Du học HP', exact: true })
  await launcher.click()
  const dialog = page.getByRole('dialog', { name: 'Trợ lý AI Du học HP', exact: true })
  const input = page.getByRole('textbox', { name: 'Câu hỏi của bạn', exact: true })
  await page.getByRole('button', { name: 'Em GPA 7.0 có trường nào phù hợp?', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Gửi câu hỏi', exact: true })).toBeDisabled()
  await expect(page.locator('.hp-ai-status--replying')).toBeVisible()
  await expect(page.locator('.hp-ai-result')).toHaveCount(1)
  await expect(page.locator('.hp-ai-result-status')).toHaveCount(0)
  await expect(page.getByText('Chưa xác minh đầy đủ.', { exact: true })).toHaveCount(0)
  await expect(page.locator('.hp-ai-reference-note')).toHaveCount(1)
  await input.fill('Em muốn học ở Busan.')
  await input.press('Enter')
  await expect(page.locator('.hp-ai-result')).toHaveCount(2)
  assert.equal(chats[1].context, 'fixture-context-1')
  assert.equal(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }).includes('fixture-context')), false)
  await page.getByRole('button', { name: 'Thu nhỏ chat', exact: true }).click()
  await launcher.click()
  await expect(page.locator('.hp-ai-message--user')).toHaveCount(2)
  simulateFailure = true
  await input.fill('Kiểm tra lỗi kết nối')
  await input.press('Enter')
  await expect(page.getByRole('alert')).toContainText('Gemini tạm thời')
  simulateFailure = false
  await page.getByRole('button', { name: 'Thử lại', exact: true }).click()
  await expect(page.getByRole('alert')).toHaveCount(0)
  await expect(page.locator('.hp-ai-result')).toHaveCount(3)
  await expect(page.locator('.hp-ai-message--user')).toHaveCount(3)
  await page.getByRole('button', { name: 'Kết nối nhân viên HP', exact: true }).click()
  await expect.poll(() => page.evaluate(() => {
    const input = document.querySelector('[name="hp-contact-name"]').getBoundingClientRect()
    const area = document.querySelector('.hp-ai-conversation').getBoundingClientRect()
    return input.top >= area.top && input.bottom <= area.bottom
  })).toBe(true)
  await expect(page.getByRole('button', { name: 'Xác nhận gửi yêu cầu', exact: true })).toBeDisabled()
  await page.getByRole('textbox', { name: 'Họ và tên', exact: true }).fill('Học Viên Kiểm Thử')
  await page.getByRole('textbox', { name: 'Số điện thoại', exact: true }).fill('0900000000')
  await page.getByRole('textbox', { name: 'Nội dung cần tư vấn', exact: true }).fill('Tư vấn chương trình D4-1 tại Busan.')
  assert.equal(contacts.length, 0)
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Xác nhận gửi yêu cầu', exact: true }).click()
  await expect(page.locator('.hp-ai-contact-success')).toContainText('đã tiếp nhận')
  assert.equal(contacts.length, 1)
  assert.equal(contacts[0].consent, true)
  assert.equal(JSON.stringify(chats).includes('0900000000'), false)
  assert.equal(JSON.stringify(chats).includes('Học Viên Kiểm Thử'), false)
  const responsive = []
  await fs.mkdir(output, { recursive: true })
  for (const [width, height] of [[1440,1000],[768,1024],[390,844],[320,568],[844,390],[390,400]]) {
    await page.setViewportSize({ width, height })
    await expect.poll(() => page.evaluate(() => {
      const r = document.querySelector('.hp-ai-panel').getBoundingClientRect()
      return r.left >= 0 && r.top >= 0 && r.right <= innerWidth + 1 && r.bottom <= innerHeight + 1
    })).toBe(true)
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false)
    await page.screenshot({ path: fileURLToPath(new URL('chat-' + width + 'x' + height + '.png', output)) })
    responsive.push({ width, height, passed: true })
  }
  await page.getByRole('button', { name: 'Đóng và xóa nội dung chat', exact: true }).click()
  await launcher.click()
  await expect(page.locator('.hp-ai-message--user')).toHaveCount(0)
  await input.fill('<img src=x onerror=alert(1)>')
  await input.press('Enter')
  await expect(page.locator('.hp-ai-result')).toHaveCount(1)
  assert.equal(chats.at(-1).context, null)
  await expect(page.locator('.hp-ai-message--user img')).toHaveCount(0)
  await page.reload(); await launcher.click()
  await expect(page.locator('.hp-ai-message--user')).toHaveCount(0)
  await page.goto(origin + '/truong-hoc?schools=6')
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(page.locator('.school-compare-bar')).toBeVisible()
  await expect(launcher).toBeVisible()
  await expect.poll(() => page.evaluate(() => document.querySelector('.hp-ai-launcher').getBoundingClientRect().bottom <= document.querySelector('.school-compare-bar').getBoundingClientRect().top)).toBe(true)
  for (const path of ['/dang-nhap','/admin','/staff','/hoc-sinh']) {
    await page.goto(origin + path)
    await expect(page.locator('.hp-ai-widget')).toHaveCount(0)
  }
  assert.deepEqual(errors, [])
  assert.equal(requests.some(r => /googleapis|ollama|11434/.test(r.url)), false)
  await fs.writeFile(new URL('browser-verification.json', output), JSON.stringify({
    mode: 'isolated provider fixture; not a live Gemini success claim',
    responsive, errors, contextPreserved: true, consentRequired: true, piiSeparate: true,
    retryWorks: true, noBrowserProviderCalls: true, minimizePreserves: true, closeClears: true,
  }, null, 2))
})

test('Actual local API: handoff works without Gemini; no unconsented writes and no public PII listing', async () => {
  const call = async (path, body) => fetch(origin + '/api' + path, {
    method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    ...(body ? { body: JSON.stringify(body) } : {}),
  })
  const r = await call('/public/ai/chat', { message: 'Em muốn gặp nhân viên tư vấn.' })
  assert.equal(r.status, 200)
  const answer = await r.json()
  assert.equal(answer.data.show_handoff, true)
  assert.equal(answer.data.provider, 'hp')
  assert.equal((await call('/public/ai/consultations', { consent: false })).status, 422)
  assert.equal((await call('/hp-ai/consultations')).status, 401)
})
