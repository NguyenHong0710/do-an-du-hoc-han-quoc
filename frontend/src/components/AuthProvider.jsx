import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../api/client.js'
import { AUTH_EXPIRED, clearToken, dashboardPath, getToken, saveToken } from '../api/session.js'
import { AuthContext } from './AuthContext.js'

function safeUser(user) {
  if (!user?.id || typeof user.email !== 'string' || !dashboardPath(user.role)) return null
  return { id: user.id, email: user.email, role: user.role, trang_thai: user.trang_thai }
}

export default function AuthProvider({ children }) {
  const navigate = useNavigate()
  const [user, setUser] = useState(null)
  const [status, setStatus] = useState(() => getToken() ? 'loading' : 'anonymous')

  useEffect(() => {
    let active = true
    const controller = new AbortController()
    const expire = () => {
      setUser(null)
      setStatus('anonymous')
      navigate('/dang-nhap', { replace: true })
    }
    window.addEventListener(AUTH_EXPIRED, expire)
    const token = getToken()

    if (token) {
      api.get('/me', { signal: controller.signal }).then(({ data }) => {
        if (!active || getToken() !== token) return
        const currentUser = safeUser(data.data?.nguoi_dung)
        if (!data.success || !currentUser) { clearToken(); expire(); return }
        setUser(currentUser)
        setStatus('authenticated')
      }).catch((error) => {
        if (!active || error.code === 'ERR_CANCELED') return
        if (!getToken()) expire()
        else if (getToken() === token) setStatus('error')
      })
    }
    return () => {
      active = false
      controller.abort()
      window.removeEventListener(AUTH_EXPIRED, expire)
    }
  }, [navigate])

  async function login(email, password) {
    const { data } = await api.post('/login', { email: email.trim(), password })
    const currentUser = safeUser(data.data?.nguoi_dung)
    if (!data.success || !currentUser || typeof data.data?.token !== 'string' || !data.data.token) {
      throw new Error('Phản hồi đăng nhập không hợp lệ. Vui lòng thử lại.')
    }
    try { saveToken(data.data.token) } catch {
      throw new Error('Trình duyệt đang chặn lưu phiên đăng nhập. Vui lòng cho phép lưu trữ và thử lại.')
    }
    setUser(currentUser)
    setStatus('authenticated')
    return currentUser
  }

  function clearSession() {
    clearToken()
    setUser(null)
    setStatus('anonymous')
  }

  async function logout() {
    let notice = ''
    try { await api.post('/logout') } catch (error) {
      if (error.response?.status !== 401) notice = 'Đã thoát trên trình duyệt này. Chưa thể xác nhận thu hồi phiên trên máy chủ. Vui lòng đăng nhập và đăng xuất lại khi kết nối được khôi phục.'
    } finally { clearSession() }
    return notice
  }

  return <AuthContext.Provider value={{ user, status, login, logout, clearSession }}>{children}</AuthContext.Provider>
}
