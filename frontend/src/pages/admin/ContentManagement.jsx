import { Link } from 'react-router-dom'
import './content.css'

const links = [
  ['gioi-thieu', 'Giới thiệu', 'Nội dung giới thiệu HP và định hướng hỗ trợ.'],
  ['dich-vu', 'Dịch vụ', 'Danh sách dịch vụ công khai của HP.'],
  ['danh-muc-tin', 'Danh mục tin', 'Phân loại bài viết tin tức.'],
  ['tin-tuc', 'Tin tức', 'Soạn, xuất bản và ẩn bài viết.'],
  ['lien-he', 'Liên hệ', 'Thông tin liên hệ công khai của HP.'],
  ['banner', 'Banner trang chủ', 'Hình ảnh và lịch hiển thị trên trang chủ.'],
]

export default function ContentManagement() {
  return <section>
    <div className="admin-page-heading"><p className="eyebrow">QUẢN TRỊ HỆ THỐNG</p><h1>Nội dung website</h1><p className="text-muted mb-0">Quản lý nội dung công khai mà không thay đổi dữ liệu hồ sơ du học.</p></div>
    <div className="content-card-grid">{links.map(([path, title, description]) => <article className="content-card" key={path}><h2>{title}</h2><p className="text-muted mb-0">{description}</p><Link className="btn btn-outline-primary align-self-start" to={`/admin/noi-dung/${path}`}>Mở quản lý<span className="visually-hidden"> {title}</span></Link></article>)}</div>
  </section>
}
