import { Link } from 'react-router-dom'

export default function Placeholder({ title }) {
  return <section className="container state-page"><p className="eyebrow">KHÁM PHÁ HANUL</p><h1>{title}</h1><p className="text-muted my-4">Nội dung đang được chuẩn bị. Hẹn gặp bạn tại đây trong thời gian tới.</p><Link to="/" className="btn btn-primary">Về trang chủ <span className="ms-2" aria-hidden="true">→</span></Link></section>
}
