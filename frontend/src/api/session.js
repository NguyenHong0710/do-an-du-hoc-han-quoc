export const TOKEN_KEY = 'hanul_token'
export const AUTH_EXPIRED = 'hanul:auth-expired'

export function getToken() {
  try { return window.sessionStorage.getItem(TOKEN_KEY) } catch { return null }
}

export function saveToken(token) {
  window.sessionStorage.setItem(TOKEN_KEY, token)
}

export function clearToken() {
  try { window.sessionStorage.removeItem(TOKEN_KEY) } catch { /* Storage bị chặn. */ }
}

export function dashboardPath(role) {
  switch (role) {
    case 'ADMIN': return '/admin'
    case 'STAFF': return '/staff'
    case 'STUDENT': return '/hoc-sinh'
    default: return null
  }
}
