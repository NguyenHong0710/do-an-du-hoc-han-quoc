export const ngrokHost = 'online-preface-unbridle.ngrok-free.dev'
export const publicUrl = `https://${ngrokHost}`
export const upstream = 'http://127.0.0.1:5173'

// Preserve Apache HP's webhook-only public boundary, before Vite's proxy.
export function hpTunnelGuard() {
  return {
    name: 'hp-webhook-only-tunnel',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const host = (req.headers.host || '').toLowerCase()
        const forwarded = Object.keys(req.headers).some(key => key === 'forwarded' || key.startsWith('x-forwarded-'))
        const webhook = host === ngrokHost && req.url === '/api/webhooks/sepay'
          && req.headers['x-forwarded-proto'] === 'https'
        const local = /^(127\.0\.0\.1|localhost):5173$/.test(host) && !forwarded
        for (const key of Object.keys(req.headers)) {
          if (key === 'forwarded' || key.startsWith('x-forwarded-')) delete req.headers[key]
        }
        if (!webhook && !local) {
          res.writeHead(403, { 'Content-Type': 'text/plain', 'Cache-Control': 'no-store' })
          return res.end('Forbidden')
        }
        if (webhook) {
          req.headers['x-forwarded-proto'] = 'https'
          req.headers['x-forwarded-port'] = '443'
          if (Number(req.headers['content-length']) > 65536) {
            res.writeHead(413)
            return res.end()
          }
        }
        next()
      })
    },
  }
}
