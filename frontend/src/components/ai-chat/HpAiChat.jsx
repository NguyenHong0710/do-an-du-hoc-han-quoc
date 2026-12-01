import { useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '../AuthContext.js'
import ChatIcon from './ChatIcon.jsx'
import ChatComposer from './ChatComposer.jsx'
import useChatViewport from './useChatViewport.js'
import useConversation from './useConversation.js'
import ConversationPane from './ConversationPane.jsx'
import './hp-ai-chat.css'

const suggestions = ['Em GPA 7.0 có trường nào phù hợp?', 'Em muốn học ở Busan.', 'Trường nào có học phí thấp?']
function AccountChat({ dismiss }) {
  const chat = useConversation({ enabled: true }), input = useRef(null)
  const [draft, setDraft] = useState('')
  const mode = chat.thread?.mode || 'AI'
  const status = mode === 'WAITING' ? 'Đang chờ tư vấn' : mode === 'HUMAN' ? 'Đang tư vấn · ' + chat.thread.staff_name : chat.thread?.ai_pending ? 'AI đang trả lời…' : 'Đang trò chuyện với AI'
  function send(text) { setDraft(''); chat.send(text) }
  return <>
    <ChatHeader status={status} dismiss={dismiss}/>
    <ConversationPane chat={chat} onNavigate={dismiss} onHandoff={mode === 'AI' ? () => chat.action('handoff') : undefined}>
      {chat.thread && !chat.messages.length && <div className="hp-ai-suggestions"><p>Chào bạn! Mình cùng tìm lộ trình du học phù hợp nhé.</p>{suggestions.map(text => <button key={text} disabled={chat.sending} onClick={() => send(text)}>{text}<ChatIcon name="arrow"/></button>)}</div>}
    </ConversationPane>
    <footer className="hp-ai-compose-footer">
      <div className="hp-ai-tools"><Link className="hp-ai-school-link" to="/truong-hoc" onClick={dismiss}><ChatIcon name="school"/>Xem trường</Link>
        <button className="hp-ai-counselor-link" disabled={!chat.thread || chat.actionBusy} onClick={() => chat.action(mode === 'AI' ? 'handoff' : 'resume')}><ChatIcon name="person"/>{chat.actionBusy ? 'Đang chuyển…' : mode === 'AI' ? 'Gặp tư vấn viên' : 'Quay lại AI'}</button>
      </div>
      <ChatComposer value={draft} onChange={setDraft} onSubmit={send} inputRef={input} busy={!chat.thread || chat.sending || (mode === 'AI' && chat.thread.ai_pending)}/>
      <details className="hp-ai-privacy"><summary>Lịch sử & quyền riêng tư</summary><p>Hội thoại được lưu với tài khoản của bạn. Tin nhắn với tư vấn viên không gửi đến Gemini. Tránh nhập hồ sơ riêng tư trong chế độ AI. Đóng chat không xóa lịch sử.</p></details>
    </footer>
  </>
}
function ChatHeader({ status, dismiss }) {
  return <header className="hp-ai-header"><span className="hp-ai-avatar"><ChatIcon/></span><div className="hp-ai-heading"><h2 id="hp-ai-title">Trợ lý AI Du học HP</h2><p className="hp-ai-status hp-ai-status--ready" role="status"><span/>{status}</p></div><div className="hp-ai-window-actions"><button aria-label="Thu nhỏ chat" title="Thu nhỏ" onClick={dismiss}><ChatIcon name="minus"/></button><button aria-label="Đóng chat" title="Đóng chat · Giữ lịch sử" onClick={dismiss}><ChatIcon name="close"/></button></div></header>
}
export default function HpAiChat() {
  const { user, status } = useAuth(), location = useLocation(), viewport = useChatViewport(), launcher = useRef(null)
  const [open, setOpen] = useState(() => new URLSearchParams(location.search).get('hp_chat') === '1')
  function dismiss() { setOpen(false); requestAnimationFrame(() => launcher.current?.focus({ preventScroll: true })) }
  const query = new URLSearchParams(location.search); query.set('hp_chat','1')
  const returnTo = location.pathname + '?' + query.toString() + location.hash
  if (status === 'loading' || ['ADMIN', 'STAFF'].includes(user?.role)) return null
  return <div className="hp-ai-widget" style={viewport}>
    <button ref={launcher} className="hp-ai-launcher" hidden={open} onClick={() => setOpen(true)} aria-label="Mở Trợ lý AI Du học HP" aria-expanded={open} aria-controls="hp-ai-panel"><span className="hp-ai-launcher-icon"><ChatIcon/></span><span className="hp-ai-launcher-copy"><strong>Trợ lý AI HP</strong><small>Khám phá du học Hàn Quốc</small></span></button>
    {open && <section id="hp-ai-panel" className={'hp-ai-panel' + (!user ? ' hp-chat-auth-panel' : '')} role="dialog" aria-labelledby="hp-ai-title" onKeyDown={e => { if(e.key === 'Escape') { e.stopPropagation(); dismiss() } }}>
      {user ? <AccountChat key={user.id} dismiss={dismiss}/> : <><ChatHeader status="Kết nối cùng HP" dismiss={dismiss}/><div className="hp-chat-auth"><h3>Đăng nhập để trò chuyện</h3><p>Lưu cuộc trò chuyện và kết nối trực tiếp với tư vấn viên HP bằng tài khoản của bạn.</p>{status === 'loading' ? <p role="status">Đang kiểm tra đăng nhập…</p> : <div><Link to="/dang-nhap" state={{ chatReturnTo: returnTo }}>Đăng nhập</Link><Link to="/dang-ky" state={{ chatReturnTo: returnTo }}>Đăng ký</Link></div>}<small>Bạn có thể tư vấn ngay, chưa cần ký hợp đồng.</small></div></>}
    </section>}
  </div>
}
