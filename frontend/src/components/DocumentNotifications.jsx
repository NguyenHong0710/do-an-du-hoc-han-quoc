import { useEffect, useId, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import api, { readConcurrent } from '../api/client.js'
import { dashboardPath } from '../api/session.js'
import { useAuth } from './AuthContext.js'
import './document-notifications.css'
import { notificationText, notificationIcon, notificationTime, notificationDayGroups } from './notificationPresentation.js'

export default function DocumentNotifications({ inline = false, fullPage = false }) {
  const { user } = useAuth()
  const location = useLocation()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [unread, setUnread] = useState(false)
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(null)
  const [loading, setLoading] = useState(true)
  const [actionError, setActionError] = useState('')
  const [expanded,setExpanded]=useState(false)
  const request = useRef(null)
  const submitting = useRef(false)
  const unreadId = useId()
  useEffect(() => {
    if (!user) return
    function refresh() {
      if (document.visibilityState === 'hidden') return
      request.current?.abort()
      const controller = new AbortController(); request.current = controller
      setLoading(true)
      readConcurrent('/thong-bao', { params: { page, chua_doc: unread ? 1 : 0 }, signal: controller.signal })
        .then(({ data }) => { if (!controller.signal.aborted) {
          if (page > data.data.pagination.last_page) { setPage(Math.max(1, data.data.pagination.last_page)); return }
          setResult(data.data); setError('')
        } })
        .catch(() => { if (!controller.signal.aborted) setError('Không tải được thông báo. Hãy thử lại.') })
        .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    }
    refresh()
    window.addEventListener('focus', refresh)
    window.addEventListener('hp:notifications-changed', refresh)
    window.addEventListener('ho-so:nguon-thay-doi', refresh)
    return () => { window.removeEventListener('ho-so:nguon-thay-doi', refresh); window.removeEventListener('focus', refresh); window.removeEventListener('hp:notifications-changed', refresh); request.current?.abort() }
  }, [user, page, unread, revision])
  if (!user) return null
  async function markRead(id) {
    if (submitting.current) return
    submitting.current = true
    setBusy(id)
    setActionError('')
    try { await api.patch(id === 'all' ? '/thong-bao/da-doc-tat-ca' : `/thong-bao/${id}/da-doc`); window.dispatchEvent(new Event('hp:notifications-changed')) }
    catch { setActionError('Không đánh dấu được thông báo. Quyền truy cập có thể đã thay đổi. Hãy thử lại.') }
    finally { submitting.current = false; setBusy(null) }
  }
  const notificationsPath = `${dashboardPath(user.role)}/thong-bao`
  if (!inline && !fullPage) return <div className="document-notifications">
    <Link className="notification-bell" aria-label="Thông báo" aria-describedby={unreadId} to={notificationsPath} state={location.pathname === notificationsPath ? location.state : { from: location.pathname + location.search + location.hash }}>
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4M12 2V1"/></svg>
      {result?.chua_doc>0 && <span className="notification-badge" aria-hidden="true">{result.chua_doc>99?'99+':result.chua_doc}</span>}
      <span id={unreadId} className="visually-hidden">{error ? 'Không tải được thông báo' : result ? `${result.chua_doc} thông báo chưa đọc` : 'Đang tải thông báo'}</span>
    </Link>
  </div>
  function filter(value) {
    if (value === unread) return
    setUnread(value); setPage(1); setResult(null); setError(''); setActionError(''); setLoading(true)
  }
  function changePage(value) { setPage(value); setResult(null); setError(''); setLoading(true) }
  const renderNotice = notice => <li key={notice.id} className={notice.da_doc ? '' : 'is-unread'}>
        <span className={'notification-type notification-type-' + notificationIcon(notice)} aria-hidden="true"><NotificationIcon type={notificationIcon(notice)} /></span><div className="notification-copy"><strong>{fullPage && notice.url ? <Link className="notification-title-link" to={notice.url} onClick={() => { if (!notice.da_doc) void markRead(notice.id) }}>{notificationText(notice.tieu_de)}</Link> : notificationText(notice.tieu_de)}{!notice.da_doc && <span className="notification-unread-dot" aria-label="Chưa đọc"/>}</strong><p>{notificationText(notice.noi_dung)}</p></div><div className="notification-meta"><time dateTime={notice.created_at}>{fullPage ? notificationTime(notice.created_at) : new Date(notice.created_at).toLocaleString('vi-VN')}</time><span className="visually-hidden">{notice.da_doc ? 'Đã đọc' : 'Chưa đọc'}</span>
        <div className="notification-row-actions">{notice.url && <Link to={notice.url} onClick={() => { if (!notice.da_doc) void markRead(notice.id) }}>{fullPage ? (/giay-to|giayTo=|yeuCau=/.test(notice.url) ? 'Xem giấy tờ' : 'Xem chi tiết') : 'Mở giấy tờ'}</Link>}{!notice.da_doc && <button type="button" className="btn btn-link btn-sm" disabled={!!busy || loading} onClick={() => markRead(notice.id)}>Đánh dấu đã đọc</button>}</div></div>
      </li>
  return <div className={`document-notifications${fullPage ? ' notifications-full-page' : ''}`}>
    <section aria-label="Thông báo giấy tờ" className="document-notifications-panel" aria-busy={loading}>
      <div className="notification-toolbar">
        {fullPage ? <div className="notification-filters" role="group" aria-label="Lọc thông báo">{[[false,'Tất cả'],[true,'Chưa đọc']].map(([value,label])=><button key={label} type="button" className={unread===value?'is-active':''} aria-pressed={unread===value} onClick={()=>filter(value)} disabled={loading}>{label}</button>)}</div> : <label><input type="checkbox" checked={unread} onChange={e => filter(e.target.checked)} /> Chưa đọc</label>}
        <div className="notification-tools"><span className="notification-unread-total" aria-live="polite">{result ? result.chua_doc + ' chưa đọc' : 'Đang tải…'}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={loading || !!busy || !result?.chua_doc || !!error} onClick={() => markRead('all')}>{busy === 'all' ? 'Đang cập nhật…' : 'Đánh dấu tất cả đã đọc'}</button><button type="button" className="btn btn-outline-primary btn-sm" disabled={loading || !!busy} onClick={() => { setLoading(true); setRevision(old => old + 1) }}>Tải lại</button></div>
      </div>
      {error && <p className="notification-error" role="alert">{error}</p>}
      {actionError && <p className="notification-error" role="alert">{actionError}</p>}
      {loading && <p className="notification-loading" role="status">Đang tải thông báo…</p>}
      {!error && result?.items.length === 0 && <p className="notification-empty">{unread ? 'Không có thông báo chưa đọc.' : 'Chưa có thông báo.'}</p>}
      {!error && (fullPage ? notificationDayGroups(result?.items || []).map(group => <section className="notification-day-group" key={group.day} aria-label={group.label}>
        <h2 className="notification-day-heading">{group.label}</h2>
        <ul>{group.items.map(renderNotice)}</ul>
      </section>) : <ul>{(inline && !expanded ? result?.items.slice(0,3) : result?.items)?.map(renderNotice)}</ul>)}
      {!error && inline && result?.items.length>3 && <button type="button" className="btn btn-link btn-sm" onClick={()=>setExpanded(value=>!value)}>{expanded?'Thu gọn thông báo':`Xem thêm ${result.items.length-3} thông báo`}</button>}
      {!error && result && result.pagination.last_page > 1 && <nav className="notification-pagination" aria-label="Phân trang thông báo"><button className="btn btn-outline-secondary btn-sm" disabled={loading || page <= 1} onClick={() => changePage(page - 1)}>Trước</button><span>Trang {page} / {result.pagination.last_page}</span><button className="btn btn-outline-secondary btn-sm" disabled={loading || page >= result.pagination.last_page} onClick={() => changePage(page + 1)}>Sau</button></nav>}
    </section>
  </div>
}

function NotificationIcon({ type }) {
  const paths = { payment:'M3 5h18v14H3z M3 9h18 M7 15h4', contract:'M6 3h9l4 4v14H6z M14 3v5h5 M9 12h7 M9 16h5', document:'M6 3h9l4 4v14H6z M14 3v5h5 M9 14l2 2 4-4', info:'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 M12 11v6 M12 7h.01' }
  return <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round"><path d={paths[type]}/></svg>
}

