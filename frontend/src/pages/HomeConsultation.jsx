import { Link } from 'react-router-dom'

// The optional action is an integration point; without it the existing contact route is preserved.
export default function HomeConsultation({ onConsult }) {
  const label = <>Đăng ký tư vấn <span aria-hidden="true">↗</span></>
  return <section className="hp-consultation" aria-labelledby="hp-consultation-title">
    <svg className="hp-cta-route" viewBox="0 0 1440 360" preserveAspectRatio="xMidYMid slice" fill="none" aria-hidden="true"><path d="M-50 320C280 30 730 420 1100 110S1430 10 1510 70" /><path d="M-50 340C300 50 730 440 1110 130S1430 30 1510 90" /><circle cx="240" cy="195" r="7" /><circle cx="1100" cy="110" r="7" /></svg>
    <div className="container hp-consultation-inner"><div><p className="hp-kicker">CHƯƠNG TIẾP THEO BẮT ĐẦU TỪ BẠN</p><h2 id="hp-consultation-title">Hẹn bạn,<br />{' '}<em>ở hành trình mới.</em></h2><div className="hp-cta-destinations" aria-hidden="true"><span>VIỆT NAM</span><span>↗</span><span>HÀN QUỐC</span></div></div><div className="hp-consultation-action"><p>Bạn đang ở bước nào?<br />{' '}Hãy kể HP nghe về dự định du học của bạn.</p>{onConsult ? <button type="button" className="hp-cta" onClick={onConsult}>{label}</button> : <Link className="hp-cta" to="/lien-he">{label}</Link>}<small>Trao đổi để tìm hướng đi phù hợp.</small></div></div>
  </section>
}
