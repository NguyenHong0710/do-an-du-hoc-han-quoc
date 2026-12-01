import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import ServiceEditorialSection from './ServiceEditorialSection.jsx'
import ServiceIcon from './ServiceIcon.jsx'
import { servicePageMedia, serviceThemes } from './servicePageMedia.js'
import './services.css'
import './services-editorial.css'

export default function PublicServiceList() {
  const [state, setState] = useState({ status: 'loading', items: [] })
  const [revision, setRevision] = useState(0)
  const [heroFailed, setHeroFailed] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    api.get('/public/dich-vu', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setState({ status: 'ready', items: data.data.items }) })
      .catch(() => { if (!controller.signal.aborted) setState({ status: 'error', items: [] }) })
    return () => controller.abort()
  }, [revision])
  return <div className="hp-services hp-services--editorial">
    <div className="service-hero"><div className="hp-services-container service-hero-grid">
      <header className="service-intro">
        <p className="service-eyebrow">TRUNG TÂM DU HỌC HÀN QUỐC HP</p>
        <h1>Dịch vụ của <span>HP</span></h1>
        <p className="service-lead">Tìm hiểu các dịch vụ của HP để chuẩn bị cho hành trình học tập và cuộc sống tại Hàn Quốc.</p>
        <div className="service-hero-actions">
          <Link className="service-primary-link" to="/lien-he">Đăng ký tư vấn <span aria-hidden="true">→</span></Link>
          <Link className="service-secondary-link" to="/lien-he">Liên hệ ngay</Link>
        </div>
        <p className="service-hero-note">Đồng hành cùng bạn trên hành trình du học.</p>
      </header>
      {!heroFailed && <div className="service-hero-photo"><img src={servicePageMedia.hero.src} alt={servicePageMedia.hero.alt} fetchPriority="high" onError={() => setHeroFailed(true)} /></div>}
    </div></div>
    {state.status === 'ready' && state.items.length > 0 && <div className="hp-services-container service-discover">
      <h2>Khám phá các dịch vụ tại HP</h2>
      <nav className="service-jump-links" aria-label="Các dịch vụ của HP">
        {state.items.map(item => <a key={item.id} href={'#dich-vu-' + item.duong_dan}>
          <ServiceIcon name={serviceThemes[item.duong_dan]} />
          <span className="service-nav-title">{item.ten_dich_vu}</span>
          {item.tom_tat && <span className="service-nav-summary">{item.tom_tat}</span>}
          <span className="service-nav-more">Khám phá dịch vụ <span aria-hidden="true">→</span></span>
        </a>)}
      </nav>
    </div>}
    {state.status === 'loading' ? <div className="hp-services-container"><p className="service-state" role="status">Đang tải dịch vụ…</p></div>
      : state.status === 'error' ? <div className="hp-services-container"><div className="service-state" role="alert"><p>Chưa tải được dịch vụ. Vui lòng thử lại.</p><button className="btn btn-outline-primary" onClick={() => { setState({ status: 'loading', items: [] }); setRevision(v => v + 1) }}>Thử lại</button></div></div>
        : !state.items.length ? <div className="hp-services-container"><p className="service-state">Dịch vụ đang được cập nhật.</p></div>
          : <div className="service-sections">{state.items.map((item, index) => <ServiceEditorialSection key={item.id} service={item} index={index} />)}</div>}
    <div className="service-consultation-wrap"><div className="hp-services-container">
      <aside className="service-contact" aria-labelledby="service-contact-title">
        <ServiceIcon name="plane" />
        <div><h2 id="service-contact-title">Hành trình du học Hàn Quốc cùng HP</h2><p>Chia sẻ nhu cầu của bạn để cùng HP tìm hướng đi phù hợp.</p></div>
        <Link to="/lien-he">Đăng ký tư vấn <span aria-hidden="true">→</span></Link>
      </aside>
    </div></div>
  </div>
}
