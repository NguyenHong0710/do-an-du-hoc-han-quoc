import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../api/client.js'
import { AUTH_EXPIRED, clearToken, dashboardPath, getToken, saveToken } from '../api/session.js'
import { accountKey, activeAccountKeys, allowRecovery, blockRecovery, claimTabIdentity, holdAccountPresence, openSessionChannel, recoveryBlocked, roleForPath, unambiguousCandidates } from '../api/crossTabSession.js'
import { AuthContext } from './AuthContext.js'

function safeUser(user) {
  if (!user?.id || typeof user.email !== 'string' || !dashboardPath(user.role)) return null
  return { id: user.id, email: user.email, role: user.role, trang_thai: user.trang_thai }
}

function shouldRecover(pathname = window.location.pathname) {
  return !['/dang-nhap', '/dang-ky', '/quen-mat-khau'].includes(pathname) && !recoveryBlocked()
}

export default function AuthProvider({ children }) {
  const navigate = useNavigate()
  const verified = useRef(null)
  const channelRef = useRef(null)
  const pendingRequests = useRef([])
  const presence = useRef(null)
  const [user, setUser] = useState(null)
  const [status, setStatus] = useState(() => getToken() || (shouldRecover() && typeof BroadcastChannel === 'function') ? 'loading' : 'anonymous')

  function replyTo(request) {
    const current = verified.current
    if (!current || getToken() !== current.token || recoveryBlocked()) return
    if (request.role && request.role !== current.user.role) return
    channelRef.current?.postMessage({ kind: 'candidate', requestId: request.requestId,
      token: current.token, user: { id: current.user.id, role: current.user.role } })
  }

  function authenticated(currentUser, token) {
    const key = accountKey(currentUser)
    if (presence.current?.key !== key) {
      presence.current?.release()
      presence.current = { key, release: holdAccountPresence(currentUser) }
    }
    verified.current = { user: currentUser, token }
    setUser(currentUser)
    setStatus('authenticated')
    for (const request of pendingRequests.current.splice(0)) replyTo(request)
  }

  function clearSession() {
    blockRecovery()
    presence.current?.release()
    presence.current = null
    verified.current = null
    pendingRequests.current = []
    clearToken()
    setUser(null)
    setStatus('anonymous')
  }

  useEffect(() => {
    let active = true
    const controller = new AbortController()
    const channel = openSessionChannel()
    const candidates = new Map()
    const revoked = new Set()
    let recoveryTimer
    const requestId = crypto.randomUUID()
    const role = roleForPath(window.location.pathname)
    channelRef.current = channel

    const expire = () => {
      blockRecovery()
      presence.current?.release()
      presence.current = null
      verified.current = null
      pendingRequests.current = []
      setUser(null)
      setStatus('anonymous')
      navigate('/dang-nhap', { replace: true })
    }
    window.addEventListener(AUTH_EXPIRED, expire)

    if (channel) channel.onmessage = ({ data }) => {
      if (!data || typeof data !== 'object') return
      if (data.kind === 'request' && typeof data.requestId === 'string'
          && (!data.role || dashboardPath(data.role))) {
        if (verified.current) replyTo(data)
        else if (getToken()) pendingRequests.current.push(data)
      }
      if (data.kind === 'candidate' && data.requestId === requestId
          && typeof data.token === 'string' && data.token
          && data.user?.id && dashboardPath(data.user.role)) {
        candidates.set(data.token, data)
      }
      if (data.kind === 'logout' && typeof data.token === 'string') {
        revoked.add(data.token)
        if (getToken() === data.token) {
          clearSession()
          navigate('/dang-nhap', { replace: true })
        }
      }
    }

    async function recover() {
      if (!active || getToken() || recoveryBlocked()) return
      if (!shouldRecover() || roleForPath(window.location.pathname) !== role) { setStatus('anonymous'); return }
      const matches = unambiguousCandidates([...candidates.values()].filter(candidate => !revoked.has(candidate.token)), role)
      const available = await activeAccountKeys(role)
      if (available && (available.size !== 1 || !available.has(accountKey(matches[0]?.user || {})))) {
        if (active && !getToken()) setStatus('anonymous')
        return
      }
      for (const candidate of matches) {
        try {
          // A candidate is only a hint from another tab. The server is authoritative.
          const { data } = await api.get('/me', { headers: { Authorization: `Bearer ${candidate.token}` }, signal: controller.signal })
          const currentUser = safeUser(data.data?.nguoi_dung)
          if (!active || getToken() || recoveryBlocked()) return
          if (!shouldRecover() || roleForPath(window.location.pathname) !== role) { setStatus('anonymous'); return }
          const currentAccounts = await activeAccountKeys(role)
          if (currentAccounts && (currentAccounts.size !== 1 || !currentAccounts.has(accountKey(candidate.user)))) continue
          if (!unambiguousCandidates([...candidates.values()].filter(item => !revoked.has(item.token)), role).includes(candidate)
              || !data.success || currentUser?.trang_thai !== 'HOAT_DONG'
              || currentUser.role !== candidate.user.role || String(currentUser.id) !== String(candidate.user.id)
              || revoked.has(candidate.token)) continue
          saveToken(candidate.token)
          authenticated(currentUser, candidate.token)
          return
        } catch (error) {
          if (error.code === 'ERR_CANCELED') return
        }
      }
      if (active && !getToken()) setStatus('anonymous')
    }

    async function initialize() {
      const tab = await claimTabIdentity()
      if (!active) return
      if (tab.consumeClone()) {
        clearToken()
        pendingRequests.current = []
      }
      const token = getToken()
      if (token) {
        api.get('/me', { signal: controller.signal }).then(({ data }) => {
          if (!active || getToken() !== token) return
          const currentUser = safeUser(data.data?.nguoi_dung)
          if (!data.success || !currentUser) { clearToken(); expire(); return }
          authenticated(currentUser, token)
        }).catch((error) => {
          if (!active || error.code === 'ERR_CANCELED') return
          if (!getToken()) expire()
          else if (getToken() === token) setStatus('error')
        })
      } else if (channel && shouldRecover()) {
        channel.postMessage({ kind: 'request', requestId, role })
        recoveryTimer = window.setTimeout(recover, 300)
      } else if (!channel && shouldRecover()) {
        queueMicrotask(() => { if (active) setStatus('anonymous') })
      } else if (!token) {
        setStatus('anonymous')
      }
    }
    initialize()

    return () => {
      active = false
      controller.abort()
      window.clearTimeout(recoveryTimer)
      window.removeEventListener(AUTH_EXPIRED, expire)
      if (channelRef.current === channel) channelRef.current = null
      channel?.close()
      presence.current?.release()
      presence.current = null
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
    allowRecovery()
    authenticated(currentUser, data.data.token)
    return currentUser
  }

  async function logout() {
    const token = getToken()
    let notice = ''
    try { await api.post('/logout') } catch (error) {
      if (error.response?.status !== 401) notice = 'Đã thoát trên trình duyệt này. Chưa thể xác nhận thu hồi phiên trên máy chủ. Vui lòng đăng nhập và đăng xuất lại khi kết nối được khôi phục.'
    } finally {
      if (!getToken() || getToken() === token) clearSession()
      if (token) channelRef.current?.postMessage({ kind: 'logout', token })
    }
    return notice
  }

  return <AuthContext.Provider value={{ user, status, login, logout, clearSession }}>{children}</AuthContext.Provider>
}
