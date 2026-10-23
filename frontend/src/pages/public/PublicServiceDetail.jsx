import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import './services.css'

export default function PublicServiceDetail() {
  const { slug } = useParams(); const [state, setState] = useState({ slug: null, status: 'loading', item: null })
  useEffect(() => { const c = new AbortController(); api.get(`/public/dich-vu/${slug}`, { signal: c.signal }).then(({ data }) => { if (!c.signal.aborted) setState({ slug, status: 'ready', item: data.data }) }).catch((e) => { if (!c.signal.aborted) setState({ slug, status: e.response?.status === 404 ? 'empty' : 'error', item: null }) }); return () => c.abort() }, [slug])
  if (state.slug !== slug || state.status === 'loading') return <section className="hp-services"><p role="status">Đang tải dịch vụ…</p></section>
  if (state.status === 'error') return <section className="hp-services"><h1>Chưa tải được dịch vụ</h1><p role="alert">Vui lòng thử lại sau.</p><Link className="service-back" to="/dich-vu">Về danh sách dịch vụ</Link></section>
  if (state.status === 'empty') return <section className="hp-services"><h1>Không tìm thấy dịch vụ</h1><p className="text-muted">Dịch vụ chưa được công khai hoặc không tồn tại.</p><Link className="service-back" to="/dich-vu">Về danh sách dịch vụ</Link></section>
  const paragraphs = state.item.noi_dung.split(/\r?\n(?:[ \t]*\r?\n)+/).filter((part) => part.trim())
  return <article className="hp-services service-detail">
    <Link className="service-back" to="/dich-vu">← Danh sách dịch vụ</Link>
    <header><p className="service-eyebrow">HP · DỊCH VỤ</p><h1>{state.item.ten_dich_vu}</h1>{state.item.tom_tat && <p className="service-lead">{state.item.tom_tat}</p>}</header>
    <div className="service-body">{paragraphs.map((paragraph, index) => <p key={index}>{paragraph}</p>)}</div>
    <aside className="service-contact">
      <div><h2>Bạn cần trao đổi thêm?</h2><p>Liên hệ HP để chia sẻ nhu cầu và tìm hiểu dịch vụ phù hợp.</p></div>
      <Link to="/lien-he">Liên hệ tư vấn</Link>
    </aside>
  </article>
}
