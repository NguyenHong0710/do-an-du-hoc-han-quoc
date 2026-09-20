import { Link } from 'react-router-dom'
import { useAuth } from '../../components/AuthContext.js'
import AdminIcon from '../../components/AdminIcon.jsx'

const cards = [
  { title: 'Học sinh', path: 'hoc-sinh', icon: 'students' },
  { title: 'Nhân viên', path: 'nhan-vien', icon: 'staff' },
  { title: 'Hồ sơ du học', path: 'ho-so', icon: 'folder' },
  { title: 'Trường', path: 'truong-chuong-trinh', icon: 'school' },
]

export default function AdminOverview() {
  const { user } = useAuth()
  return <section>
    <div className="admin-page-heading"><p className="eyebrow">KHÔNG GIAN QUẢN TRỊ HP</p><h1>Tổng quan</h1><p>Xin chào, <strong className="admin-welcome-email">{user.email}</strong>. Chào mừng bạn trở lại!</p></div>
    <div className="admin-stats-grid">
      {cards.map(({ title, path, icon }) => <article className="admin-stat-card" key={path}>
        <div className="admin-stat-heading"><h2>{title}</h2><span className="admin-card-icon"><AdminIcon name={icon} /></span></div>
        <p className="admin-stat-value" aria-label="Chưa có dữ liệu">--</p>
        <p className="admin-stat-note">Chưa có dữ liệu thống kê</p>
        <Link to={`/admin/${path}`} className="admin-card-link">Mở mục quản lý<span className="visually-hidden"> {title}</span><AdminIcon name="arrow" /></Link>
      </article>)}
    </div>
    <div className="admin-info-panel"><span className="admin-card-icon"><AdminIcon name="overview" /></span><div><h2>Không gian làm việc của bạn</h2><p>Chọn một mục ở thanh bên để truy cập khu vực quản lý. Các chức năng đang được hoàn thiện.</p></div></div>
  </section>
}
