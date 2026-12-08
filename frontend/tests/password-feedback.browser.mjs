// Frontend-only regression: intercept all APIs; no accounts, email or database writes.
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

const screenshots = new URL('../../work/password-feedback-checks/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')
await mkdir(screenshots, { recursive: true })
const server = await createServer({ configFile: false, root: process.cwd(), plugins: [react()], server: { host: '127.0.0.1', port: 5188, strictPort: true } })
let browser
try {
  await server.listen()
  browser = await chromium.launch({ headless: true, channel: 'msedge' })
  const page = await browser.newPage()
  const pageErrors = []
  const submissions = []
  page.on('pageerror', error => pageErrors.push(error.message))
  await page.route(url => url.pathname.startsWith('/api/'), async route => {
    const uri = new URL(route.request().url()).pathname
    let body = { success: true, data: [] }
    if (uri === '/api/password/otp') body = { success: true, data: { resend_after: 60, expires_in: 300 } }
    if (uri === '/api/password/verify') body = { success: true, data: { reset_token: 'a'.repeat(64), expires_in: 300 } }
    if (uri === '/api/register' || uri === '/api/password/reset') submissions.push({ uri, body: route.request().postDataJSON() })
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(body) })
  })
  async function checkFields(passwordId, confirmationId, name) {
    const password = page.locator('#' + passwordId)
    const confirmation = page.locator('#' + confirmationId)
    const feedback = page.locator('.hp-password-feedback')
    const match = page.locator('.hp-password-match')
    const submit = page.locator('form button:not([type="button"])').first()
    const top = () => submit.evaluate(el => el.getBoundingClientRect().top + scrollY)
    for (const width of [1366, 390, 320]) {
      await page.setViewportSize({ width, height: 950 })
      await password.fill(''); await confirmation.fill('')
      await feedback.evaluate(el => Promise.all(el.getAnimations({ subtree: true }).map(animation => animation.finished)))
      const emptyTop = await top()
      assert.equal(await feedback.evaluate(el => el.getBoundingClientRect().height), 0)
      assert.equal(await feedback.getAttribute('aria-hidden'), 'true')
      if (width === 1366) await page.locator(name === 'register' ? '.login-panel' : '.recovery-panel').screenshot({ path: screenshots + '/' + name + '-empty.png' })
      assert.equal(await feedback.getAttribute('data-level'), 'empty')
      await password.fill('a')
      assert.equal(await feedback.getAttribute('data-level'), 'weak')
      await feedback.evaluate(el => Promise.all(el.getAnimations({ subtree: true }).map(animation => animation.finished)))
      const initialTop = await top()
      assert.ok(initialTop - emptyTop <= 70, 'Feedback should expand compactly')
      assert.ok(initialTop > emptyTop, 'Feedback should expand when typing starts')
      assert.equal(await page.locator('.hp-password-meter > span').count(), 3)
      assert.equal(await page.locator('.hp-password-meter .is-active').count(), 1)
      await password.fill('abcdefgh')
      assert.equal(await feedback.getAttribute('data-level'), 'medium')
      await password.fill('abcdefgh1')
      assert.equal(await feedback.getAttribute('data-level'), 'strong')
      assert.equal(await page.locator('.hp-password-rules li.is-met').count(), 3)
      assert.equal(await page.locator('.hp-password-meter .is-active').count(), 3)
      assert.equal(await page.locator('.hp-password-warning').count(), 0)
      assert.doesNotMatch(await feedback.innerText(), /byte|NUL/)
      if (width >= 992) {
        const rows = await page.locator('.hp-password-rules li').evaluateAll(elements => elements.map(el => el.getBoundingClientRect().top))
        assert.equal(new Set(rows).size, 1, 'Desktop conditions must share one row')
      }
      await confirmation.fill('different1')
      assert.equal(await match.innerText(), 'Mật khẩu chưa khớp')
      await confirmation.fill('abcdefgh1')
      assert.equal(await match.innerText(), 'Mật khẩu khớp')
      await password.fill('changed12')
      assert.equal(await match.innerText(), 'Mật khẩu chưa khớp')
      await password.fill('abcdefgh1')
      const toggle = page.locator('.hp-password-toggle').first()
      await toggle.click()
      assert.equal(await password.getAttribute('type'), 'text')
      assert.equal(await confirmation.getAttribute('type'), 'text')
      await toggle.click()
      assert.equal(await password.getAttribute('type'), 'password')
      assert.equal(await confirmation.getAttribute('type'), 'password')
      assert.ok(Math.abs(await top() - initialTop) < 1, 'Typing must not shift submit button')
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true)
      const alignment = await toggle.evaluate(el => {
        const button = el.getBoundingClientRect(); const input = el.previousElementSibling.getBoundingClientRect()
        return Math.abs(button.y + button.height / 2 - input.y - input.height / 2)
      })
      assert.ok(alignment < 1)
      await page.locator('.hp-password-input').first().scrollIntoViewIfNeeded()
      await page.locator(name === 'register' ? '.login-panel' : '.recovery-panel').screenshot({ path: screenshots + '/' + name + '-' + width + '.png' })
    }
    // Unicode rules and UTF-8 byte boundary match the existing Laravel validation.
    await password.fill('é'.repeat(35) + 'a1')
    assert.equal(await feedback.getAttribute('data-level'), 'strong')
    await password.fill('é'.repeat(36) + '1')
    assert.match(await page.locator('.hp-password-warning').innerText(), /quá dài/)
    assert.notEqual(await feedback.getAttribute('data-level'), 'strong')
    await password.fill('ábcdefg١')
    assert.equal(await feedback.getAttribute('data-level'), 'strong')
    await password.fill('a😀😀😀1')
    assert.equal(await page.locator('.hp-password-rules li').first().getAttribute('class'), null)
    await password.fill('abcde\0f1')
    assert.notEqual(await feedback.getAttribute('data-level'), 'strong')
    assert.match(await page.locator('.hp-password-warning').innerText(), /ký tự không hợp lệ/)
    await page.emulateMedia({ reducedMotion: 'reduce' })
    assert.equal(await page.locator('.hp-password-meter i').first().evaluate(el => getComputedStyle(el).transitionDuration), '0s')
    await page.emulateMedia({ reducedMotion: 'no-preference' })
    assert.equal(await page.locator('.hp-password-meter i').first().evaluate(el => getComputedStyle(el).transitionDuration), '0.24s, 0.24s')
    await password.fill('ValidPass123'); await confirmation.fill('Mismatch123')
    return { password, confirmation, submit }
  }
  await page.goto('http://127.0.0.1:5188/dang-ky')
  const register = await checkFields('register-password', 'register-password_confirmation', 'register')
  await page.locator('#register-ho_ten').fill('UI Test')
  await page.locator('#register-email').fill('ui@example.invalid')
  await register.submit.click()
  assert.equal(submissions.length, 0)
  await register.confirmation.fill('ValidPass123')
  await register.submit.click()
  await page.waitForURL('**/dang-nhap')
  assert.equal(submissions.length, 1)
  assert.equal(submissions[0].body.password, 'ValidPass123')
  await page.getByRole('link', { name: 'Quên mật khẩu?' }).click()
  await page.locator('#recovery-email').fill('ui@example.invalid')
  await page.getByRole('button', { name: 'Gửi mã OTP', exact: true }).click()
  await page.locator('#recovery-otp').fill('123456')
  await page.getByRole('button', { name: 'Xác minh OTP', exact: true }).click()
  const reset = await checkFields('new-password', 'confirm-password', 'reset')
  await reset.submit.click()
  assert.equal(submissions.length, 1)
  await reset.confirmation.fill('ValidPass123')
  await reset.submit.click()
  await page.waitForURL('**/dang-nhap')
  assert.equal(submissions.length, 2)
  assert.equal(submissions[1].body.password_confirmation, 'ValidPass123')
  assert.equal(submissions[1].body.reset_token, 'a'.repeat(64))
  assert.deepEqual(pageErrors, [])
  console.log(JSON.stringify({ result: 'PASS', checks: ['both pages at 1366/390/320px', 'collapsed when empty, compact animated reveal, three segments, inline conditions', 'Unicode and 72-byte boundary', 'matching and editing original', 'show/hide', 'no layout shift or overflow', 'icon alignment', 'reduced motion', 'mismatch blocks submit', 'mock submissions and redirects', 'no browser errors'], screenshots }, null, 2))
} finally { await browser?.close(); await server.close() }
