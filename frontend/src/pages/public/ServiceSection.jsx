import { useState } from 'react'
import ServiceContent from './ServiceContent.jsx'
import './services.css'
export default function ServiceSection({ service, index = 0, preview = false }) {
  const [failedUrl, setFailedUrl] = useState(null)
  const hasImage = service.hinh_anh_url && failedUrl !== service.hinh_anh_url
  const titleId = (preview ? 'preview-' : '') + 'service-title-' + (service.id || 'new')
  return <section id={preview ? undefined : 'dich-vu-' + service.duong_dan} aria-labelledby={titleId}
    className={'hp-service-section' + (hasImage ? ' has-image' : '') + (index % 2 ? ' is-reversed' : '')}>
    {hasImage && <div className="hp-service-photo"><img src={service.hinh_anh_url} alt={service.ten_dich_vu} loading="lazy" onError={() => setFailedUrl(service.hinh_anh_url)} /></div>}
    <div className="hp-service-copy">
      <header><span className="hp-service-number" aria-hidden="true">{String(index + 1).padStart(2, '0')}</span><h2 id={titleId}>{service.ten_dich_vu}</h2></header>
      {service.tom_tat?.trim() && <p className="hp-service-summary">{service.tom_tat}</p>}
      <ServiceContent value={service.noi_dung || ''} imageUrls={service.anh_noi_dung || {}} />
    </div>
  </section>
}
