import { useState } from 'react'
import ServiceContent from './ServiceContent.jsx'

const presentation = {
  'du-hoc-han-quoc': { theme: 'study', label: 'LỰA CHỌN LỘ TRÌNH HỌC TẬP' },
  'dao-tao-tieng-han-online-offline': { theme: 'language', label: 'CHUẨN BỊ NỀN TẢNG NGÔN NGỮ' },
  'chuyen-doi-visa-tai-han-quoc': { theme: 'visa', label: 'ĐỊNH HƯỚNG SAU TỐT NGHIỆP' },
  'dich-vu-ho-tro-khac': { theme: 'support', label: 'CHƯƠNG TRÌNH HỖ TRỢ HỌC VIÊN' },
}

// Presentation groups only: preserve the source order, including every inline image.
function topics(value) {
  const groups = []
  for (const line of value.replace(/\r\n?/g, '\n').split('\n')) {
    if (/^##\s+/.test(line) || groups.length === 0) groups.push([])
    groups.at(-1).push(line)
  }
  return groups.map(lines => lines.join('\n')).filter(text => text.trim())
}

export default function ServiceEditorialSection({ service, index }) {
  const [failedUrl, setFailedUrl] = useState(null)
  const hasImage = service.hinh_anh_url && failedUrl !== service.hinh_anh_url
  const { theme, label } = presentation[service.duong_dan] || { theme: 'support', label: 'DỊCH VỤ CỦA HP' }
  const titleId = 'service-title-' + service.id
  return <section id={'dich-vu-' + service.duong_dan} aria-labelledby={titleId}
    className={'hp-service-section service-editorial service-editorial--' + theme + (hasImage ? ' has-image' : '') + (index % 2 ? ' is-reversed' : '')}>
    <div className="hp-services-container">
      <div className="service-editorial-intro">
        {hasImage && <div className="hp-service-photo"><img src={service.hinh_anh_url} alt={service.ten_dich_vu} loading="lazy" decoding="async" onError={() => setFailedUrl(service.hinh_anh_url)} /></div>}
        <div className="hp-service-copy">
          <header><p className="service-section-label"><span aria-hidden="true">{String(index + 1).padStart(2, '0')}</span>{label}</p><h2 id={titleId}>{service.ten_dich_vu}</h2></header>
          {service.tom_tat?.trim() && <p className="hp-service-summary">{service.tom_tat}</p>}
        </div>
      </div>
      <div className="service-topic-grid">{topics(service.noi_dung || '').map((topic, i) => <div className={'service-topic' + (/^##\s+/.test(topic) ? '' : ' service-topic--preamble')} key={i}>
        <span className="service-topic-index" aria-hidden="true">{String(i + 1).padStart(2, '0')}</span>
        <ServiceContent value={topic} imageUrls={service.anh_noi_dung || {}} />
      </div>)}</div>
    </div>
  </section>
}