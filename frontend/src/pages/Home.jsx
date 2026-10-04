import { Link } from 'react-router-dom'
import SeoulIllustration from '../assets/SeoulIllustration.jsx'
import HomeBanners from '../components/HomeBanners.jsx'
import AdminIcon from '../components/AdminIcon.jsx'
import './home.css'

// Company overview only; these groups are not the database service catalogue.
const supportAreas = [
  ['Tư vấn du học', 'Định hướng hệ học, trường và chương trình phù hợp với hồ sơ và mục tiêu của bạn.', 'staff'],
  ['Tiếng Hàn & TOPIK', 'Học tiếng Hàn, luyện TOPIK và chuẩn bị kỹ năng phỏng vấn trước khi du học.', 'students'],
  ['Hồ sơ & thủ tục', 'Hỗ trợ chuẩn bị, kiểm tra và hoàn thiện giấy tờ cần thiết trong quá trình làm hồ sơ.', 'folder'],
  ['Hỗ trợ tại Hàn Quốc', 'Tiếp tục đồng hành về trường học, hồ sơ và các thủ tục liên quan khi bạn cần.', 'home'],
]

// An introduction to HP's support, independent of the application workflow.
const journey = [
  ['Tư vấn & định hướng', 'Cùng trao đổi về mong muốn, năng lực và điều kiện của bạn.'],
  ['Lựa chọn trường/chương trình', 'Tìm hướng học tập phù hợp với hồ sơ và mục tiêu.'],
  ['Học tiếng & chuẩn bị hồ sơ', 'Xây dựng nền tảng ngôn ngữ và chuẩn bị giấy tờ cần thiết.'],
  ['Hoàn thiện thủ tục du học', 'Rà soát hồ sơ và chuẩn bị các thủ tục trước khi sang Hàn.'],
  ['Sang Hàn & tiếp tục đồng hành', 'Kết nối với HP khi cần hỗ trợ trong quá trình học tập tại Hàn Quốc.'],
]

