import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/client.js'
import { useAuth } from './AuthContext.js'
import './document-notifications.css'

export default function DocumentNotifications() {
  const { user } = useAuth()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [unread, setUnread] = useState(false)
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(null)
  const request = useRef(null)
  const menu = useRef(null)
  useEffect(() => {
    if (!user) return
    function refresh() {
      if (document.visibilityState === 'hidden') return
      request.current?.abort()
      const controller = new AbortController(); request.current = controller
      api.get('/thong-bao', { params: { page, chua_doc: unread ? 1 : 0 }, signal: controller.signal })
        .then(({ data }) => { if (!controller.signal.aborted) { setResult(data.data); setError('') } })
        .catch(() => { if (!controller.signal.aborted) setError('Không tải được thông báo. Hãy thử lại.') })
    }
    refresh()
    const timer = setInterval(refresh, 30000)
    window.addEventListener('focus', refresh)
    return () => { clearInterval(timer); window.removeEventListener('focus', refresh); request.current?.abort() }
  }, [user, page, unread, revision])
  if (!user) return null
  async function markRead(id) {
    if (busy) return
    setBusy(id)
    try { await api.patch(`/thong-bao/${id}/da-doc`); setRevision(old => old + 1) }
    catch { setError('Không đánh dấu được thông báo. Quyền truy cập có thể đã thay đổi.') }
    finally { setBusy(null) }
  }
  return <details className="document-notifications" ref={menu} onKeyDown={e => { if (e.key === 'Escape') { menu.current.open = false; menu.current.querySelector('summary')?.focus() } }}>
    <summary>Thông báo{result?.chua_doc ? ` (${result.chua_doc})` : ''}</summary>
    <section aria-label="Thông báo giấy tờ" className="document-notifications-panel">
      <div className="d-flex justify-content-between gap-2"><label><input type="checkbox" checked={unread} onChange={e => { setUnread(e.target.checked); setPage(1) }} /> Chưa đọc</label><button type="button" className="btn btn-link btn-sm" onClick={() => setRevision(old => old + 1)}>Tải lại</button></div>
      {error && <p role="alert">{error}</p>}
      {!result && !error && <p role="status">Đang tải…</p>}
      {result?.items.length === 0 && <p>Chưa có thông báo.</p>}
      <ul>{result?.items.map(notice => <li key={notice.id} className={notice.da_doc ? '' : 'is-unread'}>
        <strong>{notice.tieu_de}</strong><p>{notice.noi_dung}</p><small>{notice.da_doc ? 'Đã đọc' : 'Chưa đọc'} · {new Date(notice.created_at).toLocaleString('vi-VN')}</small>
        <div>{notice.url && <Link to={notice.url} onClick={() => { if (!notice.da_doc) void markRead(notice.id); menu.current.open = false }}>Mở giấy tờ</Link>}{!notice.da_doc && <button type="button" className="btn btn-link btn-sm" disabled={!!busy} onClick={() => markRead(notice.id)}>Đánh dấu đã đọc</button>}</div>
      </li>)}</ul>
      {result && result.pagination.last_page > 1 && <div className="d-flex justify-content-between"><button className="btn btn-outline-secondary btn-sm" disabled={page <= 1} onClick={() => setPage(old => old - 1)}>Trước</button><span>Trang {page}</span><button className="btn btn-outline-secondary btn-sm" disabled={page >= result.pagination.last_page} onClick={() => setPage(old => old + 1)}>Sau</button></div>}
    </section>
  </details>
}
