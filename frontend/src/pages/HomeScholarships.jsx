import { homeContent } from './homeContent.js'
import { homeMedia } from './homeMedia.js'

function OfferIcon({ name }) {
  const shapes = {
    registration: <><rect x="3" y="5" width="24" height="18" rx="4" /><path d="M7 9h2m12 10h2M7 19h2m12-10h2" /><circle cx="15" cy="14" r="4" /></>,
    gpa: <path d="m2 11 13-6 13 6-13 6-13-6Zm5 3v7c5 4 11 4 16 0v-7m5-3v10" />,
    topik: <><circle cx="15" cy="11" r="7" /><path d="m10 17-3 10 8-4 8 4-3-10m-5-10v8m-3-5 3-3 3 3" /></>,
    language: <path d="M15 7C11 4 6 4 3 5v19c4-1 8-1 12 2 4-3 8-3 12-2V5c-3-1-8-1-12 2Zm0 0v19M7 10h4m-4 5h4m8-5h4m-4 5h4" />,
    friend: <><circle cx="11" cy="10" r="4" /><path d="M3 25v-3a8 8 0 0 1 16 0v3M21 6a4 4 0 0 1 0 8m2 4a6 6 0 0 1 4 6" /></>,
    flight: <path d="m27 3-7 24-5-10-10-5L27 3ZM15 17l6-7M3 23l5-5m-1 9 4-4" />,
  }
  return <svg className="hp-offer-icon" viewBox="0 0 30 30" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">{shapes[name]}</svg>
}

function Offer({ offer }) {
  return <article className={'hp-offer-card hp-offer-' + offer.id}>
      <div className="hp-offer-heading">
        <span className="hp-offer-symbol"><OfferIcon name={offer.id} /></span>
        <div>{offer.id === 'registration' && <span className="hp-offer-badge">Nổi bật</span>}<h3>{offer.title}</h3></div>
      </div>
      <p className="hp-offer-copy">{offer.before}{offer.amount && <span className="hp-offer-value"><strong>{offer.amount}{offer.after === '.' && offer.after}</strong></span>}{offer.after !== '.' && offer.after}</p>
    </article>
}

export default function HomeScholarships() {
  const order = ['registration', 'gpa', 'topik', 'language', 'friend', 'flight']
  const offers = [...homeContent.scholarships.items].sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id))
  return <section className="hp-section hp-opportunities" aria-labelledby="hp-scholarships-title"><div className="container">
    <div className="hp-offer-intro">
      <p className="hp-kicker">03 / HỌC BỔNG &amp; ƯU ĐÃI</p>
      <h2 id="hp-scholarships-title">Đặc quyền dành riêng cho học viên HP</h2>
    </div>
    <div className="hp-offer-feature">
      <figure className="hp-offer-photo"><img src={homeMedia.scholarships.src} alt={homeMedia.scholarships.alt} loading="lazy" decoding="async" /></figure>
      {offers.filter(offer => offer.id === 'registration').map(offer => <Offer key={offer.id} offer={offer} />)}
    </div>
    <div className="hp-offer-orbit">{offers.filter(offer => offer.id !== 'registration').map(offer => <Offer key={offer.id} offer={offer} />)}</div>
  </div></section>
}
