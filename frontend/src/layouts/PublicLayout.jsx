import { Link, Outlet, useLocation } from 'react-router-dom'
import { useEffect } from 'react'
import Header from '../components/Header.jsx'

export default function PublicLayout() {
  const { pathname } = useLocation()
  useEffect(() => { window.scrollTo(0, 0) }, [pathname])

  return <div className="site-shell">
    <a href="#main-content" className="skip-link">Chuyển đến nội dung chính</a>
    <Header />
    <main id="main-content" tabIndex={-1}><Outlet /></main>
    <footer className="site-footer"><div className="container d-flex flex-wrap align-items-center justify-content-between gap-3"><div className="footer-brand"><img className="footer-logo" src="/hp-logo.png" width="2000" height="2000" alt="Logo chính thức Trung tâm du học HP" /><div><strong>HP - Du học Hàn Quốc</strong><p className="mb-0">Cùng bạn viết tiếp hành trình tại Hàn Quốc.</p></div></div><div className="footer-links"><Link to="/lien-he">Liên hệ</Link><span>Đồ án website du học Hàn Quốc</span></div></div></footer>
  </div>
}
