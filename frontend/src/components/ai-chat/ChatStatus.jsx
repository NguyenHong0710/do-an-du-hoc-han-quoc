// Presentation only. No connection state is simulated in Step 01.
export default function ChatStatus({ status = 'disconnected' }) {
  const labels = {
    disconnected: 'Chưa kết nối AI',
    ready: 'Sẵn sàng hỗ trợ',
    replying: 'AI đang trả lời…',
    error: 'Chưa nhận được phản hồi. Vui lòng thử lại.',
  }
  return <p className={'hp-ai-status hp-ai-status--' + status} role="status"><span aria-hidden="true"/>{labels[status] || labels.disconnected}</p>
}
