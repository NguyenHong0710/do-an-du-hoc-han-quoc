import assert from 'node:assert/strict'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

const server = await createServer({ configFile: false, plugins: [react()],
  define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api') },
  server: { host: '127.0.0.1', port: 0, hmr: false } })
await server.listen()
const base = `http://127.0.0.1:${server.httpServer.address().port}`
const browser = await chromium.launch({ headless: true, channel: 'msedge' })
const accounts = new Map([
  ['admin-1', { id: 1, role: 'ADMIN' }], ['admin-1b', { id: 1, role: 'ADMIN' }], ['admin-2', { id: 2, role: 'ADMIN' }],
  ['staff-1', { id: 3, role: 'STAFF' }], ['student-1', { id: 4, role: 'STUDENT' }],
])
const revoked = new Set()
const invalid = new Set()
let releaseLate
const lateStarted = []

async function harness() {
  const context = await browser.newContext()
  const calls = []
  await context.route(new RegExp(`^${base.replaceAll('.', '\\.')}/api/`), async route => {
    const request = route.request(), path = new URL(request.url()).pathname
    const token = (request.headers().authorization || '').replace(/^Bearer /, '')
    calls.push({ path, token, method: request.method() })
    const account = accounts.get(token)
    const send = (status, data) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) })
    if (path === '/api/me') {
      if (!account || revoked.has(token) || invalid.has(token)) return send(401, { success: false })
      return send(200, { success: true, data: { nguoi_dung: { ...account, email: `${token}@example.invalid`, trang_thai: 'HOAT_DONG' } } })
    }
    if (path === '/api/login') {
      const selected = [...accounts.keys()].find(value => request.postDataJSON()?.email === value + '@example.invalid')
      if (!selected) return send(401, { success: false })
      return send(200, { success: true, data: { token: selected, nguoi_dung: { ...accounts.get(selected), email: selected + '@example.invalid', trang_thai: 'HOAT_DONG' } } })
    }
    if (path === '/api/logout') {
      revoked.add(token)
      return send(200, { success: true, data: null })
    }
    if (path === '/api/forbidden') return send(403, { success: false })
    if (path === '/api/late') {
      lateStarted.splice(0).forEach(resolve => resolve())
      await new Promise(resolve => { releaseLate = resolve })
      return send(401, { success: false })
    }
    return send(200, { success: true, data: { items: [], tong_quan: { ho_so: 0, cho_duyet: 0, giay_to: 0, bo_sung: 0 }, pagination: { total: 0, last_page: 1, current_page: 1 } } })
  })
  return { context, calls }
}

async function seed(context, token, path) {
  const page = await context.newPage()
  await page.goto(base + '/dang-nhap')
  await page.evaluate(value => sessionStorage.setItem('hp_token', value), token)
  await page.goto(base + path)
  await page.locator('.hp-logout-button').first().waitFor({ timeout: 10000 })
  return page
}

const token = page => page.evaluate(() => sessionStorage.getItem('hp_token'))
async function restored(page, expectedToken, path) {
  await page.waitForFunction(({ expectedToken, path }) => sessionStorage.getItem('hp_token') === expectedToken && location.pathname === path,
    { expectedToken, path }, { timeout: 10000 })
  assert.equal(await token(page), expectedToken)
}
async function anonymous(page) {
  await page.waitForURL(/\/dang-nhap$/, { timeout: 10000 })
  assert.equal(await token(page), null)
}

