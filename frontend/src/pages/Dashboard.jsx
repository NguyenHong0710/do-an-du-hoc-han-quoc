import { useAuth } from '../components/AuthContext.js'

const labels = { ADMIN: ['Bảng điều khiển quản trị', 'Quản trị viên'], STAFF: ['Staff Dashboard', 'Nhân viên'], STUDENT: ['Học sinh Dashboard', 'Học sinh'] }

export default function Dashboard() {
  const { user } = useAuth()
  const [title, role] = labels[user.role]
  return <section className="container dashboard-page"><p className="eyebrow">{user.role === 'ADMIN' ? 'QUẢN TRỊ HỆ THỐNG' : 'KHÔNG GIAN CỦA BẠN'}</p><h1>{title}</h1><p className="text-muted">Chào mừng bạn trở lại HP.</p><div className="dashboard-card"><span className="role-badge">{role}</span><h2 className="h4 mt-4">Đăng nhập thành công</h2><p className="account-email">{user.email}</p><p className="text-muted mb-0">Đây là trang tạm để xác nhận quyền truy cập. Các chức năng quản lý sẽ được bổ sung ở giai đoạn tiếp theo.</p></div></section>
}
