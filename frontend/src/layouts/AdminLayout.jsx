import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../components/AuthContext.js'
import AdminIcon from '../components/AdminIcon.jsx'
import DocumentNotifications from '../components/DocumentNotifications.jsx'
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
  const currentSection = adminSections.find(({ path }) => pathname.replace(/\/$/, '') === `/admin${path ? `/${path}` : ''}` || (path && pathname.startsWith(`/admin/${path}/`)))

  useEffect(() => {
    window.scrollTo(0, 0)
  }, [pathname])

  async function handleLogout() {
    if (logoutPending.current) return
    logoutPending.current = true
    setBusy(true)
    const notice = await logout()
    navigate('/dang-nhap', { replace: true, state: { notice } })
  }

  function closeMenu(event) {
    if (event.key === 'Escape' && open) {
      setOpenKey(null)
      menuButton.current?.focus()
    }
  }

  return <div className="admin-shell" onKeyDown={closeMenu}>
    <a className="skip-link" href="#admin-content">Chuyển đến nội dung quản trị</a>
    <aside id="admin-sidebar" className={`admin-sidebar ${open ? 'is-open' : ''}`} aria-label="Thanh bên quản trị">
      <Link className="admin-brand" to="/admin" onClick={() => setOpenKey(null)} aria-label="HP — Tổng quan quản trị">
        <img src="/hp-logo.png" width="2000" height="2000" alt="Logo chính thức Trung tâm du học HP" />
        <span>Du học Hàn Quốc<small>TRANG QUẢN TRỊ</small></span>
      </Link>
      <p className="admin-nav-label">QUẢN LÝ</p>
      <nav className="admin-nav" aria-label="Điều hướng quản trị">
        {adminSections.map(({ path, title, icon }) => <NavLink key={path} to={`/admin${path ? `/${path}` : ''}`} end={path === ''} className={({ isActive }) => `admin-nav-link${isActive ? ' active' : ''}`} onClick={() => setOpenKey(null)}>
          <AdminIcon name={icon} /><span>{title}</span>
        </NavLink>)}
      </nav>
      <div className="admin-sidebar-bottom">
        <Link to="/" className="admin-nav-link"><AdminIcon name="home" /><span>Về trang chủ</span></Link>
        <button className="admin-nav-link" type="button" disabled={busy} onClick={handleLogout}><AdminIcon name="logout" /><span>{busy ? 'Đang đăng xuất…' : 'Đăng xuất'}</span></button>
        <p>HP · Đồng hành cùng tương lai</p>
      </div>
    </aside>
    <header className="admin-topbar">
      <div className="admin-topbar-title">
        <button ref={menuButton} className="admin-menu-toggle" type="button" aria-label={open ? 'Đóng menu quản trị' : 'Mở menu quản trị'} aria-controls="admin-sidebar" aria-expanded={open} onClick={() => setOpenKey(open ? null : locationKey)}><AdminIcon name={open ? 'close' : 'menu'} /></button>
        <div><span className="admin-topbar-caption">QUẢN TRỊ HỆ THỐNG</span><strong>{pathname === '/admin/thong-bao' ? 'Thông báo' : currentSection?.title || 'Không tìm thấy trang'}</strong></div>
      </div>
      <DocumentNotifications />
      <div className="admin-account"><span className="admin-account-avatar" aria-hidden="true"><AdminIcon name="staff" /></span><div><strong>Quản trị viên</strong><span title={user.email}>{user.email}</span></div></div>
    </header>
    <main id="admin-content" className="admin-content" tabIndex={-1}><Outlet /></main>
  </div>
}
