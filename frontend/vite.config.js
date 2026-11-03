import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import { hpTunnelGuard, ngrokHost } from './scripts/hp-tunnel-guard.mjs'

// npm run dev owns Vite and its ngrok session; Laravel is started separately.
export default defineConfig({
  plugins: [hpTunnelGuard(), react()],
  server: {
    host: '127.0.0.1', port: 5173, strictPort: true,
    allowedHosts: [ngrokHost],
    proxy: {
      '/api': { target: 'http://127.0.0.1:8000', changeOrigin: false },
      '/storage': { target: 'http://127.0.0.1:8000', changeOrigin: false },
    },
  },
})
