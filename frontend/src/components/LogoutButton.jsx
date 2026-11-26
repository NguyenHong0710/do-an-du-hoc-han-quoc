import HeaderActionIcon from './HeaderActionIcon.jsx'
import './header-actions.css'

// Presentation only: each layout retains its existing logout handler and busy state.
export default function LogoutButton({ busy, onClick, className = '', busyLabel = 'Đang thoát…' }) {
  return <button type="button" className={`hp-account-action hp-logout-button ${className}`} disabled={busy} onClick={onClick}>
    <HeaderActionIcon name="log-out" /><span>{busy ? busyLabel : 'Đăng xuất'}</span>
  </button>
}
