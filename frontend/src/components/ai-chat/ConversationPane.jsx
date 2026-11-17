import { useLayoutEffect, useRef, useState } from 'react'
import ConversationMessages from './ConversationMessages.jsx'
export default function ConversationPane({ chat, staffView = false, onNavigate, onHandoff, children }) {
  const area = useRef(null), stick = useRef(true), last = useRef(null)
  const [unread, setUnread] = useState(false)
  const { thread, markRead } = chat
  const lastId = chat.messages.at(-1)?.id || 0
  useLayoutEffect(() => {
    if (!area.current || !thread) return
    if (last.current === null || (last.current !== lastId && stick.current)) {
      area.current.scrollTop = area.current.scrollHeight
      if (lastId) markRead(lastId)
    } else if (last.current !== lastId) setUnread(true)
    last.current = lastId
  }, [lastId, thread, markRead])
  async function older() {
    const height = area.current.scrollHeight, top = area.current.scrollTop
    stick.current = false
    await chat.older()
    requestAnimationFrame(() => { if (area.current) area.current.scrollTop = top + area.current.scrollHeight - height })
  }
  function latest() {
    area.current.scrollTop = area.current.scrollHeight; stick.current = true; setUnread(false); chat.markRead(lastId)
  }
  return <div className="hp-ai-conversation" ref={area} onScroll={() => {
    const el = area.current; stick.current = el.scrollHeight - el.scrollTop - el.clientHeight < 45
    if (stick.current && unread) { setUnread(false); chat.markRead(lastId) }
  }}>
    {chat.hasOlder && <button className="hp-chat-older" disabled={chat.olderBusy} onClick={older}>{chat.olderBusy ? 'Đang tải…' : 'Xem tin nhắn cũ'}</button>}
    {chat.loading && !chat.thread && <p role="status">Đang tải hội thoại…</p>}
    <ConversationMessages messages={chat.messages} pending={chat.pending} sending={chat.sending} onRetry={chat.send} onNavigate={onNavigate} onHandoff={onHandoff} staffView={staffView}/>
    {children}
    {chat.error && <p className="hp-ai-unsent" role="alert">{chat.error}</p>}
    {unread && <button className="hp-chat-new" onClick={latest}>Tin nhắn mới ↓</button>}
  </div>
}
