export default function ChatMessage({ role = 'assistant', label, children, unsent = false }) {
  return <article className={'hp-ai-message hp-ai-message--' + role}>
    <span className="hp-ai-message-label">{label || (role === 'user' ? 'Bạn' : 'Trợ lý HP')}{unsent && <span> · Chưa gửi</span>}</span>
    <div className="hp-ai-message-body">{children}</div>
  </article>
}
