import { ManagementTitleContext } from '../components/ManagementTitleContext.js'
import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../components/AuthContext.js'
import AdminIcon from '../components/AdminIcon.jsx'
import DocumentNotifications from '../components/DocumentNotifications.jsx'
import LogoutButton from '../components/LogoutButton.jsx'
import { adminSections } from '../routes/adminSections.js'
import './admin.css'

export default function AdminLayout() {
  const { user, logout } = useAuth()
  const { pathname, key: locationKey } = useLocation()
  const navigate = useNavigate()
  const [openKey, setOpenKey] = useState(null)
  const open = openKey === locationKey
  const [busy, setBusy] = useState(false)
  const logoutPending = useRef(false)
  const menuButton = useRef(null)
  const accountMenu = useRef(null)
  const [titleTarget, setTitleTarget] = useState(null)
  const overview = pathname.replace(/\/$/, '') === '/admin'
  const currentSection = adminSections.find(({ path }) => pathname.replace(/\/$/, '') === `/admin${path ? `/${path}` : ''}` || (path && pathname.startsWith(`/admin/${path}/`)))

  useEffect(() => {
    window.scrollTo(0, 0)
    if (accountMenu.current) accountMenu.current.open = false
  }, [pathname])

  useEffect(() => {
    function closeAccount(event) { if (!accountMenu.current?.contains(event.target) && accountMenu.current) accountMenu.current.open = false }
    document.addEventListener('pointerdown', closeAccount)
    return () => document.removeEventListener('pointerdown', closeAccount)
  }, [])

  async function handleLogout() {
    if (logoutPending.current) return
    logoutPending.current = true
    setBusy(true)
    const notice = await logout()
    navigate('/dang-nhap', { replace: true, state: { notice } })
  }

  function closeMenu(event) {
    if (event.key === 'Escape' && accountMenu.current?.open) { accountMenu.current.open = false; accountMenu.current.querySelector('summary')?.focus() }
    if (event.key === 'Escape' && open) {
      setOpenKey(null)
      menuButton.current?.focus()
    }
  }

  return <ManagementTitleContext.Provider value={titleTarget}><div className={'admin-shell' + (overview ? ' admin-shell-overview' : ' management-layout')} onKeyDown={closeMenu}>
    <a className="skip-link" href="#admin-content">Chuyển đến nội dung quản trị</a>
    <aside id="admin-sidebar" className={`admin-sidebar ${open ? 'is-open' : ''}`} aria-label="Thanh bên quản trị">
      <Link className="admin-brand" to="/admin" onClick={() => setOpenKey(null)} aria-label="HP — Tổng quan quản trị">
        <img src="/hp-logo.png" width="2000" height="2000" alt="Logo chính thức Trung tâm du học HP" />
        <span>Du học Hàn Quốc<small>Trang quản trị</small></span>
      </Link>
      <p className="admin-nav-label">Quản lý</p>
      <nav className="admin-nav" aria-label="Điều hướng quản trị">
        {adminSections.map(({ path, title, icon }) => <NavLink key={path} to={`/admin${path ? `/${path}` : ''}`} end={path === ''} className={({ isActive }) => `admin-nav-link${isActive ? ' active' : ''}`} onClick={() => setOpenKey(null)}>
          <AdminIcon name={icon} /><span>{title}</span>
        </NavLink>)}
      </nav>
      <div className="admin-sidebar-bottom">
        <Link to="/" className="admin-nav-link"><AdminIcon name="home" /><span>Về trang chủ</span></Link>
        <LogoutButton className="admin-nav-link" busy={busy} onClick={handleLogout} busyLabel="Đang đăng xuất…" />
      </div>
    </aside>
    <header className="admin-topbar">
      <div className="admin-topbar-title">
        <button ref={menuButton} className="admin-menu-toggle" type="button" aria-label={open ? 'Đóng menu quản trị' : 'Mở menu quản trị'} aria-controls="admin-sidebar" aria-expanded={open} onClick={() => setOpenKey(open ? null : locationKey)}><AdminIcon name={open ? 'close' : 'menu'} /></button>
        <div><span className="admin-topbar-caption">Quản trị HP</span>{overview ? <h1>Tổng quan</h1> : <><div className="management-title-slot" ref={setTitleTarget} /><h1 className="management-title-fallback">{pathname === '/admin/thong-bao' ? 'Thông báo' : currentSection?.title || 'Không tìm thấy trang'}</h1></>}</div>
      </div>
      <div className="admin-topbar-actions"><DocumentNotifications />
        <details className="admin-account" ref={accountMenu}>
          <summary aria-label="Tài khoản quản trị"><span className="admin-account-avatar" aria-hidden="true"><AdminIcon name="staff" /></span><span className="admin-account-copy"><strong>Quản trị viên</strong><span title={user.email}>{user.email}</span></span><AdminIcon name="chevron" /></summary>
          <div className="admin-account-menu"><strong>Tài khoản quản trị</strong><p>{user.email}</p><LogoutButton busy={busy} onClick={handleLogout} busyLabel="Đang đăng xuất…" /></div>
        </details>
      </div>
    </header>
    <main id="admin-content" className="admin-content" tabIndex={-1}><Outlet /></main>
  </div></ManagementTitleContext.Provider>
}
