import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import './services.css'

export default function PublicServiceList() {
  const [state, setState] = useState({ status: 'loading', items: [] })
  useEffect(() => { const c = new AbortController(); api.get('/public/dich-vu', { signal: c.signal }).then(({ data }) => setState({ status: 'ready', items: data.data.items })).catch(() => { if (!c.signal.aborted) setState({ status: 'error', items: [] }) }); return () => c.abort() }, [])
  return <section className="hp-services">
    <header className="service-intro">
      <p className="service-eyebrow">HP · DỊCH VỤ</p>
      <h1>Dịch vụ của HP</h1>
      <p className="service-lead">Tìm hiểu các dịch vụ của HP để chuẩn bị cho hành trình học tập tại Hàn Quốc.</p>
    </header>
    {state.status === 'loading' ? <p role="status">Đang tải dịch vụ…</p>
      : state.status === 'error' ? <p role="alert">Chưa tải được dịch vụ. Vui lòng thử lại sau.</p>
        : !state.items.length ? <p className="text-muted">Dịch vụ đang được cập nhật.</p>
          : <div className="service-grid">{state.items.map((item, index) => <article className="service-card" key={item.id}>
            <span className="service-number" aria-hidden="true">{String(index + 1).padStart(2, '0')}</span>
            <h2><Link to={`/dich-vu/${item.duong_dan}`}>{item.ten_dich_vu}</Link></h2>
            <p>{item.tom_tat || item.noi_dung.slice(0, 180)}</p>
            <Link className="service-link" to={`/dich-vu/${item.duong_dan}`} aria-label={`Xem chi tiết: ${item.ten_dich_vu}`}>Xem chi tiết →</Link>
          </article>)}</div>}
    <aside className="service-contact">
      <div><h2>Bạn cần trao đổi thêm?</h2><p>Liên hệ HP để chia sẻ nhu cầu và tìm hiểu dịch vụ phù hợp.</p></div>
      <Link to="/lien-he">Liên hệ tư vấn</Link>
    </aside>
  </section>
}
