// API giả lập để kiểm tra giao diện. Chỉ dùng RAM, không kết nối Laravel/database.
// Chạy: node tests/mock-api.mjs (cổng 8001). Mật khẩu: Demo@123456.
import { createServer } from 'node:http'
import { randomUUID } from 'node:crypto'

const tokens = new Map()
const accounts = ['ADMIN', 'STAFF', 'STUDENT'].map((role, i) => ({
  id: i + 1, email: `${role.toLowerCase()}@example.test`, role, trang_thai: 'HOAT_DONG',
}))

createServer(async (req, res) => {
  res.setHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:5174')
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
  res.setHeader('Content-Type', 'application/json; charset=utf-8')
  res.setHeader('Cache-Control', 'no-store')
  const send = (status, body) => { res.writeHead(status); res.end(JSON.stringify(body)) }
  if (req.method === 'OPTIONS') return send(204, null)
  console.log(`${req.method} ${req.url}`)
  // Chỉ có trong fixture: vô hiệu hóa token để kiểm tra phiên hết hạn.
  if (req.method === 'POST' && req.url === '/test/expire') {
    tokens.clear()
    return send(200, { success: true })
  }
  if (req.method === 'POST' && req.url === '/api/login') {
    let raw = ''
    for await (const chunk of req) raw += chunk
    let input
    try { input = JSON.parse(raw) } catch { return send(400, { success: false, message: 'JSON không hợp lệ.' }) }
    const user = accounts.find((account) => account.email === input.email)
    if (!user || input.password !== 'Demo@123456') return send(401, { success: false, message: 'Email hoặc mật khẩu không đúng.', errors: null })
    const token = randomUUID()
    tokens.set(token, user)
    return send(200, { success: true, message: 'Đăng nhập thành công.', data: { token, token_type: 'Bearer', nguoi_dung: user } })
  }
  const token = req.headers.authorization?.replace(/^Bearer /, '')
  const user = tokens.get(token)
  if (!user) return send(401, { success: false, message: 'Phiên đăng nhập không hợp lệ.' })
  if (req.method === 'GET' && req.url === '/api/me') return send(200, { success: true, message: 'Thông tin tài khoản hiện tại.', data: { nguoi_dung: user } })
  if (req.method === 'POST' && req.url === '/api/logout') {
    tokens.delete(token)
    return send(200, { success: true, message: 'Đăng xuất thành công.', data: null })
  }
  return send(404, { success: false, message: 'Không tìm thấy.' })
}).listen(8001, '127.0.0.1', () => console.log('API giả lập: http://127.0.0.1:8001 — dữ liệu chỉ ở RAM.'))
