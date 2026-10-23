import { Link } from 'react-router-dom'
import { homeContent } from './homeContent.js'

function OfferIcon() {
  return <svg className="hp-offer-icon" viewBox="-2 -2 32 32" aria-hidden="true" fill="currentColor"><g transform="rotate(45 14 14)"><rect x="3" y="3" width="10" height="10" rx="3" /><rect x="15" y="3" width="10" height="10" rx="3" /><rect x="3" y="15" width="10" height="10" rx="3" /><rect x="15" y="15" width="10" height="10" rx="3" /></g></svg>
}

export default function HomeScholarships() {
  return <section className="hp-section hp-opportunities" aria-labelledby="hp-scholarships-title"><div className="container">
    <h2 id="hp-scholarships-title">HỌC BỔNG & ƯU ĐÃI ĐẶC BIỆT TỪ HP!</h2>
    <div className="hp-offer-orbit">{homeContent.scholarships.items.map(offer => <article key={offer.id} className={`hp-offer-card hp-offer-${offer.id}`}><h3><OfferIcon /><span>{offer.title}</span></h3><p>{offer.before}{offer.amount && <strong>{offer.amount}</strong>}{offer.after}</p></article>)}</div>
    <div className="hp-offer-source"><p>{homeContent.scholarships.notice}</p><Link className="hp-text-link" to="/lien-he">Xác nhận ưu đãi với HP <span aria-hidden="true">↗</span></Link></div>
  </div></section>
}
