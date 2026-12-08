import { chatReturn } from '../components/ai-chat/chatReturn.js'
import { useState } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../components/AuthContext.js'
import AuthStatus from '../components/AuthStatus.jsx'
import { dashboardPath } from '../api/session.js'
import SeoulIllustration from '../assets/SeoulIllustration.jsx'

export default function Login() {
  const { user, status, login } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const returnTo = chatReturn(location.state?.chatReturnTo)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [visible, setVisible] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})

  if (status === 'loading' || status === 'error') return <AuthStatus />
  if (user) return <Navigate to={returnTo || dashboardPath(user.role)} replace />

  async function handleSubmit(event) {
    event.preventDefault()
    if (busy) return
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const currentUser = await login(email, password)
      setPassword('')
      navigate(returnTo || dashboardPath(currentUser.role), { replace: true })
    } catch (failure) {
      const response = failure.response
      if (response?.status === 422) setErrors(response.data.errors || {})
      const fallback = response?.status === 429 ? 'Bạn đã thử đăng nhập nhiều lần. Vui lòng đợi một chút rồi thử lại.' : 'Không thể đăng nhập. Vui lòng thử lại.'
      setError(response ? (response.data?.message || fallback) : (failure.isAxiosError ? 'Không kết nối được máy chủ. Vui lòng kiểm tra kết nối và thử lại.' : failure.message))
    } finally { setBusy(false) }
  }

  return (
    <section className="login-section">
      <div className="container">
        <div className="login-panel row g-0">
          <aside className="col-lg-6 login-story">
            <p className="eyebrow">CHÀO MỪNG BẠN ĐẾN VỚI HP</p>
            <h2>Hành trình của bạn.<br />Chúng mình cùng bước.</h2>
            <p>Một không gian để kết nối và tiếp tục<br className="d-none d-xl-block" /> hành trình du học Hàn Quốc.</p>
            <SeoulIllustration label="Minh họa thành phố Seoul" />
            <span className="story-caption">VIỆT NAM <span aria-hidden="true">—— ✦ ——</span> HÀN QUỐC</span>
          </aside>
          <div className="col-lg-6 login-form-wrap">
            <Link to="/" className="back-link">← Về trang chủ</Link>
            <p className="eyebrow mt-4">KHÔNG GIAN CỦA BẠN</p>
            <h1>Chào mừng trở lại</h1>
            <p className="text-muted mb-4">Đăng nhập bằng tài khoản HP của bạn.</p>
            {location.state?.registrationSuccess && <div className="alert alert-success" role="status">Đăng ký thành công. Vui lòng đăng nhập bằng tài khoản vừa tạo.</div>}
            {location.state?.notice && <div className="alert alert-warning" role="status">{location.state.notice}</div>}
            {location.state?.passwordResetSuccess && <div className="alert alert-success" role="status">Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.</div>}
            {error && <div className="alert alert-danger" role="alert">{error}</div>}

            <form onSubmit={handleSubmit} aria-busy={busy}>
              <div className="mb-4">
                <label htmlFor="email" className="form-label">Email</label>
                <input
                  id="email" name="email" type="email"
                  className={`form-control ${errors.email ? 'is-invalid' : ''}`}
                  placeholder="Nhập email của bạn" autoComplete="username"
                  required maxLength={254} value={email} disabled={busy}
                  onChange={(e) => setEmail(e.target.value)}
                  aria-invalid={Boolean(errors.email)}
                  aria-describedby={errors.email ? 'email-error' : undefined}
                />
                {errors.email && <div id="email-error" className="invalid-feedback">{errors.email[0]}</div>}
              </div>
              <div className="mb-4">
                <label htmlFor="password" className="form-label">Mật khẩu</label>
                <div className="password-field">
                  <input
                    id="password" name="password" type={visible ? 'text' : 'password'}
                    className={`form-control ${errors.password ? 'is-invalid' : ''}`}
                    placeholder="Nhập mật khẩu" autoComplete="current-password"
                    required maxLength={1024} value={password} disabled={busy}
                    onChange={(e) => setPassword(e.target.value)}
                    aria-invalid={Boolean(errors.password)}
                    aria-describedby={errors.password ? 'password-error' : undefined}
                  />
                  <button
                    className="password-toggle" type="button"
                    aria-label={visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
                    aria-pressed={visible} onClick={() => setVisible(!visible)}
                  >
                    {visible ? 'Ẩn' : 'Hiện'}
                  </button>
                </div>
                {errors.password && <div id="password-error" className="text-danger small mt-1">{errors.password[0]}</div>}
              </div>
              <p className="text-end mb-3"><Link to="/quen-mat-khau">Quên mật khẩu?</Link></p>
              <button className="btn btn-primary btn-lg w-100" type="submit" disabled={busy}>
                {busy ? (
                  <><span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />Đang đăng nhập…</>
                ) : (
                  <>Đăng nhập <span className="ms-2" aria-hidden="true">→</span></>
                )}
              </button>
            </form>
            <p className="text-center small mt-4">Chưa có tài khoản? <Link to="/dang-ky" state={{ chatReturnTo: returnTo }}>Đăng ký</Link></p>
            <p className="login-help">
              Bạn cần hỗ trợ về tài khoản?<br />
              <span>Vui lòng liên hệ nhân viên tư vấn của trung tâm.</span>
            </p>
          </div>
        </div>
      </div>
    </section>
  )
}
