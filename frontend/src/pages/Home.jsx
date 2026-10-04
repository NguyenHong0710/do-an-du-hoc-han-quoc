import { Link } from 'react-router-dom'
import SeoulIllustration from '../assets/SeoulIllustration.jsx'
import HomeBanners from '../components/HomeBanners.jsx'

const steps = [
  ['01', 'Khám phá điểm đến', 'Tìm hiểu môi trường học tập, văn hóa và cuộc sống tại Hàn Quốc.'],
  ['02', 'Chuẩn bị hành trang', 'Định hình mục tiêu học tập và chuẩn bị cho chặng đường phía trước.'],
  ['03', 'Kết nối tương lai', 'Bắt đầu hành trình mới với một định hướng rõ ràng cho chính mình.'],
]

export default function Home() {
  return <>
    <HomeBanners />
    <section className="home-hero"><div className="container"><div className="row align-items-center g-5">
      <div className="col-lg-6 hero-copy"><p className="eyebrow"><span className="tiny-line" /> XIN CHÀO, MỘT HÀNH TRÌNH MỚI</p><h1>Từ ước mơ,<br />đến <em>Hàn Quốc.</em></h1><p className="hero-description">Một điểm đến mới. Ngàn cơ hội phía trước.<br className="d-none d-xl-block" /> HP đồng hành cùng bạn trên hành trình tìm hiểu và chuẩn bị du học Hàn Quốc.</p><div className="d-flex flex-wrap gap-3"><a className="btn btn-primary btn-lg" href="#hanh-trinh">Khám phá hành trình <span className="ms-3" aria-hidden="true">→</span></a><Link className="btn btn-outline-primary btn-lg" to="/dang-nhap">Không gian của bạn</Link></div><div className="hero-note"><span aria-hidden="true">✦</span><span>Mỗi hành trình lớn đều bắt đầu từ một bước nhỏ.</span></div></div>
      <div className="col-lg-6"><div className="hero-art"><div className="art-label">SEOUL, SOUTH KOREA <span>서울</span></div><SeoulIllustration label="Minh họa Seoul với tháp Namsan, mái nhà truyền thống và những ngọn núi" /><div className="art-caption"><span className="caption-icon" aria-hidden="true">↗</span><span><small>HÀNH TRÌNH CỦA BẠN</small><strong>Bắt đầu từ hôm nay</strong></span><span className="caption-star" aria-hidden="true">✦</span></div></div></div>
    </div></div></section>
    <section className="journey-section" id="hanh-trinh"><div className="container"><div className="section-heading"><div><p className="eyebrow">TỪNG BƯỚC, CÙNG BẠN</p><h2>Sẵn sàng cho một chương mới</h2></div><p>Một hành trình có định hướng,<br />một tương lai do bạn lựa chọn.</p></div><div className="row g-4">{steps.map(([number, title, text]) => <div className="col-md-4" key={number}><article className="journey-card"><span className="step-number">{number}</span><h3>{title}</h3><p>{text}</p></article></div>)}</div></div></section>
  </>
}
