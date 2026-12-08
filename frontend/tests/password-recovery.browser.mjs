// Run manually: node tests/password-recovery.browser.mjs
// No live backend, email or user browser profile is used.
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdtemp, mkdir } from 'node:fs/promises'
import os from 'node:os'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

const frontend = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const root = await mkdtemp(path.join(os.tmpdir(), 'hp-test-storage-browser-'))
const backend = path.resolve(frontend, '../backend')
const bridge = path.join(backend, 'tests/Support/password-recovery-http.php')
function api(input) {
  return new Promise((resolve, reject) => {
    const process = spawn('php', [bridge], { cwd: backend, windowsHide: true, stdio: ['pipe', 'pipe', 'pipe'] })
    let output = ''; let stderr = ''
    process.stdout.on('data', chunk => { output += chunk })
    process.stderr.on('data', chunk => { stderr += chunk })
    process.on('error', reject)
    process.on('close', code => {
      if (code !== 0) return reject(new Error('Isolated backend failed with code ' + code + ': ' + stderr))
      try { resolve(JSON.parse(output)) } catch { reject(new Error('Invalid response from isolated backend')) }
    })
    process.stdin.end(JSON.stringify({ root, ...input }))
  })
}
assert.equal((await api({ mode: 'init' })).ready, true)
const old = await api({ path: '/api/login', payload: { email: 'browser@example.invalid', password: 'OldBrowser@123' } })
assert.equal(old.status, 200)
const server = await createServer({
  configFile: false, root: frontend, cacheDir: path.join(root, 'vite'),
  plugins: [react()], server: { host: '127.0.0.1', port: 5187, strictPort: true },
})
let browser
try {
  await server.listen()
  browser = await chromium.launch({ headless: true, channel: 'msedge' })
  const page = await browser.newPage({ viewport: { width: 1366, height: 950 } })
  let otp = ''; let resets = 0; const pageErrors = []
  page.on('pageerror', error => pageErrors.push(error.message))
  await page.route(url => url.pathname.startsWith('/api/'), async route => {
    const request = route.request()
    const uri = new URL(request.url()).pathname
    if (! ['/api/password/otp', '/api/password/verify', '/api/password/reset', '/api/login', '/api/me'].includes(uri)) {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: [] }) })
    }
    if (uri === '/api/password/reset') resets++
    const result = await api({ path: uri, method: request.method(), payload: request.postDataJSON() || [] })
    if (result.test_otp) otp = result.test_otp
    await route.fulfill({ status: result.status, headers: result.headers, body: JSON.stringify(result.body) })
  })
  await page.goto('http://127.0.0.1:5187/dang-nhap')
  await page.getByRole('link', { name: 'Quên mật khẩu?' }).click()
  await page.locator('#recovery-email').fill('browser@example.invalid')
  await mkdir(path.join(root, 'screenshots'))
  await page.screenshot({ path: path.join(root, 'screenshots/desktop-email.png'), fullPage: true })
  await page.getByRole('button', { name: 'Gửi mã OTP', exact: true }).click()
  await page.locator('#recovery-otp').waitFor()
  assert.ok(otp)
  assert.equal(await page.getByRole('button', { name: /Gửi lại sau/ }).isDisabled(), true)
  await page.locator('#recovery-otp').fill(otp === '000000' ? '111111' : '000000')
  await page.getByRole('button', { name: 'Xác minh OTP', exact: true }).click()
  await page.getByRole('alert').waitFor()
  assert.match(await page.getByRole('alert').innerText(), /OTP không hợp lệ/)
  await page.locator('#recovery-otp').fill(otp)
  await page.getByRole('button', { name: 'Xác minh OTP', exact: true }).click()
  await page.locator('#new-password').waitFor()
  const storage = await page.evaluate(() => ({ local: { ...localStorage }, session: { ...sessionStorage }, search: location.search }))
  assert.deepEqual(storage, { local: {}, session: {}, search: '' })
  await page.locator('#new-password').fill('NewBrowser@123')
  await page.locator('#confirm-password').fill('Mismatch@123')
  await page.getByRole('button', { name: 'Đặt lại mật khẩu', exact: true }).click()
  assert.match(await page.getByRole('alert').innerText(), /không khớp/)
  assert.equal(resets, 0)
  await page.getByRole('button', { name: 'Hiện mật khẩu mới', exact: true }).click()
  assert.equal(await page.locator('#new-password').getAttribute('type'), 'text')
  await page.getByRole('button', { name: 'Ẩn mật khẩu mới', exact: true }).click()
  assert.equal(await page.locator('#new-password').getAttribute('type'), 'password')
  await page.locator('#confirm-password').fill('NewBrowser@123')
  await page.setViewportSize({ width: 390, height: 844 })
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true)
  await page.screenshot({ path: path.join(root, 'screenshots/mobile-password.png'), fullPage: true })
  await page.getByRole('button', { name: 'Đặt lại mật khẩu', exact: true }).click()
  await page.waitForURL('**/dang-nhap')
  await page.getByRole('status').filter({ hasText: 'Đặt lại mật khẩu thành công' }).waitFor()
  assert.equal((await api({ path: '/api/me', method: 'GET', bearer: old.body.data.token })).status, 401)
  assert.equal((await api({ path: '/api/login', payload: { email: 'browser@example.invalid', password: 'OldBrowser@123' } })).status, 401)
  assert.equal((await api({ path: '/api/login', payload: { email: 'browser@example.invalid', password: 'NewBrowser@123' } })).status, 200)
  await page.getByRole('link', { name: 'Quên mật khẩu?' }).click()
  await page.locator('#recovery-email').fill('unknown@example.invalid')
  await page.getByRole('button', { name: 'Gửi mã OTP', exact: true }).click()
  await page.locator('#recovery-otp').waitFor()
  assert.match(await page.getByRole('status').innerText(), /Nếu tài khoản đủ điều kiện/)
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true)
  await page.screenshot({ path: path.join(root, 'screenshots/mobile-otp.png'), fullPage: true })
  assert.deepEqual(pageErrors, [])
  console.log(JSON.stringify({ result: 'PASS', checks: ['desktop/mobile', 'OTP invalid/valid', 'cooldown', 'password mismatch', 'show/hide password', 'no token in browser storage or URL', 'redirect', 'old JWT revoked', 'old password rejected', 'new password accepted', 'unknown email generic response'], screenshots: path.join(root, 'screenshots') }, null, 2))
} finally {
  if (browser) await browser.close()
  await server.close()
}
