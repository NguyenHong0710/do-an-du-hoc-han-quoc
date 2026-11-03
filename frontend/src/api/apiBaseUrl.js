export function resolveApiBaseUrl(value, pageProtocol = globalThis.location?.protocol || 'http:') {
  const base = (value || '/api').trim().replace(/\/+$/, '')
  if (/^\/(?!\/)[A-Za-z0-9/_-]+$/.test(base)) return base
  let url
  try { url = new URL(base) } catch { throw new Error('Địa chỉ API không hợp lệ.') }
  const local = ['127.0.0.1', 'localhost', '[::1]'].includes(url.hostname)
  if (url.username || url.password || url.search || url.hash || base.includes('\\')
    || (url.protocol !== 'https:' && !(pageProtocol === 'http:' && url.protocol === 'http:' && local))) {
    throw new Error('API phải dùng HTTPS; HTTP chỉ dành cho phát triển trên máy local.')
  }
  return url.href.replace(/\/+$/, '')
}
