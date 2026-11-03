import { createServer } from 'vite'
import { fork } from 'node:child_process'
import { fileURLToPath } from 'node:url'

process.chdir(fileURLToPath(new URL('..', import.meta.url)))
let server
let guardian
let stopping = false

async function stop(code = 0) {
  if (stopping) return
  stopping = true
  const guardianStopped = guardian && guardian.exitCode === null
    ? new Promise(resolve => {
      guardian.once('exit', resolve)
      if (guardian.connected) guardian.send({ type: 'stop' })
      else resolve()
    }) : Promise.resolve()
  await Promise.all([server?.close(), guardianStopped])
  process.exit(code)
}
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP', 'SIGBREAK']) {
  process.on(signal, () => { void stop() })
}

try {
  if (process.argv.length > 2) throw new Error('Use npm run dev without extra port/host flags; HP requires 127.0.0.1:5173.')
  server = await createServer()
  // Bind before ngrok: never tunnel to an unrelated process occupying this port.
  await server.listen()
  server.printUrls()
  guardian = fork(new URL('./ngrok-session.mjs', import.meta.url), [], {
    detached: true, windowsHide: true,
    stdio: ['ignore', 'inherit', 'inherit', 'ipc'],
  })
  guardian.on('message', message => {
    if (message.type === 'ready') console.log(`[HP] ngrok ${message.reused ? 'already running (will be left running)' : 'started in background'}: ${message.url}`)
    if (message.type === 'error') {
      console.error(`[HP] ${message.message}`)
      void stop(1)
    }
  })
  guardian.on('error', error => { console.error(`[HP] ${error.message}`); void stop(1) })
  guardian.on('exit', code => { if (!stopping) void stop(code || 1) })
} catch (error) {
  console.error(`[HP] ${error.message}`)
  console.error('[HP] If port 5173 is occupied by Start-HP.vbs/Apache or another Vite, stop that session yourself before retrying. No existing process was stopped.')
  await stop(1)
}