export default function Home() {
  return <>
    <HomeBanners />
    <div className="hp-home">
      <section className="hp-section hp-intro" aria-labelledby="hp-intro-title">
        <div className="container hp-intro-grid">
          <div>
            <p className="eyebrow">CÔNG TY DU HỌC HÀN QUỐC HP</p>
            <h1 id="hp-intro-title">Đồng hành cùng bạn trên hành trình <span>du học Hàn Quốc</span></h1>
            <p>HP tư vấn và hỗ trợ học sinh từ định hướng, lựa chọn trường, học tiếng Hàn đến chuẩn bị hồ sơ và các thủ tục trước khi du học.</p>
            <p>Với hoạt động tại Việt Nam và Hàn Quốc, HP tiếp tục đồng hành khi bạn bắt đầu cuộc sống và học tập tại Hàn Quốc.</p>
            <Link className="btn btn-primary" to="/gioi-thieu">Tìm hiểu về HP <span aria-hidden="true">→</span></Link>
          </div>
          <figure className="hp-intro-visual">
            <div className="hp-visual-label"><span>VIỆT NAM ↔ HÀN QUỐC</span><span lang="ko">함께, HP</span></div>
            <SeoulIllustration label="Minh họa Seoul với tháp Namsan và kiến trúc truyền thống Hàn Quốc" />
            <figcaption><strong>Từ những bước đầu, đến cuộc sống tại Hàn.</strong><span lang="ko">HP 한국유학센터</span></figcaption>
          </figure>
        </div>
      </section>
      <section className="hp-section hp-support" aria-labelledby="hp-support-title">
        <div className="container">
          <div className="hp-section-heading"><div><p className="eyebrow">LĨNH VỰC HỖ TRỢ</p><h2 id="hp-support-title">HP đồng hành cùng bạn</h2></div><p>Sự chuẩn bị hôm nay là nền tảng cho hành trình học tập phía trước.</p></div>
          <div className="hp-support-grid">{supportAreas.map(([title, description, icon], index) => <article key={title}>
            <span className="hp-item-number" aria-hidden="true"><span>0{index + 1}</span><AdminIcon name={icon} /></span><h3>{title}</h3><p>{description}</p>
          </article>)}</div>
        </div>
      </section>
      {/* Add public school records here when the public API is available. */}
      <section className="hp-section hp-schools" aria-labelledby="hp-schools-title">
        <div className="container hp-feature-grid">
          <div><p className="eyebrow">MỘT ĐỊNH HƯỚNG PHÙ HỢP</p><h2 id="hp-schools-title">Khám phá các trường<br className="d-none d-md-block" /> Hàn Quốc</h2></div>
          <div><p>Mỗi lựa chọn trường là một bước định hình hành trình học tập. Cùng HP tìm hiểu môi trường, hệ học và chương trình phù hợp với mục tiêu của bạn.</p><Link className="hp-text-link" to="/truong-hoc">Xem các trường <span aria-hidden="true">→</span></Link></div>
        </div>
      </section>
      <section className="hp-section hp-journey" id="hanh-trinh" aria-labelledby="hp-journey-title">
        <div className="container">
          <div className="hp-section-heading"><div><p className="eyebrow">TỪNG BƯỚC, CÙNG HP</p><h2 id="hp-journey-title">Hành trình đồng hành</h2></div><p>Từ buổi trao đổi đầu tiên đến khi bạn học tập tại Hàn Quốc.</p></div>
          <ol className="hp-journey-list">{journey.map(([title, description], index) => <li key={title}>
            <span className="hp-journey-number" aria-hidden="true">0{index + 1}</span><h3>{title}</h3><p>{description}</p>
          </li>)}</ol>
        </div>
      </section>
      {/* These introductions do not substitute for future public service/news lists. */}
      <section className="hp-section hp-services" aria-labelledby="hp-services-title">
        <div className="container hp-feature-grid">
          <div><p className="eyebrow">HỖ TRỢ THEO NHU CẦU</p><h2 id="hp-services-title">Dịch vụ của HP</h2></div>
          <div><p>Từ chuẩn bị du học đến các thủ tục tại Hàn Quốc, HP cùng bạn tìm hướng hỗ trợ phù hợp. Nhu cầu chuyển trường, lên chuyên ngành hay chuyển đổi visa sẽ được xem xét theo từng trường hợp.</p><Link className="hp-text-link" to="/dich-vu">Xem dịch vụ <span aria-hidden="true">→</span></Link></div>
        </div>
      </section>
      <section className="hp-section hp-news" aria-labelledby="hp-news-title">
        <div className="container hp-feature-grid">
          <div><p className="eyebrow">GÓC THÔNG TIN</p><h2 id="hp-news-title">Tin tức & thông tin du học</h2></div>
          <div><p>Một nơi để tìm hiểu về du học, việc học tiếng Hàn và cuộc sống học sinh tại Hàn Quốc. Nội dung đang được HP chuẩn bị để bạn tiện theo dõi.</p><Link className="hp-text-link" to="/tin-tuc">Xem tất cả tin tức <span aria-hidden="true">→</span></Link></div>
        </div>
      </section>
      <section className="hp-section hp-consultation" aria-labelledby="hp-consultation-title">
        <div className="container hp-consultation-inner">
          <p className="eyebrow">BẮT ĐẦU TỪ MỘT CUỘC TRÒ CHUYỆN</p>
          <h2 id="hp-consultation-title">Bạn chưa biết hồ sơ của mình<br className="d-none d-md-block" /> phù hợp với trường nào?</h2>
          <p>HP sẽ cùng bạn xem xét thông tin, định hướng lộ trình và lựa chọn chương trình phù hợp.</p>
          <div className="hp-cta-actions"><Link className="btn btn-primary" to="/lien-he">Đăng ký tư vấn</Link><Link className="btn btn-outline-primary" to="/truong-hoc">Khám phá trường học</Link></div>
        </div>
      </section>
    </div>
  </>
}
