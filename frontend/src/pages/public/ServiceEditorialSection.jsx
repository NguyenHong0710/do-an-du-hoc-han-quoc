import { useState } from 'react'
import ServiceContent from './ServiceContent.jsx'
import ServiceIcon from './ServiceIcon.jsx'
import { servicePageMedia, serviceThemes } from './servicePageMedia.js'

// Presentation groups only: preserve every source line, including inline images.
function topics(value) {
  const groups = []
  for (const line of value.replace(/\r\n?/g, '\n').split('\n')) {
    if (/^##\s+/.test(line) || groups.length === 0) groups.push([])
    groups.at(-1).push(line)
  }
  return groups.map(lines => lines.join('\n')).filter(text => text.trim())
}
export default function ServiceEditorialSection({ service, index }) {
  const [failedUrls, setFailedUrls] = useState([])
  const media = servicePageMedia[service.duong_dan]
  const imageUrl = [service.hinh_anh_url, media?.src].find(url => url && !failedUrls.includes(url))
  const theme = serviceThemes[service.duong_dan] || 'general'
  const titleId = 'service-title-' + service.id
  const codes = theme === 'visa' ? ['D10', 'E7', 'F2R'].filter(code => new RegExp('\\b' + code + '\\b').test(service.noi_dung || '')) : []
  return <section id={'dich-vu-' + service.duong_dan} aria-labelledby={titleId}
    className={'hp-service-section service-editorial service-editorial--' + theme + (imageUrl ? ' has-image' : '')}>
    <div className="hp-services-container service-section-layout">
      <div className="hp-service-copy">
        <div className="service-section-intro">
          <header className="service-section-heading">
            <span className="service-section-number" aria-hidden="true">{String(index + 1).padStart(2, '0')}</span>
            <h2 id={titleId}>{service.ten_dich_vu}</h2>
          </header>
          {service.tom_tat?.trim() && <p className="hp-service-summary">{service.tom_tat}</p>}
          {codes.length > 0 && <div className="service-visa-codes" aria-label="Các diện visa hiện có">{codes.map(code => <span key={code}><ServiceIcon name={code === 'D10' ? 'document' : code === 'E7' ? 'work' : 'visa'} /><strong>{code}</strong></span>)}</div>}
        </div>
        <div className="service-topic-grid">{topics(service.noi_dung || '').map((topic, i) => <div className={'service-topic' + (/^##\s+/.test(topic) ? '' : ' service-topic--preamble')} key={i}>
          {theme === 'support' && <ServiceIcon name={['plane', 'work', 'document', 'phone'][i] || 'support'} />}
          <ServiceContent value={topic} imageUrls={service.anh_noi_dung || {}} emphasizeCodes separateProgramLabels={theme === 'study' && i === 0} />
        </div>)}</div>
      </div>
      {imageUrl && <figure className="hp-service-photo"><img src={imageUrl}
        alt={imageUrl === service.hinh_anh_url ? service.ten_dich_vu : media.alt}
        loading="lazy" decoding="async" onError={() => setFailedUrls(urls => [...urls, imageUrl])} /></figure>}
    </div>
  </section>
}
