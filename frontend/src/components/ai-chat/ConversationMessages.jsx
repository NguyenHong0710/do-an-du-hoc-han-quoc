import { Fragment } from 'react'
import { Link } from 'react-router-dom'
import ChatMessage from './ChatMessage.jsx'
import { continuesMessageGroup } from './messageGrouping.js'
export default function ConversationMessages({ messages, pending, sending, onRetry, onNavigate, onHandoff, staffView = false, thread }) {
  return <div className="hp-ai-messages" role="log" aria-label="Nội dung trò chuyện" aria-live="polite" aria-relevant="additions text">
    {messages.map((message, index) => {
      if (message.role === 'system') return <div className="hp-chat-system" key={message.id}>
        <p>{message.payload?.action === 'handoff' ? 'Cảm ơn bạn đã quan tâm! Nhân viên tư vấn HP sẽ hỗ trợ bạn trong thời gian sớm nhất nhé!' : message.text}</p><time dateTime={message.created_at}>{new Date(message.created_at).toLocaleString('vi-VN', { hour:'2-digit', minute:'2-digit', day:'2-digit', month:'2-digit' })}</time>
      </div>
      const content = message.payload || {}
      const role = message.role === 'user' ? 'user' : staffView && message.role === 'staff' ? 'staff' : 'assistant'
      const failed = message.delivery === 'failed' && !staffView
      const continued = staffView && continuesMessageGroup(messages[index - 1], message)
      const timestamp = new Date(message.created_at)
      const metadata = <>
        <time className="hp-chat-time" dateTime={message.created_at} title={staffView ? timestamp.toLocaleString('vi-VN') : undefined} aria-label={staffView ? timestamp.toLocaleString('vi-VN') : undefined}>{timestamp.toLocaleString('vi-VN', staffView ? { hour:'2-digit', minute:'2-digit' } : { hour:'2-digit', minute:'2-digit', day:'2-digit', month:'2-digit' })}</time>
        {message.delivery === 'sent' && (staffView ? message.role === 'staff' : message.role === 'user') && <small className="hp-chat-delivery">{message.id <= (staffView ? thread?.customer_read_id || 0 : thread?.staff_read_id || 0) ? 'Đã xem' : 'Đã gửi'}</small>}
        {message.delivery === 'processing' && <small className="hp-chat-delivery">AI đang chuẩn bị câu trả lời…</small>}
      </>
      return <Fragment key={message.id}><ChatMessage role={role} continued={continued} label={message.role === 'staff' ? message.sender_name || 'Tư vấn viên HP' : message.role === 'user' ? staffView ? 'Khách hàng' : 'Bạn' : 'Trợ lý AI HP'}>
        <p>{message.text}</p>
        {content.cards?.map(card => <div className="hp-ai-result" key={card.school_id}><Link to={card.url} onClick={onNavigate}>{card.title}</Link><p>{card.text}</p></div>)}
        {content.compare_url && <Link className="hp-ai-compare-link" to={content.compare_url} onClick={onNavigate}>Mở bảng so sánh trường HP →</Link>}
        {content.note && <p className="hp-ai-reference-note">{content.note}</p>}
        {content.question && <p className="hp-ai-next-question">{content.question}</p>}
        {content.offer_handoff && onHandoff && <button className="hp-ai-inline-handoff" type="button" onClick={onHandoff}>Gặp tư vấn viên</button>}
        {staffView ? <div className="hp-chat-message-meta">{metadata}</div> : metadata}
        {failed && thread?.mode !== 'AI' && <button className="hp-chat-retry" disabled={sending} onClick={() => onRetry(message.text, message.client_id)}>Thử lại</button>}
      </ChatMessage>
        {failed && thread?.mode === 'AI' && <ChatMessage role="assistant" label="Trợ lý AI HP"><p>Mình chưa thể trả lời lúc này. Bạn muốn kết nối với nhân viên tư vấn HP không?</p><button className="hp-chat-retry" disabled={sending} onClick={() => onRetry(message.text, message.client_id)}>Thử lại</button></ChatMessage>}
      </Fragment>
    })}
    {pending && !messages.some(m => m.client_id === pending.client_id) && <ChatMessage role={staffView ? 'staff' : 'user'} label={pending.failed ? 'Chưa xác nhận gửi' : 'Đang gửi…'}><p>{pending.text}</p>{pending.failed && <button className="hp-chat-retry" disabled={sending} onClick={() => onRetry(pending.text,pending.client_id)}>Thử lại</button>}</ChatMessage>}
  </div>
}
