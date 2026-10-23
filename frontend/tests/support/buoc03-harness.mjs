import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import { mkdtemp, mkdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, dirname, resolve, basename } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

export async function buoc03Harness() {
  const storage = await mkdtemp(join(tmpdir(), 'hp-buoc03-test-'))
  for (const folder of ['private', 'uploads']) await mkdir(join(storage, folder))
  const root = fileURLToPath(new URL('../../', import.meta.url))
  const php = spawn(process.env.PHP_BINARY || 'C:/xampp/php/php.exe', ['tests/Support/buoc03-browser-api.php'], {
    cwd: fileURLToPath(new URL('../../../backend/', import.meta.url)),
    env: { ...process.env, APP_ENV: 'testing', BUOC03_TEST_STORAGE: storage }, windowsHide: true, stdio: ['pipe', 'pipe', 'pipe'],
  })
  const pending = [], requests = []
  let stderr = ''
  php.stderr.on('data', chunk => { stderr += chunk })
  const ready = new Promise((resolve, reject) => pending.push({ resolve, reject }))
  const reader = createInterface({ input: php.stdout })
  reader.on('line', line => {
    const call = pending.shift()
    try { call?.resolve(JSON.parse(line)) } catch { call?.reject(new Error('Invalid test bridge output: ' + line)) }
  })
  function fail(error) { for (const call of pending.splice(0)) call.reject(error) }
  php.on('error', fail)
  php.on('exit', code => fail(new Error(`Test bridge exited (${code}): ${stderr}`)))
  const rpc = request => new Promise((resolve, reject) => { pending.push({ resolve, reject }); php.stdin.write(JSON.stringify(request) + '\n') })
  let server
  async function close() {
    await server?.close()
    if (php.exitCode === null) { const exited = new Promise(resolve => php.once('close', resolve)); php.stdin.end(); await exited }
    reader.close()
    assert.equal(dirname(resolve(storage)), resolve(tmpdir()))
    assert.ok(basename(storage).startsWith('hp-buoc03-test-'))
    await rm(storage, { recursive: true, force: true, maxRetries: 3, retryDelay: 100 })
  }
  try {
    assert.equal((await ready).database, 'sqlite::memory:')
    server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-buoc03-test',
      define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api') },
      plugins: [react(), { name: 'isolated-buoc03-api', configureServer(vite) {
        vite.middlewares.use(async (req, res, next) => {
          if (!req.url.startsWith('/api/')) return next()
          // Never proxy any request to the current database/server.
          if (req.url.startsWith('/api/public/noi-dung/')) { res.setHeader('Content-Type', 'application/json'); res.end('{"success":true,"data":null}'); return }
          if (!/^\/api\/(?:login|logout|me|ho-so-du-hoc(?:\/|\?|$)|admin\/nhan-vien)/.test(req.url)) { res.statusCode = 501; res.end('Outside test scope'); return }
          try {
            const chunks = []
            for await (const chunk of req) chunks.push(chunk)
            const raw = Buffer.concat(chunks)
            const input = { method: req.method, url: req.url, body: raw.toString(), authorization: req.headers.authorization }
            if (req.headers['content-type']?.startsWith('multipart/form-data')) {
              const form = await new Request('http://test.invalid', { method: 'POST', headers: { 'Content-Type': req.headers['content-type'] }, body: raw }).formData()
              input.parameters = {}; input.files = {}; input.body = ''
              for (const [key, value] of form.entries()) {
                if (typeof value === 'string') input.parameters[key] = value
                else input.files[key] = { name: value.name, mime: value.type, data: Buffer.from(await value.arrayBuffer()).toString('base64') }
              }
            }
            const response = await rpc(input)
            requests.push({ method: req.method, url: req.url, status: response.status })
            res.statusCode = response.status; res.setHeader('Content-Type', 'application/json'); res.end(response.body)
          } catch (error) { next(error) }
        })
      } }], server: { host: '127.0.0.1', port: 0, hmr: false },
    })
    await server.listen()
  } catch (error) { await close(); throw error }
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  return { origin, requests, close,
    async api(method, path, data, token) {
      const response = await fetch(origin + '/api' + path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body: data === undefined ? undefined : JSON.stringify(data) })
      return { status: response.status, data: await response.json() }
    },
  }
}
