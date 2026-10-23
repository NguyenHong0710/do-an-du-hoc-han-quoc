import { Link } from 'react-router-dom'
import './footer.css'

const quickLinks = [['/', 'Trang chủ'], ['/gioi-thieu', 'Giới thiệu'], ['/truong-hoc', 'Trường học'], ['/dich-vu', 'Dịch vụ'], ['/tin-tuc', 'Tin tức'], ['/lien-he', 'Liên hệ']]

export default function Footer() {
  return <footer className="hp-footer">
    <div className="container">
      <div className="hp-footer-main">
        <div className="hp-footer-brand">
          <Link to="/" aria-label="HP — Trang chủ"><img src="/hp-logo.png" width="2000" height="2000" alt="Logo Trung tâm du học HP" /></Link>
          <p className="hp-footer-company">CÔNG TY DU HỌC HÀN QUỐC HP</p>
          <p lang="ko">HP 한국유학센터</p>
          <p>Đồng hành cùng học sinh tại Việt Nam và Hàn Quốc.</p>
          <span className="hp-footer-domain">trungtamduhochp.com</span>
        </div>
        <nav aria-labelledby="hp-footer-quick"><h2 id="hp-footer-quick">Liên kết nhanh</h2><ul>{quickLinks.map(([path, label]) => <li key={path}><Link to={path}>{label}</Link></li>)}</ul></nav>
        <nav aria-labelledby="hp-footer-support"><h2 id="hp-footer-support">Hỗ trợ</h2><ul><li><Link to="/lien-he">Đăng ký tư vấn</Link></li><li><Link to="/dang-nhap">Đăng nhập</Link></li><li><Link to="/dang-ky">Đăng ký tài khoản</Link></li></ul></nav>
        <div className="hp-footer-phone"><h2>Thông tin liên hệ</h2><p>Điện thoại Việt Nam</p><span className="hp-footer-phone-value">(+84) 399 993 602</span><span className="hp-footer-phone-value">(+84) 969 839 841</span><p className="hp-footer-phone-note">Kết nối với HP để trao đổi về nhu cầu tư vấn và hỗ trợ.</p></div>
      </div>
      <div className="hp-footer-offices">
        <div><h2>Việt Nam · Hải Phòng</h2><address>TDP Tân Dương 1, phường Thủy Nguyên, Hải Phòng</address></div>
        <div><h2>Văn phòng Nghệ An</h2><address>Số 175, đường 1/9, thôn 5A, xã Đại Đồng, Nghệ An</address></div>
        <div><h2>Hàn Quốc · Daegu</h2><address>Room 406, Daegu Business Center,<br />4F, 7 Dalgubeol-daero 251-an-gil,<br />Dalseo-gu, Daegu, Korea</address></div>
      </div>
      <div className="hp-footer-bottom"><span>HP · Tư vấn & hỗ trợ du học Hàn Quốc</span><span>Việt Nam <span aria-hidden="true">↔</span> Hàn Quốc</span></div>
    </div>
  </footer>
}