try {
  const { context, calls } = await harness()
  const admin = await seed(context, 'admin-1', '/admin')
  const [ctrl] = await Promise.all([context.waitForEvent('page'), admin.locator('a[href="/admin/ho-so"]').first().click({ modifiers: ['Control'] })])
  await restored(ctrl, 'admin-1', '/admin/ho-so')
  const [blank] = await Promise.all([context.waitForEvent('page'), admin.evaluate(url => {
    const a = document.createElement('a'); a.href = url; a.target = '_blank'; a.rel = 'noopener noreferrer'
    document.body.append(a); a.click(); a.remove()
  }, base + '/admin')])
  await restored(blank, 'admin-1', '/admin')
  const direct = await context.newPage(); await direct.goto(base + '/admin')
  await restored(direct, 'admin-1', '/admin')
  await direct.reload(); await restored(direct, 'admin-1', '/admin')
  assert.equal(await token(admin), 'admin-1')
  assert(calls.filter(call => call.path === '/api/me' && call.token === 'admin-1').length >= 4)

  const staff = await seed(context, 'staff-1', '/route-audit')
  const student = await seed(context, 'student-1', '/route-audit')
  for (const [roleToken, path] of [['staff-1', '/staff'], ['student-1', '/hoc-sinh']]) {
    const page = await context.newPage(); await page.goto(base + path); await restored(page, roleToken, path)
  }
  assert.equal(await token(admin), 'admin-1')
  assert.equal(await token(staff), 'staff-1')
  assert.equal(await token(student), 'student-1')
  const publicTab = await context.newPage(); await publicTab.goto(base + '/')
  await publicTab.waitForTimeout(550)
  assert.equal(await token(publicTab), null, 'public URL must not guess among roles')

  const secondAdmin = await context.newPage(); await secondAdmin.goto(base + '/dang-nhap')
  assert.equal(await token(secondAdmin), null, 'login page must stay available for another account')
  await secondAdmin.locator('#email').fill('admin-2@example.invalid')
  await secondAdmin.locator('#password').fill('Test12345')
  await secondAdmin.locator('button[type=submit]').click()
  await restored(secondAdmin, 'admin-2', '/admin')
  assert.match(await admin.locator('.admin-account-copy').innerText(), /admin-1@example.invalid/)
  assert.match(await secondAdmin.locator('.admin-account-copy').innerText(), /admin-2@example.invalid/)
  await secondAdmin.evaluate(() => {
    const send = BroadcastChannel.prototype.postMessage
    BroadcastChannel.prototype.postMessage = function (message) {
      if (message?.kind === 'candidate') setTimeout(() => send.call(this, message), 800)
      else send.call(this, message)
    }
  })
  const ambiguous = await context.newPage(); await ambiguous.goto(base + '/admin'); await anonymous(ambiguous)
  assert.equal(await token(admin), 'admin-1')
  assert.equal(await token(secondAdmin), 'admin-2')
  await admin.locator('.hp-logout-button').first().click()
  await anonymous(admin)
  for (const shared of [ctrl, blank, direct]) await anonymous(shared)
  assert.equal(await token(secondAdmin), 'admin-2', 'logout of another JWT must not clear this tab')
  assert.equal(await token(staff), 'staff-1')
  assert.equal(await token(student), 'student-1')
  await admin.reload(); assert.equal(await token(admin), null, 'explicitly logged-out tab must not recover')
  await context.close()
  console.log('PASS tab opening, reload, role/account isolation, ambiguity and token-scoped logout')

  for (const [sourceToken, sourcePath] of [['student-1', '/hoc-sinh'], ['staff-1', '/staff']]) {
    revoked.delete('admin-1')
    const h = await harness(), source = await seed(h.context, sourceToken, sourcePath)
    const sourceTabId = await source.evaluate(() => sessionStorage.getItem('hp:auth-tab-id'))
    assert(sourceTabId, 'source tab must own a live tab identity')
    const [loginTab] = await Promise.all([h.context.waitForEvent('page'), source.evaluate(url => {
      const a = document.createElement('a'); a.href = url; a.target = '_blank'
      document.body.append(a); a.click(); a.remove()
    }, base + '/dang-nhap')])
    await loginTab.locator('#email').waitFor({ timeout: 10000 })
    assert.equal(await token(loginTab), null, 'new login tab must discard copied JWT')
    assert.notEqual(await loginTab.evaluate(() => sessionStorage.getItem('hp:auth-tab-id')), sourceTabId)
    assert.equal(await token(source), sourceToken, 'source tab must retain its JWT')
    const duplicate = await h.context.newPage()
    await duplicate.addInitScript(({ inheritedToken, inheritedId }) => {
      sessionStorage.setItem('hp_token', inheritedToken)
      sessionStorage.setItem('hp:auth-tab-id', inheritedId)
    }, { inheritedToken: sourceToken, inheritedId: sourceTabId })
    await duplicate.goto(base + '/dang-nhap')
    await duplicate.locator('#email').waitFor({ timeout: 10000 })
    assert.equal(await token(duplicate), null, 'duplicated tab must discard inherited JWT without opener')
    await loginTab.locator('#email').fill('admin-1@example.invalid')
    await loginTab.locator('#password').fill('Test12345')
    await loginTab.locator('button[type=submit]').click()
    await restored(loginTab, 'admin-1', '/admin')
    await loginTab.reload(); await restored(loginTab, 'admin-1', '/admin')
    await source.reload(); await restored(source, sourceToken, sourcePath)
    const sourceMe = await source.evaluate(async () => {
      const api = (await import('/src/api/client.js')).default
      return (await api.get('/me')).data.data.nguoi_dung.role
    })
    assert.equal(sourceMe, accounts.get(sourceToken).role)
    const [protectedTab] = await Promise.all([h.context.waitForEvent('page'), source.evaluate(url => {
      const a = document.createElement('a'); a.href = url; a.target = '_blank'
      document.body.append(a); a.click(); a.remove()
    }, base + sourcePath)])
    await protectedTab.waitForFunction(id => sessionStorage.getItem('hp:auth-tab-id') !== id, sourceTabId)
    await restored(protectedTab, sourceToken, sourcePath)
    await loginTab.locator('.hp-logout-button').first().click(); await anonymous(loginTab)
    assert.equal(await token(source), sourceToken, 'logout of Admin must not revoke Student/Staff')
    assert.equal(await source.evaluate(async () => {
      const api = (await import('/src/api/client.js')).default
      return (await api.get('/me')).data.success
    }), true)
    await h.context.close()
  }
  revoked.delete('admin-1')
  console.log('PASS copied login tabs can sign into Admin independently of Student and Staff')

  for (const _reason of ['expired', 'locked', 'reset']) {
    const h = await harness(), source = await seed(h.context, 'admin-1', '/route-audit')
    invalid.add('admin-1')
    const page = await h.context.newPage(); await page.goto(base + '/admin'); await anonymous(page)
    assert.equal(await token(source), 'admin-1', 'a failed recovery must not clear the source tab without its own 401')
    await h.context.close(); invalid.delete('admin-1')
  }
  console.log('PASS expired/revoked/locked token recovery is rejected by /me')

  const same = await harness()
  const firstSession = await seed(same.context, 'admin-1', '/admin')
  const secondSession = await seed(same.context, 'admin-1b', '/route-audit')
  const sibling = await same.context.newPage(); await sibling.goto(base + '/admin')
  await sibling.waitForFunction(() => ['admin-1', 'admin-1b'].includes(sessionStorage.getItem('hp_token')), null, { timeout: 10000 })
  await firstSession.locator('.hp-logout-button').first().click(); await anonymous(firstSession)
  assert.equal(await token(secondSession), 'admin-1b', 'a distinct JWT of the same account must survive logout')
  await same.context.close()
  revoked.delete('admin-1')
  console.log('PASS distinct JWTs of one account remain independent')

  const h = await harness(), page = await seed(h.context, 'staff-1', '/route-audit')
  const forbidden = await page.evaluate(async () => {
    const api = (await import('/src/api/client.js')).default
    try { await api.get('/forbidden'); return 0 } catch (error) { return error.response?.status }
  })
  assert.equal(forbidden, 403)
  assert.equal(await token(page), 'staff-1')
  const lateRequest = new Promise(resolve => lateStarted.push(resolve))
  const pending = page.evaluate(async () => {
    const api = (await import('/src/api/client.js')).default
    try { await api.get('/late'); return 0 } catch (error) { return error.response?.status }
  })
  await lateRequest
  await page.evaluate(() => sessionStorage.setItem('hp_token', 'student-1'))
  releaseLate()
  assert.equal(await pending, 401)
  assert.equal(await token(page), 'student-1', 'late 401 for old JWT must not clear current JWT')
  await h.context.close()
  console.log('PASS 403 and late 401 do not clear another session')
} finally {
  await browser.close()
  await server.close()
}
