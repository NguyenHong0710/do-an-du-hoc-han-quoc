import { ManagementTitleContext } from '../components/ManagementTitleContext.js'
import { Outlet, useLocation } from 'react-router-dom'
import { lazy, Suspense, useEffect, useState } from 'react'
import Header from '../components/Header.jsx'
import Footer from '../components/Footer.jsx'
import DossierNavigation from '../components/DossierNavigation.jsx'
import { useAuth } from '../components/AuthContext.js'
import './public-shell.css'

const HpAiChat = lazy(() => import('../components/ai-chat/HpAiChat.jsx'))
const chatPublicRoutes = ['/', '/gioi-thieu', '/truong-hoc', '/so-sanh-truong', '/dich-vu', '/tin-tuc', '/lien-he']

export default function PublicLayout() {
  const { pathname } = useLocation()
  const { user } = useAuth()
  const workspaceBase = user?.role === 'STAFF' ? '/staff' : user?.role === 'STUDENT' ? '/hoc-sinh' : null
  const isWorkspace = workspaceBase && (pathname === workspaceBase || pathname.startsWith(workspaceBase + '/'))
  const studentOverview = user?.role === 'STUDENT' && pathname.replace(/\/$/, '') === '/hoc-sinh'
  const [titleTarget, setTitleTarget] = useState(null)
  const managementPage = isWorkspace && pathname.replace(/\/$/, '') !== workspaceBase
  useEffect(() => { window.scrollTo(0, 0) }, [pathname])

  return <ManagementTitleContext.Provider value={managementPage ? titleTarget : null}><div className={`site-shell hp-public-shell${pathname === '/' ? ' hp-home-shell' : ''}${isWorkspace ? ' hp-workspace-shell' : ''}${managementPage ? ' management-workspace' : ''}${studentOverview ? ' student-overview-shell' : ''}`}>
    <a href="#main-content" className="skip-link">Chuyển đến nội dung chính</a>
    <Header />
    <DossierNavigation />
    {managementPage && <header className="container management-workspace-header"><div className="management-title-slot" ref={setTitleTarget} /></header>}
    <main id="main-content" tabIndex={-1}><Outlet /></main>
    <Footer />
    {!['ADMIN', 'STAFF'].includes(user?.role) && chatPublicRoutes.some(route => pathname === route || (route !== '/' && pathname.startsWith(route + '/'))) && <Suspense fallback={null}><HpAiChat key={pathname}/></Suspense>}
  </div></ManagementTitleContext.Provider>
}
