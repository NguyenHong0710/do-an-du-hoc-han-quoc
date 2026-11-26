import { Navigate } from 'react-router-dom'
// Preserve old inbound URLs without maintaining a second service reading page.
export default function PublicServiceDetail() {
  return <Navigate to="/dich-vu" replace />
}
