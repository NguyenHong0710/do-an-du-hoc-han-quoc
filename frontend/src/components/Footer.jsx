import { Link } from 'react-router-dom'
import './footer.css'

const quickLinks = [['/', 'Trang chủ'], ['/gioi-thieu', 'Giới thiệu'], ['/truong-hoc', 'Trường học'], ['/dich-vu', 'Dịch vụ'], ['/tin-tuc', 'Tin tức'], ['/lien-he', 'Liên hệ']]

function FooterIcon({ name }) {
  const paths = {
    phone: 'M7 3H4a1 1 0 0 0-1 1c0 9 8 17 17 17a1 1 0 0 0 1-1v-3l-5-2-2 2a15 15 0 0 1-7-7l2-2-2-5Z',
    pin: 'M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0ZM15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
  }
  return <svg className="hp-footer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name]} /></svg>
}

export default function Footer() {
  return <footer className="hp-footer">
    <div className="container">
      <div className="hp-footer-main">
        <div className="hp-footer-brand">
          <div className="hp-footer-identity">
            <Link to="/" aria-label="HP — Trang chủ"><img src="/hp-logo.png" width="2000" height="2000" alt="Logo Trung tâm du học HP" /></Link>
            <div><p className="hp-footer-company">CÔNG TY DU HỌC HÀN QUỐC HP</p><p lang="ko">HP 한국유학센터</p></div>
          </div>
          <p>Đồng hành cùng học sinh tại Việt Nam và Hàn Quốc.</p>
          <span className="hp-footer-domain">trungtamduhochp.com</span>
        </div>
        <nav aria-labelledby="hp-footer-quick"><h2 id="hp-footer-quick">Liên kết nhanh</h2><ul>{quickLinks.map(([path, label]) => <li key={path}><Link to={path}>{label}</Link></li>)}</ul></nav>
        <nav aria-labelledby="hp-footer-support"><h2 id="hp-footer-support">Hỗ trợ</h2><ul><li><Link to="/lien-he">Đăng ký tư vấn</Link></li><li><Link to="/dang-nhap">Đăng nhập</Link></li><li><Link to="/dang-ky">Đăng ký tài khoản</Link></li></ul></nav>
        <div className="hp-footer-contact">
          <h2>Thông tin liên hệ</h2>
          <div className="hp-footer-phone"><FooterIcon name="phone" /><div><p>Điện thoại Việt Nam</p><div className="hp-footer-numbers"><span className="hp-footer-phone-value">(+84) 399 993 602</span><span className="hp-footer-phone-value">(+84) 969 839 841</span></div><p className="hp-footer-phone-note">Kết nối với HP để trao đổi về nhu cầu tư vấn và hỗ trợ.</p></div></div>
          <div className="hp-footer-offices">
            <div className="hp-footer-office"><FooterIcon name="pin" /><div><h3>Việt Nam · Hải Phòng</h3><address>TDP Tân Dương 1, phường Thủy Nguyên, Hải Phòng</address></div></div>
            <div className="hp-footer-office"><FooterIcon name="pin" /><div><h3>Văn phòng Nghệ An</h3><address>Số 175, đường 1/9, thôn 5A, xã Đại Đồng, Nghệ An</address></div></div>
            <div className="hp-footer-office"><FooterIcon name="pin" /><div><h3>Hàn Quốc · Daegu</h3><address>Room 406, Daegu Business Center,{' '}4F, 7 Dalgubeol-daero 251-an-gil,{' '}Dalseo-gu, Daegu, Korea</address></div></div>
          </div>
        </div>
      </div>
      <div className="hp-footer-bottom"><span>HP · Tư vấn & hỗ trợ du học Hàn Quốc</span><span>Việt Nam <span aria-hidden="true">↔</span> Hàn Quốc</span></div>
    </div>
  </footer>
}
