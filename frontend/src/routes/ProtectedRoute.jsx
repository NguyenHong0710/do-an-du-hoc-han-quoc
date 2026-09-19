import { Navigate, Outlet } from 'react-router-dom'
import { useAuth } from '../components/AuthContext.js'
import AuthStatus from '../components/AuthStatus.jsx'
import { dashboardPath } from '../api/session.js'

export default function ProtectedRoute({ role }) {
  const { user, status } = useAuth()
  if (status === 'loading' || status === 'error') return <AuthStatus />
  if (!user) return <Navigate to="/dang-nhap" replace />
  if (user.role !== role) return <Navigate to={dashboardPath(user.role)} replace />
  return <Outlet />
}
