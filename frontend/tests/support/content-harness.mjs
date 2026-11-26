import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { mkdtemp, mkdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, dirname, resolve, basename } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

const root = fileURLToPath(new URL('../../', import.meta.url))
const backend = fileURLToPath(new URL('../../../backend/', import.meta.url))
export const password = 'ContentTest@123' // Only the disposable in-memory accounts.

export async function contentHarness() {
  const storage = await mkdtemp(join(tmpdir(), 'hp-content-test-'))
  await mkdir(join(storage, 'public'))
  await mkdir(join(storage, 'uploads'))
  async function cleanStorage() {
    assert.equal(dirname(resolve(storage)), resolve(tmpdir()))
    assert.ok(basename(storage).startsWith('hp-content-test-'))
    await rm(storage, { recursive: true, force: true, maxRetries: 3, retryDelay: 100 })
  }
  const php = spawn(process.env.PHP_BINARY || 'php', ['tests/Support/content-browser-api.php'], {
    cwd: backend, env: { ...process.env, APP_ENV: 'testing', CONTENT_TEST_STORAGE: storage }, windowsHide: true, stdio: ['pipe', 'pipe', 'pipe'],
  })
  const pending = []
  let stderr = ''
  php.stderr.on('data', chunk => { stderr += chunk })
  const reader = createInterface({ input: php.stdout })
  const ready = new Promise((resolve, reject) => pending.push({ resolve, reject }))
  reader.on('line', line => {
    const call = pending.shift()
    try { call?.resolve(JSON.parse(line)) } catch { call?.reject(new Error('Invalid PHP test output: ' + line)) }
  })
  function fail(error) { for (const call of pending.splice(0)) call.reject(error) }
  php.on('error', fail)
  php.on('exit', code => fail(new Error(`PHP test bridge exited (${code}): ${stderr}`)))
  function rpc(request) {
    return new Promise((resolve, reject) => {
      pending.push({ resolve, reject })
      php.stdin.write(JSON.stringify(request) + '\n')
    })
  }
  let server
  const requests = []
  try {
    assert.equal((await ready).database, 'sqlite::memory:')
    server = await createServer({
      root, configFile: false, cacheDir: root + 'node_modules/.vite-content-test',
      define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api') },
      plugins: [react(), {
        name: 'isolated-content-api',
        configureServer(vite) {
          vite.middlewares.use(async (req, res, next) => {
            if (req.url.startsWith('/__content_test_image/')) {
              try {
                const response = await rpc({ image: req.url.slice('/__content_test_image/'.length) })
                res.statusCode = response.status
                res.setHeader('Content-Type', response.mime || 'text/plain')
                res.end(Buffer.from(response.body, 'base64'))
              } catch (error) { next(error) }
              return
            }
            if (!req.url.startsWith('/api/')) return next()
            // Never proxy to a real server, even if a page requests another module.
            if (!/^\/api\/(?:login|logout|me|noi-dung\/|public\/(?:noi-dung\/|dich-vu|tin-tuc|danh-muc-tin))/.test(req.url)) {
              res.statusCode = 501; res.end('API outside content test scope'); return
            }
            try {
              const chunks = []
              for await (const chunk of req) chunks.push(chunk)
              const raw = Buffer.concat(chunks)
              const input = { method: req.method, url: req.url, body: raw.toString(), authorization: req.headers.authorization }
              if (req.headers['content-type']?.startsWith('multipart/form-data')) {
                const form = await new Request('http://content.test', { method: 'POST', headers: { 'Content-Type': req.headers['content-type'] }, body: raw }).formData()
                input.parameters = {}; input.files = {}
                for (const [key, value] of form.entries()) {
                  if (typeof value === 'string') input.parameters[key] = value
                  else {
                    if (key === 'tep_dai_dien') {
                      input.newsCover = { name: value.name, mime: value.type, data: Buffer.from(await value.arrayBuffer()).toString('base64') }
                      continue
                    }
                    if (key === 'hinh_anh') {
                      input.serviceImage = { name: value.name, mime: value.type, data: Buffer.from(await value.arrayBuffer()).toString('base64') }
                      continue
                    }
                    const match = /^tep_anh\[([a-zA-Z0-9_-]+)\]$/.exec(key)
                    assert.ok(match, 'Only supported content image fields may be uploaded')
                    input.files[match[1]] = { name: value.name, mime: value.type, data: Buffer.from(await value.arrayBuffer()).toString('base64') }
                  }
                }
                input.body = ''
              }
              const response = await rpc(input)
              requests.push({ method: req.method, url: req.url, status: response.status })
              res.statusCode = response.status
              res.setHeader('Content-Type', 'application/json')
              res.end(response.body)
            } catch (error) { next(error) }
          })
        },
      }],
      server: { host: '127.0.0.1', port: 0, hmr: false },
    })
    await server.listen()
  } catch (error) { php.kill(); await server?.close(); await cleanStorage(); throw error }
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  return {
    origin, requests,
    async api(method, path, data, token) {
      const response = await fetch(origin + '/api' + path, { method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
        body: data === undefined ? undefined : JSON.stringify(data),
      })
      return { status: response.status, data: await response.json() }
    },
    async close() {
      await server.close()
      const exited = new Promise(resolve => php.once('close', resolve))
      php.stdin.end()
      if (php.exitCode === null) await exited
      reader.close()
      await cleanStorage()
    },
  }
}

// Optional visual inspection against the same isolated database, without Playwright.
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const harness = await contentHarness()
  console.log(`Content test UI: ${harness.origin}/dang-nhap (SQLite :memory: only)`)
  for (const signal of ['SIGINT', 'SIGTERM']) process.once(signal, async () => { await harness.close(); process.exit(0) })
}
