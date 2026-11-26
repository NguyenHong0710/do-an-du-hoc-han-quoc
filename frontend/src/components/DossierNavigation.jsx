import { Link, useLocation } from 'react-router-dom'
import { useAuth } from './AuthContext.js'
import './workspace.css'

export default function DossierNavigation() {
  const { user }=useAuth(), {pathname}=useLocation()
  if(!['STUDENT','STAFF'].includes(user?.role))return null
  const base=user.role==='STAFF'?'/staff':'/hoc-sinh'
  if(!pathname.startsWith(base))return null
  const match=pathname.match(/\/ho-so\/(\d+)/), scope=match?`${base}/ho-so/${match[1]}`:base
  const links=[[base,'Tổng quan'],[`${scope}/tien-do`,'Tiến độ'],[`${scope}/giay-to`,'Giấy tờ']]
  if(user.role==='STAFF')links.push(['/staff/yeu-cau-tu-van','Yêu cầu tư vấn'],['/staff/hoi-thoai','Hội thoại tư vấn'])
  return <nav className="container hp-dossier-nav" aria-label="Điều hướng hồ sơ">{links.map(([to,label])=>{
    const active=pathname===to
    return <Link key={to} className={active?'active':''} aria-current={active?'page':undefined} to={to}>{label}</Link>
  })}</nav>
}
