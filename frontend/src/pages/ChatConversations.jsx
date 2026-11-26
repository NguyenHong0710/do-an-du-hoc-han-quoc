import { useSearchParams } from 'react-router-dom'
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useAuth } from '../components/AuthContext.js'
import api, { chatError } from '../components/ai-chat/chatApi.js'
import useConversation from '../components/ai-chat/useConversation.js'
import ConversationPane from '../components/ai-chat/ConversationPane.jsx'
import ChatComposer from '../components/ai-chat/ChatComposer.jsx'
import '../components/ai-chat/hp-ai-chat.css'
import './chat-conversations.css'
const labels = { WAITING: 'Đang chờ', HUMAN: 'Đang tư vấn', AI: 'Đã kết thúc' }
const tabFor = thread => thread.mode === 'AI' ? 'CLOSED' : thread.mode
function ThreadView({ id, user, onChange, onMoved, onLost }) {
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
  return <section className="hp-chat-desk-thread hp-ai-widget">
    <header className="hp-chat-desk-heading"><div><h2>{t?.name || 'Hội thoại tư vấn'}</h2><p>{t ? labels[t.mode] + (t.staff_name ? ' · ' + t.staff_name : '') : 'Đang tải…'}</p></div>
      <div className="hp-chat-desk-actions">
        {!admin && t?.mode === 'WAITING' && <button disabled={chat.actionBusy} onClick={() => perform('claim')}>Tiếp nhận</button>}
        {admin && t && t.mode !== 'AI' && <button className="hp-chat-transfer-toggle" aria-expanded={transferOpen} aria-controls="hp-chat-transfer-controls" onClick={() => { setTransferOpen(open => !open); setTransferError('') }}>Chuyển giao</button>}
        {canReply && t.mode === 'HUMAN' && <button disabled={chat.actionBusy} onClick={() => perform('finish')}>Kết thúc tư vấn</button>}
      </div>
    </header>
    {admin && t && transferOpen && t.mode !== 'AI' && <div id="hp-chat-transfer-controls" className="hp-chat-transfer"><label>Nhân viên tiếp tục hỗ trợ<select aria-label="Nhân viên nhận chuyển giao" value={target} onChange={e => setTarget(e.target.value)}><option value="">Chọn nhân viên</option>{staff.filter(s => s.id !== t.staff_id).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label><button disabled={!target || chat.actionBusy} onClick={() => perform('transfer', Number(target))}>Xác nhận chuyển giao</button><button className="hp-chat-transfer-cancel" onClick={() => setTransferOpen(false)}>Hủy</button>{transferError && <p role="alert">{transferError}</p>}</div>}
    <ConversationPane chat={chat} staffView/>
    {canReply ? <footer className="hp-ai-compose-footer"><ChatComposer value={draft} onChange={setDraft} inputRef={input} busy={chat.sending} onSubmit={text => { setDraft(''); chat.send(text) }}/></footer> : <p className="hp-chat-desk-notice">{t?.mode === 'WAITING' ? 'Tiếp nhận để bắt đầu trả lời khách hàng.' : t?.mode === 'AI' ? 'Lượt tư vấn đã kết thúc. Bạn có thể xem lại lịch sử.' : 'Đang tải hội thoại…'}</p>}
  </section>
}
export default function ChatConversations() {
  const [searchParams] = useSearchParams()
  const requestedStatus = searchParams.get('status')
  const initialStatus = ["WAITING","HUMAN","CLOSED"].includes(requestedStatus) ? requestedStatus : 'WAITING'
  return <Conversations key={initialStatus} initialStatus={initialStatus} />
}

function Conversations({ initialStatus }) {
  const { user } = useAuth()
  const [status, setStatus] = useState(initialStatus), [search, setSearch] = useState(''), [page, setPage] = useState(1)
  const [listing, setListing] = useState({ scope: '', items: [], lastPage: 1 }), [selected, setSelected] = useState(null), [error, setError] = useState('')
  const refresh = useRef(() => {}), selectedRef = useRef(null), scopeRef = useRef('')
  const scope = JSON.stringify([status, search, page]), current = listing.scope === scope
  const items = current ? listing.items : [], lastPage = current ? listing.lastPage : 1
  useLayoutEffect(() => { selectedRef.current = selected; scopeRef.current = scope }, [selected, scope])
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
            setListing({ scope, items: result.items, lastPage: result.last_page }); setError('')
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
  function switchTab(value) { if (value === status) return; setSelected(null); setStatus(value); setPage(1); setError('') }
  const visibleSelection = items.some(t => t.id === selected) ? selected : null
  return <section className="hp-chat-desk"><header className="hp-chat-desk-title"><div><p>CHĂM SÓC & TƯ VẤN HP</p><h1>Hội thoại tư vấn</h1></div><span>Cập nhật tự động mỗi 5 giây</span></header>
    <div className="hp-chat-desk-grid"><aside className="hp-chat-inbox"><label className="hp-chat-search">Tìm khách hàng<input value={search} onChange={e => { setSelected(null); setSearch(e.target.value); setPage(1) }} placeholder="Tên hoặc email…"/></label><div className="hp-chat-tabs">{[['WAITING','Đang chờ'],['HUMAN','Đang tư vấn'],['CLOSED','Đã kết thúc']].map(([value,label]) => <button key={value} aria-pressed={status === value} onClick={() => switchTab(value)}>{label}</button>)}</div>
      {error && <p role="alert">{error}</p>}<div className="hp-chat-inbox-list">{!current ? <p className="hp-chat-empty" role="status">Đang tải hội thoại…</p> : !items.length && <p className="hp-chat-empty">Chưa có hội thoại trong mục này.</p>}{items.map(t => <button key={t.id} className={selected === t.id ? 'is-selected' : ''} onClick={() => setSelected(t.id)}><strong>{t.name}{t.new_customer_message && <span className="hp-chat-unread">Mới</span>}</strong><span>{t.last_text}</span><small>{labels[t.mode]} · {new Date(t.updated_at).toLocaleString('vi-VN')}</small></button>)}</div><div className="hp-chat-pages"><button disabled={!current || page <= 1} onClick={() => { setSelected(null); setPage(p => p-1) }}>Trước</button><span>{page}/{lastPage}</span><button disabled={!current || page >= lastPage} onClick={() => { setSelected(null); setPage(p => p+1) }}>Sau</button></div>
    </aside>{visibleSelection ? <ThreadView key={user.id + ':' + visibleSelection} id={visibleSelection} user={user} onChange={changed} onMoved={moved} onLost={lost}/> : <div className="hp-chat-empty hp-chat-desk-placeholder"><h2>Cùng HP tiếp nối cuộc trò chuyện</h2><p>Chọn một hội thoại trong danh sách để xem và hỗ trợ khách hàng.</p></div>}</div>
  </section>
}
