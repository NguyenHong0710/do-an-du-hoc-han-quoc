import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '../components/AuthContext.js'
import { dashboardPath } from '../api/session.js'
import DocumentNotifications from '../components/DocumentNotifications.jsx'

export default function Notifications() {
  const { user } = useAuth()
  const { state, pathname } = useLocation()
  const from = state?.from
  const back = typeof from === 'string' && from.startsWith('/') && !from.startsWith('//') && from.split(/[?#]/)[0] !== pathname ? from : dashboardPath(user.role)
  return <section className="container hp-notifications-page">
    <Link className="notification-back" to={back}>← Quay lại</Link>
    <header><p className="eyebrow">HP · ĐỒNG HÀNH CÙNG BẠN</p><h1>Thông báo</h1><p>Cập nhật về hồ sơ và giấy tờ của bạn.</p></header>
    <DocumentNotifications fullPage />
  </section>
}
