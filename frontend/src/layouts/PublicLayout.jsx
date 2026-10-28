import { Outlet, useLocation } from 'react-router-dom'
import { useEffect } from 'react'
import Header from '../components/Header.jsx'
import Footer from '../components/Footer.jsx'
import DossierNavigation from '../components/DossierNavigation.jsx'

export default function PublicLayout() {
  const { pathname } = useLocation()
  useEffect(() => { window.scrollTo(0, 0) }, [pathname])

  return <div className="site-shell">
    <a href="#main-content" className="skip-link">Chuyển đến nội dung chính</a>
    <Header />
    <DossierNavigation />
    <main id="main-content" tabIndex={-1}><Outlet /></main>
    <Footer />
  </div>
}
