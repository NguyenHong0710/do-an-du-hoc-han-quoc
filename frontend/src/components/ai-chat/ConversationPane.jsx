import { useCallback, useLayoutEffect, useRef, useState } from 'react'
import ConversationMessages from './ConversationMessages.jsx'
export default function ConversationPane({ chat, staffView = false, onNavigate, onHandoff, canMarkRead = true, children }) {
  const area = useRef(null), stick = useRef(true), last = useRef(null)
  const [unread, setUnread] = useState(false)
  const { thread, markRead } = chat
  const lastId = chat.messages.at(-1)?.id || 0
  const syncView = useCallback(() => {
    const el = area.current
    if (!el || !thread || document.hidden || !document.hasFocus()) return
    const rect = el.getBoundingClientRect()
    if (!el.clientHeight || rect.bottom <= 0 || rect.top >= window.innerHeight || rect.right <= 0 || rect.left >= window.innerWidth) return
    if (last.current === null || (stick.current && (staffView || last.current !== lastId))) el.scrollTop = el.scrollHeight
    else if (last.current !== lastId) setUnread(true)
    last.current = lastId
    if (el.scrollHeight - el.scrollTop - el.clientHeight < 45) {
      if (staffView) stick.current = true
      setUnread(false)
      if (canMarkRead) markRead(lastId)
    }
  }, [thread, lastId, canMarkRead, markRead, staffView])
  useLayoutEffect(() => {
    let frame
    const schedule = () => { cancelAnimationFrame(frame); if (staffView) syncView(); else frame = requestAnimationFrame(syncView) }
    const observer = new ResizeObserver(schedule)
    if (area.current) observer.observe(area.current)
    window.addEventListener('focus', schedule); window.addEventListener('resize', schedule)
    document.addEventListener('visibilitychange', schedule)
    schedule()
    return () => { cancelAnimationFrame(frame); observer.disconnect(); window.removeEventListener('focus', schedule); window.removeEventListener('resize', schedule); document.removeEventListener('visibilitychange', schedule) }
  }, [syncView, staffView])
  // Pending bubbles and a growing composer change only the visible layout.
  // Keep managers at the end only when they were already following the conversation.
  useLayoutEffect(() => {
    if (staffView && stick.current && area.current) area.current.scrollTop = area.current.scrollHeight
  }, [staffView, chat.pending])
  async function older() {
    const height = area.current.scrollHeight, top = area.current.scrollTop
    stick.current = false
    await chat.older()
    requestAnimationFrame(() => { if (area.current) area.current.scrollTop = top + area.current.scrollHeight - height })
  }
  function latest() {
    area.current.scrollTop = area.current.scrollHeight; stick.current = true; setUnread(false); syncView()
  }
  return <div className="hp-ai-conversation" ref={area} onScroll={() => {
    const el = area.current; stick.current = el.scrollHeight - el.scrollTop - el.clientHeight < 45
    if (stick.current) syncView()
  }}>
    {chat.hasOlder && <button className="hp-chat-older" disabled={chat.olderBusy} onClick={older}>{chat.olderBusy ? 'Đang tải…' : 'Xem tin nhắn cũ'}</button>}
    {chat.loading && !chat.thread && <p role="status">Đang tải hội thoại…</p>}
    <ConversationMessages messages={chat.messages} pending={chat.pending} sending={chat.sending} onRetry={chat.send} onNavigate={onNavigate} onHandoff={onHandoff} staffView={staffView} thread={thread}/>
    {children}
    {chat.error && <p className="hp-ai-unsent" role="alert">{chat.error}</p>}
    {unread && <button className="hp-chat-new" onClick={latest}>Tin nhắn mới ↓</button>}
  </div>
}
