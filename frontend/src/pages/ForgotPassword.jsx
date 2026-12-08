import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import recovery from '../api/passwordRecovery.js'
import { useAuth } from '../components/AuthContext.js'
import './forgot-password.css'
import { PasswordMatch, PasswordStrength, PasswordToggle } from '../components/PasswordFeedback.jsx'

const steps = ['Email', 'Xác minh OTP', 'Mật khẩu mới']

export default function ForgotPassword() {
  const navigate = useNavigate()
  const { user, clearSession } = useAuth()
  const [step, setStep] = useState(0)
  const [email, setEmail] = useState('')
  const [otp, setOtp] = useState('')
  const [grant, setGrant] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [visible, setVisible] = useState(false)
  const [busy, setBusy] = useState('')
  const pending = useRef(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const [notice, setNotice] = useState('')
  const [resendAt, setResendAt] = useState(0)
  const [expiresAt, setExpiresAt] = useState(0)
  const [now, setNow] = useState(() => Date.now())
  const heading = useRef(null)

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(timer)
  }, [])
  useEffect(() => { heading.current?.focus() }, [step])
  const seconds = Math.max(0, Math.ceil((resendAt - now) / 1000))
  const remaining = Math.max(0, Math.ceil((expiresAt - now) / 1000))
  const expired = expiresAt > 0 && remaining === 0

  async function act(action, work) {
    if (pending.current) return
    pending.current = true
    setBusy(action); setError(''); setErrors({}); setNotice('')
    try { await work() } catch (failure) {
      const response = failure.response
      setError(response?.data?.message || 'Không kết nối được máy chủ. Vui lòng thử lại.')
      setErrors(response?.data?.errors || {})
      if (response?.status === 429) {
        const retry = Number(response.headers['retry-after'])
        if (Number.isFinite(retry) && retry > 0) setResendAt(Date.now() + retry * 1000)
      }
    } finally { pending.current = false; setBusy('') }
  }

  function send(event) {
    event?.preventDefault()
    if (seconds > 0) return
    return act('send', async () => {
      const normalized = email.trim().toLowerCase()
      const { data } = await recovery.post('/password/otp', { email: normalized })
      setEmail(normalized); setOtp(''); setGrant(''); setPassword(''); setConfirmation('')
      setStep(1); setNotice(data.message); setNow(Date.now())
      setResendAt(Date.now() + data.data.resend_after * 1000)
      setExpiresAt(Date.now() + data.data.expires_in * 1000)
    })
  }

  function verify(event) {
    event.preventDefault()
    return act('verify', async () => {
      const { data } = await recovery.post('/password/verify', { email, otp })
      setGrant(data.data.reset_token); setOtp(''); setStep(2); setNotice(data.message)
      setNow(Date.now()); setExpiresAt(Date.now() + data.data.expires_in * 1000)
    })
  }

  function reset(event) {
    event.preventDefault()
    if (password !== confirmation) {
      setError('Xác nhận mật khẩu không khớp.'); setErrors({ password: ['Xác nhận mật khẩu không khớp.'] }); return
    }
    return act('reset', async () => {
      await recovery.post('/password/reset', { email, reset_token: grant, password, password_confirmation: confirmation })
      setGrant(''); setPassword(''); setConfirmation('')
      if (user?.email?.toLowerCase() === email) clearSession()
      navigate('/dang-nhap', { replace: true, state: { passwordResetSuccess: true } })
    })
  }

  function changeEmail() {
    if (busy) return
    setStep(0); setOtp(''); setGrant(''); setPassword(''); setConfirmation('')
    setExpiresAt(0); setError(''); setErrors({}); setNotice('')
  }

  function fieldError(name) {
    return errors[name] ? <div id={name + '-error'} className="text-danger small mt-1">{errors[name][0]}</div> : null
  }

  return (
    <section className="login-section recovery-page">
      <div className="container">
        <div className="recovery-panel login-form-wrap">
          <Link to="/dang-nhap" className="back-link">← Về đăng nhập</Link>
          <p className="eyebrow mt-4">TÀI KHOẢN HP</p>
          <h1 ref={heading} tabIndex={-1}>Quên mật khẩu</h1>
          <p className="text-muted">Khôi phục quyền truy cập bằng email đã đăng ký.</p>
          <ol className="recovery-steps" aria-label="Các bước khôi phục">
            {steps.map((label, index) => <li key={label} aria-current={step === index ? 'step' : undefined}>
              <span>{index + 1}</span>{label}
            </li>)}
          </ol>
          {notice && <div className="alert alert-info" role="status">{notice}</div>}
          {error && <div className="alert alert-danger" role="alert">{error}</div>}
          {step > 0 && <p className="recovery-email">Email: <strong>{email}</strong> <button type="button" className="btn btn-link p-0" disabled={Boolean(busy)} onClick={changeEmail}>Đổi email</button></p>}

          {step === 0 && <form onSubmit={send} aria-busy={Boolean(busy)}>
            <label htmlFor="recovery-email" className="form-label">Email đã đăng ký</label>
            <input id="recovery-email" name="email" type="email" required maxLength={254} autoComplete="email"
              className="form-control" value={email} disabled={Boolean(busy)} onChange={e => setEmail(e.target.value)}
              aria-invalid={Boolean(errors.email)} aria-describedby={errors.email ? 'email-error' : undefined} />
            {fieldError('email')}
            <button className="btn btn-primary w-100 mt-4" disabled={Boolean(busy) || seconds > 0}>
              {busy ? 'Đang gửi mã…' : seconds > 0 ? 'Gửi mã sau ' + seconds + ' giây' : 'Gửi mã OTP'}
            </button>
            <p className="recovery-note">Mã gồm 6 chữ số, có hiệu lực trong 5 phút. Mật khẩu hiện tại chỉ thay đổi sau khi bạn hoàn tất đặt lại.</p>
          </form>}

          {step === 1 && <form onSubmit={verify} aria-busy={Boolean(busy)}>
            <label htmlFor="recovery-otp" className="form-label">Mã OTP</label>
            <input id="recovery-otp" name="otp" type="text" inputMode="numeric" autoComplete="one-time-code"
              required pattern="[0-9]{6}" maxLength={6} className="form-control recovery-otp" placeholder="Nhập 6 chữ số"
              value={otp} onChange={e => setOtp(e.target.value.replace(/[^0-9]/g, '').slice(0, 6))}
              disabled={Boolean(busy) || expired} aria-invalid={Boolean(errors.otp)} aria-describedby="otp-help" />
            {fieldError('otp')}
            <p id="otp-help" className="recovery-note">{expired ? 'Mã đã hết hạn. Vui lòng gửi lại mã.' : 'Mã còn hiệu lực ' + Math.floor(remaining / 60) + ':' + String(remaining % 60).padStart(2, '0') + '. Tối đa 5 lần nhập sai.'}</p>
            <button className="btn btn-primary w-100" disabled={Boolean(busy) || expired}>{busy === 'verify' ? 'Đang xác minh…' : 'Xác minh OTP'}</button>
            <button type="button" className="btn btn-outline-primary w-100 mt-3" onClick={send} disabled={Boolean(busy) || seconds > 0}>
              {busy === 'send' ? 'Đang gửi mã…' : seconds > 0 ? 'Gửi lại sau ' + seconds + ' giây' : 'Gửi lại mã OTP'}
            </button>
          </form>}

          {step === 2 && <form onSubmit={reset} aria-busy={Boolean(busy)}>
            {expired && <div className="alert alert-warning" role="alert">Phiên đặt lại mật khẩu đã hết hạn. Vui lòng yêu cầu mã mới.</div>}
            {[['new-password', 'Mật khẩu mới', password, setPassword], ['confirm-password', 'Xác nhận mật khẩu', confirmation, setConfirmation]].map(([id, label, value, setter]) => (
              <div className="mb-3" key={id}>
                <label htmlFor={id} className="form-label">{label}</label>
                <div className={`hp-password-input${id === 'confirm-password' ? ' hp-password-confirmation' : ''}`}>
                  <input id={id} name={id === 'new-password' ? 'password' : 'password_confirmation'} type={visible ? 'text' : 'password'}
                    required minLength={8} maxLength={72} autoComplete="new-password" className="form-control"
                    value={value} onChange={e => setter(e.target.value)} disabled={Boolean(busy) || expired}
                    aria-invalid={Boolean(errors[id === 'new-password' ? 'password' : 'password_confirmation'])}
                    aria-describedby={[id === 'new-password' ? 'password-help' : 'password-match', errors[id === 'new-password' ? 'password' : 'password_confirmation'] && (id === 'new-password' ? 'password-error' : 'password_confirmation-error')].filter(Boolean).join(' ')} />
                  <PasswordToggle visible={visible} onToggle={() => setVisible(current => !current)} label={label} disabled={Boolean(busy) || expired} controls="new-password confirm-password" />
                  {id === 'confirm-password' && <PasswordMatch id="password-match" password={password} confirmation={confirmation} />}
                </div>
                {id === 'new-password' && <PasswordStrength id="password-help" password={password} />}
              </div>
            ))}
            {fieldError('password')}{fieldError('password_confirmation')}{fieldError('reset_token')}
            <button className="btn btn-primary w-100 mt-3" disabled={Boolean(busy) || expired}>
              {busy === 'reset' ? 'Đang đặt lại…' : 'Đặt lại mật khẩu'}
            </button>
            <button type="button" className="btn btn-outline-primary w-100 mt-3" onClick={send} disabled={Boolean(busy) || seconds > 0}>
              {busy === 'send' ? 'Đang gửi mã…' : seconds > 0 ? 'Yêu cầu mã mới sau ' + seconds + ' giây' : 'Yêu cầu mã mới'}
            </button>
          </form>}
        </div>
      </div>
    </section>
  )
}
