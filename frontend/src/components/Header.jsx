import { useState } from 'react'
import { Link, NavLink, useNavigate } from 'react-router-dom'
import { useAuth } from './AuthContext.js'
import { dashboardPath } from '../api/session.js'
import DocumentNotifications from './DocumentNotifications.jsx'

const menu = [['/', 'Trang chủ'], ['/gioi-thieu', 'Giới thiệu'], ['/truong-hoc', 'Trường học'], ['/dich-vu', 'Dịch vụ'], ['/tin-tuc', 'Tin tức'], ['/lien-he', 'Liên hệ']]

export default function Header() {
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  async function handleLogout() {
    setBusy(true)
    const notice = await logout()
    setBusy(false)
    setOpen(false)
    navigate('/dang-nhap', { replace: true, state: { notice } })
  }

  return <header>
    <div className="topbar"><div className="container d-flex justify-content-between gap-3"><span>Mở cánh cửa tri thức. Kết nối tương lai.</span><span className="d-none d-sm-inline">VIỆT NAM <span aria-hidden="true">↔</span> HÀN QUỐC</span></div></div>
    <nav className="navbar navbar-expand-lg" aria-label="Điều hướng chính"><div className="container">
      <Link className="navbar-brand brand" to="/" onClick={() => setOpen(false)} aria-label="HP - Du học Hàn Quốc — Trang chủ"><img className="brand-logo" src="/hp-logo.png" width="2000" height="2000" alt="Logo chính thức Trung tâm du học HP" /></Link>
      <button className="navbar-toggler" type="button" aria-controls="main-menu" aria-expanded={open} aria-label="Mở hoặc đóng menu" onClick={() => setOpen(!open)}><span className="navbar-toggler-icon" /></button>
      <div id="main-menu" className={`collapse navbar-collapse ${open ? 'show' : ''}`}>
        <div className="navbar-nav mx-auto">{menu.map(([path, label]) => <NavLink key={path} to={path} end={path === '/'} onClick={() => setOpen(false)} className="nav-link">{label}</NavLink>)}</div>
        <div className="nav-actions d-flex flex-wrap gap-2 align-items-center">
          {user && <DocumentNotifications />}
          {user && ['STAFF', 'STUDENT'].includes(user.role) && <Link to={`${user.role === 'STAFF' ? '/staff' : '/hoc-sinh'}/tien-do`} className="btn btn-outline-primary btn-sm" onClick={() => setOpen(false)}>Tiến độ hồ sơ</Link>}
          {user && ['STAFF', 'STUDENT'].includes(user.role) && <Link to={`${user.role === 'STAFF' ? '/staff' : '/hoc-sinh'}/dang-ky-truong`} className="btn btn-outline-primary btn-sm" onClick={() => setOpen(false)}>Đăng ký trường</Link>}
          {user && ['STAFF', 'STUDENT'].includes(user.role) && <Link to={`${user.role === 'STAFF' ? '/staff' : '/hoc-sinh'}/giay-to`} className="btn btn-outline-primary btn-sm" onClick={() => setOpen(false)}>Giấy tờ hồ sơ</Link>}
          {user ? <><Link to={dashboardPath(user.role)} className="btn btn-outline-primary btn-sm" onClick={() => setOpen(false)}>Không gian của tôi</Link><button className="btn btn-link btn-sm" disabled={busy} onClick={handleLogout}>{busy ? 'Đang thoát…' : 'Đăng xuất'}</button></> : <><Link className="btn btn-outline-primary" to="/dang-nhap" onClick={() => setOpen(false)}>Đăng nhập</Link><Link className="btn btn-primary" to="/dang-ky" onClick={() => setOpen(false)}>Đăng ký <span className="ms-2" aria-hidden="true">↗</span></Link></>}
        </div>
      </div>
    </div></nav>
  </header>
}
