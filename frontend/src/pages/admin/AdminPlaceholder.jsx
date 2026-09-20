import { Link } from 'react-router-dom'
import AdminIcon from '../../components/AdminIcon.jsx'

export default function AdminPlaceholder({ title, icon = 'content', notFound = false }) {
  return <section>
    <div className="admin-page-heading"><p className="eyebrow">QUẢN TRỊ HỆ THỐNG</p><h1>{title}</h1></div>
    <div className="admin-placeholder"><span className="admin-card-icon"><AdminIcon name={icon} /></span><h2>{notFound ? 'Đường dẫn này không tồn tại.' : 'Chức năng đang được hoàn thiện.'}</h2><Link to="/admin" className="btn btn-outline-primary">Về Tổng quan</Link></div>
  </section>
}
