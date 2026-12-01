import { useContext } from 'react'
import { createPortal } from 'react-dom'
import { ManagementTitleContext } from '../components/ManagementTitleContext.js'
import ManagementPageTitle from '../components/ManagementPageTitle.jsx'
import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '../components/AuthContext.js'
import { dashboardPath } from '../api/session.js'
import DocumentNotifications from '../components/DocumentNotifications.jsx'
import './notifications.css'

export default function Notifications() {
  const { user } = useAuth()
  const titleTarget = useContext(ManagementTitleContext)
  const { state, pathname } = useLocation()
  const from = state?.from
  const back = typeof from === 'string' && from.startsWith('/') && !from.startsWith('//') && from.split(/[?#]/)[0] !== pathname ? from : dashboardPath(user.role)
  const backLink = <Link className="notification-back" to={back}>← Quay lại</Link>
  return <section className="container hp-notifications-page">
    <header className="notification-page-heading">
      <ManagementPageTitle>Thông báo</ManagementPageTitle>
      {titleTarget ? createPortal(backLink, titleTarget) : backLink}
    </header>
    <DocumentNotifications fullPage />
  </section>
}

