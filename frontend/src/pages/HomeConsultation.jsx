import { Link } from 'react-router-dom'

// The optional action is an integration point; without it the existing contact route is preserved.
export default function HomeConsultation({ onConsult }) {
  const label = <>Đăng ký tư vấn <span aria-hidden="true">↗</span></>
  return <section className="hp-consultation" aria-labelledby="hp-consultation-title">
    <div className="container hp-consultation-inner"><div><p className="hp-kicker">CHƯƠNG TIẾP THEO BẮT ĐẦU TỪ BẠN</p><h2 id="hp-consultation-title">Hẹn bạn, <em>ở hành trình mới.</em></h2><p>Bạn đang ở bước nào? Hãy kể HP nghe về dự định du học của bạn.</p><div className="hp-cta-destinations" aria-hidden="true"><span>VIỆT NAM</span><span>↗</span><span>HÀN QUỐC</span></div></div><div className="hp-consultation-action">{onConsult ? <button type="button" className="hp-cta" onClick={onConsult}>{label}</button> : <Link className="hp-cta" to="/lien-he">{label}</Link>}<small>Trao đổi để tìm hướng đi phù hợp.</small></div></div>
  </section>
}
