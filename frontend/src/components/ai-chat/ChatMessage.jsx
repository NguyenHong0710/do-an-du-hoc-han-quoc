export default function ChatMessage({ role = 'assistant', label, children, unsent = false, continued = false }) {
  return <article className={'hp-ai-message hp-ai-message--' + role + (continued ? ' hp-ai-message--continued' : '')}>
    <span className={'hp-ai-message-label' + (continued ? ' hp-ai-sr-only' : '')}>{label || (role === 'user' ? 'Bạn' : 'Trợ lý HP')}{unsent && <span> · Chưa gửi</span>}</span>
    <div className="hp-ai-message-body">{children}</div>
  </article>
}
