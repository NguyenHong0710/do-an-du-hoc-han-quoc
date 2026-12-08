import ManagementPageTitle from '../components/ManagementPageTitle.jsx'
import { useSearchParams } from 'react-router-dom'
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useAuth } from '../components/AuthContext.js'
import AdminIcon from '../components/AdminIcon.jsx'
import api, { chatError } from '../components/ai-chat/chatApi.js'
import useConversation from '../components/ai-chat/useConversation.js'
import ConversationPane from '../components/ai-chat/ConversationPane.jsx'
import ChatComposer from '../components/ai-chat/ChatComposer.jsx'
import '../components/ai-chat/hp-ai-chat.css'
import './chat-conversations.css'
const labels = { WAITING: 'Đang chờ', HUMAN: 'Đang tư vấn', AI: 'Đã kết thúc' }
const tabFor = thread => thread.mode === 'AI' ? 'CLOSED' : thread.mode
function Avatar({ name }) {
  const words = (name || 'Khách hàng').split('@')[0].trim().split(/\s+/)
  return <span className="hp-chat-avatar" aria-hidden="true">{(words.length > 1 ? words[0][0] + words.at(-1)[0] : words[0].slice(0, 2)).toLocaleUpperCase('vi-VN')}</span>
}
function messageTime(value) {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return date.toLocaleString('vi-VN', date.toDateString() === new Date().toDateString() ? { hour: '2-digit', minute: '2-digit' } : { day: '2-digit', month: '2-digit' })
}
function ThreadView({ id, user, onChange, onMoved, onLost, onBack }) {
  const chat = useConversation({ enabled: true, id }), input = useRef(null)
  const [draft, setDraft] = useState(''), [staff, setStaff] = useState([]), [target, setTarget] = useState('')
  const [transferOpen, setTransferOpen] = useState(false), [transferError, setTransferError] = useState('')
  const t = chat.thread, admin = user.role === 'ADMIN'
  useEffect(() => { if (t) onChange(t) }, [t, onChange])
  useEffect(() => { if (chat.accessDenied) onLost(id) }, [chat.accessDenied, id, onLost])
  useEffect(() => {
    if (!admin || !transferOpen) return
    const controller = new AbortController()
    api.get('/chat/manage/staff', { signal: controller.signal }).then(r => setStaff(r.data.data.items)).catch(error => { if (!controller.signal.aborted) setTransferError(chatError(error)) })
    return () => controller.abort()
  }, [admin, transferOpen])
  async function perform(action, staffId = null) {
    const result = await chat.action(action, staffId)
    if (result) { setTransferOpen(false); setTarget(''); onMoved(result.thread) }
  }
  const canReply = t && (admin || (t.mode === 'HUMAN' && t.staff_id === user.id))
  return <section className="hp-chat-desk-thread hp-ai-widget" aria-label="Hội thoại đang chọn">
    <header className="hp-chat-desk-heading">
      <div className="hp-chat-person"><button className="hp-chat-back" onClick={onBack} aria-label="Về danh sách hội thoại"><AdminIcon name="arrow"/></button><Avatar name={t?.name}/><div className="hp-chat-person-copy"><h2>{t?.name || 'Đang tải hội thoại…'}</h2><div className="hp-chat-person-meta">{t && <span className={'hp-chat-state hp-chat-state--' + t.mode}>{labels[t.mode]}</span>}<span>{t?.staff_name ? 'Phụ trách: ' + t.staff_name : t ? 'Chưa phân công nhân viên' : 'Đang lấy thông tin'}</span></div></div></div>
      <div className="hp-chat-desk-actions">
        {!admin && t?.mode === 'WAITING' && <button disabled={chat.actionBusy} onClick={() => perform('claim')}><AdminIcon name="chat"/>Tiếp nhận</button>}
        {admin && t && t.mode !== 'AI' && <button className="hp-chat-transfer-toggle" aria-expanded={transferOpen} aria-controls="hp-chat-transfer-controls" onClick={() => { setTransferOpen(open => !open); setTransferError('') }}><AdminIcon name="staff"/>Chuyển giao</button>}
        {canReply && t.mode === 'HUMAN' && <button className="hp-chat-finish" disabled={chat.actionBusy} onClick={() => perform('finish')}><AdminIcon name="check"/>Kết thúc tư vấn</button>}
      </div>
    </header>
    {admin && t && transferOpen && t.mode !== 'AI' && <div id="hp-chat-transfer-controls" className="hp-chat-transfer"><label>Nhân viên tiếp tục hỗ trợ<select aria-label="Nhân viên nhận chuyển giao" value={target} onChange={e => setTarget(e.target.value)}><option value="">Chọn nhân viên</option>{staff.filter(s => s.id !== t.staff_id).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label><button disabled={!target || chat.actionBusy} onClick={() => perform('transfer', Number(target))}>Xác nhận chuyển giao</button><button className="hp-chat-transfer-cancel" onClick={() => setTransferOpen(false)}>Hủy</button>{transferError && <p role="alert">{transferError}</p>}</div>}
    <ConversationPane chat={chat} staffView canMarkRead={t?.staff_id === user.id}/>
    {canReply ? <footer className="hp-ai-compose-footer"><ChatComposer value={draft} onChange={setDraft} inputRef={input} busy={chat.sending} placeholder="Nhập tin nhắn tư vấn…" onSubmit={text => { setDraft(''); chat.send(text) }}/></footer> : <p className="hp-chat-desk-notice">{t?.mode === 'WAITING' ? 'Tiếp nhận để bắt đầu trả lời khách hàng.' : t?.mode === 'AI' ? 'Lượt tư vấn đã kết thúc. Bạn có thể xem lại lịch sử.' : 'Đang tải hội thoại…'}</p>}
  </section>
}
export default function ChatConversations() {
  const [searchParams] = useSearchParams()
  const requestedStatus = searchParams.get('status')
  const initialStatus = ['WAITING','HUMAN','CLOSED'].includes(requestedStatus) ? requestedStatus : 'WAITING'
  return <Conversations key={initialStatus} initialStatus={initialStatus} />
}
function Conversations({ initialStatus }) {
  const { user } = useAuth()
  const [status, setStatus] = useState(initialStatus), [search, setSearch] = useState(''), [page, setPage] = useState(1)
  const [listing, setListing] = useState({ scope: '', items: [], lastPage: 1, counts: null }), [selected, setSelected] = useState(null), [error, setError] = useState('')
  const [lastSync, setLastSync] = useState(null), [surface, setSurface] = useState({ online: navigator.onLine, hidden: document.hidden })
  const [showInbox, setShowInbox] = useState(true)
  const refresh = useRef(() => {}), selectedRef = useRef(null), scopeRef = useRef(''), desk = useRef(null), grid = useRef(null)
  const scope = JSON.stringify([status, search, page]), current = listing.scope === scope
  const items = current ? listing.items : [], lastPage = current ? listing.lastPage : 1
  useLayoutEffect(() => { selectedRef.current = selected; scopeRef.current = scope }, [selected, scope])
  useLayoutEffect(() => {
    const fit = () => {
      if (!grid.current) return
      const viewport = window.visualViewport
      const available = (viewport?.height ?? window.innerHeight) + (viewport?.offsetTop ?? 0) - grid.current.getBoundingClientRect().top - 8
      grid.current.style.setProperty('--hp-chat-height', Math.max(0, Math.floor(available)) + 'px')
    }
    let frame
    const observer = new ResizeObserver(() => {
      cancelAnimationFrame(frame)
      frame = requestAnimationFrame(fit)
    })
    observer.observe(desk.current)
    // The shared title/nav can resize independently (wrapping, zoom, mobile menu).
    const shell = desk.current.closest('.admin-shell, .hp-workspace-shell')
    shell?.querySelectorAll('.admin-topbar, .admin-sidebar, .hp-site-header, .hp-dossier-nav, .management-workspace-header').forEach(el => observer.observe(el))
    window.addEventListener('resize', fit); window.visualViewport?.addEventListener('resize', fit)
    fit()
    return () => { observer.disconnect(); cancelAnimationFrame(frame); window.removeEventListener('resize', fit); window.visualViewport?.removeEventListener('resize', fit) }
  }, [showInbox, selected])
  useEffect(() => {
    const update = () => { setSurface({ online: navigator.onLine, hidden: document.hidden }); if (!navigator.onLine) setLastSync(null) }
    window.addEventListener('online', update); window.addEventListener('offline', update); document.addEventListener('visibilitychange', update)
    return () => { window.removeEventListener('online', update); window.removeEventListener('offline', update); document.removeEventListener('visibilitychange', update) }
  }, [])
  const moved = useCallback(thread => { setStatus(tabFor(thread)); setPage(1); setSelected(thread.id); refresh.current() }, [])
  const changed = useCallback(thread => {
    if (selectedRef.current !== thread.id) return
    const [active] = JSON.parse(scopeRef.current)
    if (tabFor(thread) !== active) { setStatus(tabFor(thread)); setPage(1) }
    refresh.current()
  }, [])
  const lost = useCallback(id => { setSelected(value => value === id ? null : value); refresh.current() }, [])
  useEffect(() => {
    let stopped = false, timer, running = false, again = false
    const controller = new AbortController()
    const load = async () => {
      if (stopped) return
      if (running) { again = true; return }
      running = true; clearTimeout(timer)
      try {
        if (!document.hidden) {
          const r = await api.get('/chat/manage', { params: { status, q: search, page }, signal: controller.signal })
          if (!stopped && scopeRef.current === scope) {
            const result = r.data.data
            setListing({ scope, items: result.items, lastPage: result.last_page, counts: result.counts }); setError(''); setLastSync(new Date())
            setSelected(value => result.items.some(t => t.id === value) ? value : null)
            if (page > result.last_page) setPage(result.last_page)
          }
        }
      } catch(e) { if (!stopped) setError(chatError(e)) }
      finally { running = false; if (!stopped) { timer = setTimeout(load, again ? 0 : 5000); again = false } }
    }
    refresh.current = load; timer = setTimeout(load, 200)
    return () => { stopped = true; clearTimeout(timer); controller.abort() }
  }, [status, search, page, scope])
  function switchTab(value) { if (value === status) return; setSelected(null); setShowInbox(true); setStatus(value); setPage(1); setError('') }
  const visibleSelection = items.some(t => t.id === selected) ? selected : null
  const connection = !surface.online ? 'offline' : error ? 'error' : surface.hidden ? 'paused' : lastSync ? 'ready' : 'loading'
  const connectionText = { offline: 'Mất kết nối mạng', error: 'Kết nối gián đoạn', paused: 'Tạm dừng cập nhật', ready: 'Đồng bộ ' + lastSync?.toLocaleTimeString('vi-VN'), loading: 'Đang kết nối…' }[connection]
  return <section className="hp-chat-desk" ref={desk}>
    <header className="hp-chat-desk-title"><ManagementPageTitle>Hội thoại tư vấn</ManagementPageTitle><span className={'hp-chat-connection is-' + connection} role="status" title="Trạng thái đồng bộ danh sách theo phản hồi API gần nhất"><i aria-hidden="true"/>{connectionText}</span></header>
    <div ref={grid} className={'hp-chat-desk-grid' + (visibleSelection && !showInbox ? ' has-open-thread' : '')}>
      <aside className="hp-chat-inbox" aria-label="Danh sách hội thoại">
        <label className="hp-chat-search"><span className="hp-ai-sr-only">Tìm tên hoặc email</span><AdminIcon name="search"/><input value={search} maxLength={100} onChange={e => { setSelected(null); setShowInbox(true); setSearch(e.target.value); setPage(1) }} placeholder="Tìm tên hoặc email..."/></label>
        <div className="hp-chat-tabs" aria-label="Trạng thái hội thoại">{[['WAITING','Đang chờ'],['HUMAN','Đang tư vấn'],['CLOSED','Đã kết thúc']].map(([value,label]) => <button key={value} aria-label={label} aria-pressed={status === value} onClick={() => switchTab(value)}>{label}{listing.counts && <span className="hp-chat-tab-count" aria-label={`${listing.counts[value]} hội thoại`}>{listing.counts[value]}</span>}</button>)}</div>
        {error && <p className="hp-chat-list-error" role="alert">{error}</p>}
        <div className="hp-chat-inbox-list">
          {!current ? <div className="hp-chat-empty" role="status"><AdminIcon name="refresh"/><p>Đang tải hội thoại…</p></div> : !items.length && <div className="hp-chat-empty"><AdminIcon name="chat"/><strong>{search ? 'Không tìm thấy hội thoại' : 'Chưa có hội thoại'}</strong><p>{search ? 'Thử tìm bằng tên hoặc email khác.' : 'Các hội thoại trong mục này sẽ xuất hiện tại đây.'}</p></div>}
          {items.map(t => <button key={t.id} className={(selected === t.id ? 'is-selected ' : '') + (t.unread_count > 0 ? 'is-unread' : '')} aria-pressed={selected === t.id} onClick={() => { setSelected(t.id); setShowInbox(false) }}>
            <Avatar name={t.name}/><span className="hp-chat-row-copy"><span className="hp-chat-row-top"><strong>{t.name}</strong><time dateTime={t.last_message_at || undefined} title={t.last_message_at ? new Date(t.last_message_at).toLocaleString('vi-VN') : undefined}>{messageTime(t.last_message_at)}</time></span><span className="hp-chat-row-preview">{t.last_text || 'Chưa có tin nhắn'}</span><span className="hp-chat-row-bottom"><span>{t.staff_name || labels[t.mode]}</span>{t.unread_count > 0 && <span className="hp-chat-unread" aria-label={`${t.unread_count} tin nhắn khách hàng chưa được tư vấn viên đọc`} title="Tin nhắn khách hàng chưa được tư vấn viên phụ trách đọc">{t.unread_count}</span>}</span></span>
          </button>)}
        </div>
        {current && lastPage > 1 && <div className="hp-chat-pages"><button disabled={page <= 1} onClick={() => { setSelected(null); setPage(p => p-1) }}>Trước</button><span>{page}/{lastPage}</span><button disabled={page >= lastPage} onClick={() => { setSelected(null); setPage(p => p+1) }}>Sau</button></div>}
      </aside>
      {visibleSelection ? <ThreadView key={user.id + ':' + visibleSelection} id={visibleSelection} user={user} onChange={changed} onMoved={moved} onLost={lost} onBack={() => setShowInbox(true)}/> : <div className="hp-chat-desk-placeholder"><span className="hp-chat-placeholder-icon"><AdminIcon name="chat"/></span><h2>Chọn hội thoại để bắt đầu tư vấn</h2><p>Xem lịch sử và tiếp nối cuộc trò chuyện cùng khách hàng.</p></div>}
    </div>
  </section>
}
