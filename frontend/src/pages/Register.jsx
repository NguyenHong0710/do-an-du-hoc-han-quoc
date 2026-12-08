import { chatReturn } from '../components/ai-chat/chatReturn.js'
import { useRef, useState } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import api from '../api/client.js'
import { dashboardPath } from '../api/session.js'
import { useAuth } from '../components/AuthContext.js'
import AuthStatus from '../components/AuthStatus.jsx'
import { PasswordMatch, PasswordStrength, PasswordToggle } from '../components/PasswordFeedback.jsx'
import SeoulIllustration from '../assets/SeoulIllustration.jsx'

const fields = [
  { name: 'ho_ten', label: 'Họ và tên', type: 'text', autoComplete: 'name', maxLength: 255, required: true },
  { name: 'email', label: 'Email', type: 'email', autoComplete: 'email', maxLength: 254, required: true },
  { name: 'so_dien_thoai', label: 'Số điện thoại', type: 'tel', autoComplete: 'tel', maxLength: 20 },
  { name: 'password', label: 'Mật khẩu', type: 'password', autoComplete: 'new-password', minLength: 8, maxLength: 72, required: true },
  { name: 'password_confirmation', label: 'Xác nhận mật khẩu', type: 'password', autoComplete: 'new-password', maxLength: 72, required: true },
]

export default function Register() {
  const { user, status } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const returnTo = chatReturn(location.state?.chatReturnTo)
  const [values, setValues] = useState({ ho_ten: '', email: '', so_dien_thoai: '', password: '', password_confirmation: '' })
  const [busy, setBusy] = useState(false)
  const [visible, setVisible] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const submitting = useRef(false)

  if (status === 'loading' || status === 'error') return <AuthStatus />
  if (user) return <Navigate to={returnTo || dashboardPath(user.role)} replace />

  async function handleSubmit(event) {
    event.preventDefault()
    if (submitting.current) return
    setError('')
    setErrors({})
    if (values.password !== values.password_confirmation) {
      setErrors({ password_confirmation: ['Xác nhận mật khẩu không khớp.'] })
      return
    }
    if (new TextEncoder().encode(values.password).length > 72) {
      setErrors({ password: ['Mật khẩu quá dài. Vui lòng rút ngắn.'] })
      return
    }
    submitting.current = true
    setBusy(true)
    try {
      const { data } = await api.post('/register', {
        ho_ten: values.ho_ten.trim(),
        email: values.email.trim(),
        so_dien_thoai: values.so_dien_thoai.trim() || null,
        password: values.password,
        password_confirmation: values.password_confirmation,
      })
      if (!data.success) throw new Error('Chưa thể xác nhận đăng ký thành công. Vui lòng thử lại.')
      setValues({ ho_ten: '', email: '', so_dien_thoai: '', password: '', password_confirmation: '' })
      navigate('/dang-nhap', { replace: true, state: { registrationSuccess: true, chatReturnTo: returnTo } })
    } catch (failure) {
      const response = failure.response
      if (response?.status === 422) setErrors(response.data?.errors || {})
      if (response?.status === 429) {
        setError('Bạn đã thử đăng ký nhiều lần. Vui lòng đợi một chút rồi thử lại.')
      } else if (response?.status === 422) {
        setError('Vui lòng kiểm tra lại các thông tin bên dưới.')
      } else if (failure.isAxiosError && !response) {
        setError('Không kết nối được máy chủ. Vui lòng kiểm tra kết nối và thử lại.')
      } else {
        setError('Không thể đăng ký lúc này. Vui lòng thử lại sau.')
      }
    } finally {
      submitting.current = false
      setBusy(false)
    }
  }

  return <section className="login-section register-page">
    <div className="container">
      <div className="login-panel row g-0">
        <aside className="col-lg-6 login-story">
          <p className="eyebrow">BẮT ĐẦU HÀNH TRÌNH CÙNG HP</p>
          <h2>Ước mơ Hàn Quốc.<br />Bắt đầu từ bạn.</h2>
          <p>Tạo tài khoản học sinh để kết nối với trung tâm du học HP.</p>
          <SeoulIllustration />
        </aside>
        <div className="col-lg-6 login-form-wrap">
          <Link to="/" className="back-link">← Về trang chủ</Link>
          <p className="eyebrow mt-4">CHÀO MỪNG BẠN ĐẾN VỚI HP</p>
          <h1>Đăng ký tài khoản học sinh</h1>
          <p className="text-muted mb-4">Điền thông tin bên dưới để tạo tài khoản của bạn.</p>
          {error && <div className="alert alert-danger" role="alert">{error}</div>}
          <form onSubmit={handleSubmit} aria-busy={busy}>
            {fields.map(({ name, label, type, ...attributes }) => <div className="mb-3" key={name}>
              <label className="form-label" htmlFor={`register-${name}`}>{label}{attributes.required && <span className="register-required-mark" aria-hidden="true">*</span>}</label>
              <div className={type === 'password' ? `hp-password-input${name === 'password_confirmation' ? ' hp-password-confirmation' : ''}` : undefined}>
                <input {...attributes} id={`register-${name}`} name={name}
                  type={type === 'password' && visible ? 'text' : type}
                  className={`form-control ${errors[name] ? 'is-invalid' : ''}`}
                  value={values[name]} disabled={busy}
                  onChange={(event) => setValues((current) => ({ ...current, [name]: event.target.value }))}
                  aria-invalid={Boolean(errors[name])}
                  aria-describedby={[name === 'password' && 'register-password-help', name === 'password_confirmation' && 'register-password-match', errors[name] && `register-${name}-error`].filter(Boolean).join(' ') || undefined}
                />
                {type === 'password' && <PasswordToggle visible={visible} onToggle={() => setVisible(current => !current)} label={label} disabled={busy} controls="register-password register-password_confirmation" />}
                {name === 'password_confirmation' && <PasswordMatch id="register-password-match" password={values.password} confirmation={values.password_confirmation} />}
              </div>
              {name === 'password' && <PasswordStrength id="register-password-help" password={values.password} />}
              {errors[name] && <div id={`register-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>}
            </div>)}
            <button className="btn btn-primary btn-lg w-100" type="submit" disabled={busy}>
              {busy ? <><span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />Đang đăng ký…</> : 'Đăng ký'}
            </button>
          </form>
          <p className="login-help">Đã có tài khoản? <Link to="/dang-nhap" state={{ chatReturnTo: returnTo }}>Đăng nhập</Link></p>
        </div>
      </div>
    </div>
  </section>
}
