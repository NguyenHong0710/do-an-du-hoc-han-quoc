import { spawn, execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { publicUrl, upstream } from './hp-tunnel-guard.mjs'

const run = promisify(execFile)
const delay = ms => new Promise(resolve => setTimeout(resolve, ms))
let owned
let stopping = false
function send(message) { if (process.connected) process.send(message) }

async function stop(code = 0) {
  if (stopping) return
  stopping = true
  if (owned && owned.pid && owned.exitCode === null && owned.signalCode === null) {
    await new Promise(resolve => {
      owned.once('exit', resolve)
      owned.kill() // Only our child; never stop existing processes by name.
    })
  }
  process.exit(code)
}
// Detached guardian survives closing PowerShell; IPC closure reaps its ngrok.
process.on('disconnect', () => { void stop() })
process.on('message', message => { if (message.type === 'stop') void stop() })
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP', 'SIGBREAK']) process.on(signal, () => { void stop() })

async function tunnels() {
  try {
    const response = await fetch('http://127.0.0.1:4040/api/tunnels', { signal: AbortSignal.timeout(1000) })
    if (!response.ok) throw new Error('Agent API unavailable')
    const data = await response.json()
    if (!Array.isArray(data.tunnels)) throw new Error('Unexpected agent API')
    return data.tunnels
  } catch { return null }
}
function matches(tunnel) {
  try {
    const address = new URL(tunnel.config.addr.includes('://') ? tunnel.config.addr : `http://${tunnel.config.addr}`)
    return tunnel.public_url === publicUrl && address.protocol === 'http:'
      && ['127.0.0.1', 'localhost'].includes(address.hostname) && address.port === '5173'
      && address.pathname === '/'
  } catch { return false }
}

try {
  const existing = await tunnels()
  if (stopping) process.exit(0)
  if (existing?.some(matches)) {
    send({ type: 'ready', reused: true, url: publicUrl })
  } else {
    const { stdout } = await run('powershell.exe', ['-NoProfile', '-NonInteractive', '-Command',
      "@(Get-Process -Name ngrok -ErrorAction SilentlyContinue).Count"], { windowsHide: true })
    if (stopping) process.exit(0)
    if (existing !== null || Number(stdout.trim()) > 0) {
      throw new Error('An ngrok agent already exists but its domain/upstream could not be verified. It was left untouched; check its tunnel before retrying.')
    }
    owned = spawn('ngrok.exe', ['http', upstream, '--url', publicUrl, '--inspect=false', '--log=false'], {
      windowsHide: true, detached: true, stdio: 'ignore',
    })
    let spawnError
    owned.on('error', error => { spawnError = error })
    owned.on('exit', () => {
      if (!stopping) {
        send({ type: 'error', message: 'ngrok stopped. Check ngrok connectivity/account; existing credentials were not changed.' })
        void stop(1)
      }
    })
    let ready = false
    for (let attempt = 0; attempt < 30 && !stopping; attempt++) {
      if (spawnError) throw new Error(`Cannot start ngrok (${spawnError.code}). Ensure ngrok.exe is on PATH.`)
      if ((await tunnels())?.some(matches)) { ready = true; break }
      await delay(500)
    }
    if (stopping) process.exit(0)
    if (!ready) throw new Error('ngrok did not expose the expected domain on 5173 within 45 seconds.')
    send({ type: 'ready', reused: false, url: publicUrl })
  }
} catch (error) {
  send({ type: 'error', message: error.message })
  await stop(1)
}
