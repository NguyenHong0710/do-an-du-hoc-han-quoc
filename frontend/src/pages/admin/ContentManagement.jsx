import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { Link } from 'react-router-dom'
import './content.css'
import './content-admin.css'
import AdminIcon from '../../components/AdminIcon.jsx'

const links = [
  ['gioi-thieu', 'info', 'Giới thiệu', 'Nội dung giới thiệu HP và định hướng hỗ trợ.'],
  ['dich-vu', 'school', 'Dịch vụ', 'Danh sách dịch vụ công khai của HP.'],
  ['tin-tuc', 'content', 'Tin tức', 'Soạn, xuất bản và ẩn bài viết.'],
  ['lien-he', 'phone', 'Liên hệ', 'Thông tin liên hệ công khai của HP.'],
  ['banner', 'home', 'Banner trang chủ', 'Hình ảnh và lịch hiển thị trên trang chủ.'],
]

export default function ContentManagement() {
  return <section className="hp-content-admin">
    <div className="admin-page-heading management-intro"><ManagementPageTitle>Nội dung website</ManagementPageTitle></div>
    <div className="content-card-grid">{links.map(([path, icon, title, description]) => <Link className="content-card" key={path} to={`/admin/noi-dung/${path}`}><span className="content-card-icon"><AdminIcon name={icon} /></span><h2>{title}</h2><p className="text-muted mb-0">{description}</p><span className="content-card-link">Quản lý <AdminIcon name="arrow" /></span></Link>)}</div>
  </section>
}
