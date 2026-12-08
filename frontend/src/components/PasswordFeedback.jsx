import './password-feedback.css'

function CheckIcon({ met }) {
  return <svg className={`hp-password-check${met ? ' is-met' : ''}`} viewBox="0 0 20 20" fill="none" aria-hidden="true">
    <circle cx="10" cy="10" r="8" />
    <path d="m6 10 2.5 2.5L14 7" />
  </svg>
}

export function PasswordToggle({ visible, onToggle, label, disabled, controls }) {
  return <button type="button" className="hp-password-toggle" onClick={onToggle} disabled={disabled}
    aria-label={`${visible ? 'Ẩn' : 'Hiện'} ${label.toLowerCase()}`} aria-pressed={visible} aria-controls={controls}>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
      <circle cx="12" cy="12" r="3" />
      {visible && <path d="m3 3 18 18" />}
    </svg>
  </button>
}

export function PasswordStrength({ password, id }) {
  // Display only: keep the existing Laravel rules, including Unicode and UTF-8 limits.
  const rules = [
    { label: '8 ký tự', met: [...password].length >= 8 },
    { label: 'Có chữ cái', met: /\p{L}/u.test(password) },
    { label: 'Có chữ số', met: /\p{N}/u.test(password) },
  ]
  const tooLong = new TextEncoder().encode(password).length > 72
  const hasInvalidCharacter = password.includes('\0')
  const technicalRuleMet = password.length > 0 && !tooLong && !hasInvalidCharacter
  const score = rules.filter(rule => rule.met).length + Number(technicalRuleMet)
  const level = !password ? 'empty' : score === 4 ? 'strong' : score >= 3 ? 'medium' : 'weak'
  const segments = { empty: 0, weak: 1, medium: 2, strong: 3 }[level]
  const label = { empty: '', weak: 'Yếu', medium: 'Trung bình', strong: 'Mạnh' }[level]
  const warning = hasInvalidCharacter ? 'Mật khẩu chứa ký tự không hợp lệ. Vui lòng xóa và nhập lại.'
    : tooLong ? 'Mật khẩu quá dài. Vui lòng rút ngắn.' : ''

  return <div id={id} className="hp-password-feedback" data-level={level} aria-hidden={!password}>
    <div className="hp-password-feedback-clip">
      <div className="hp-password-feedback-body">
        <div className="hp-password-strength-row">
          <div className="hp-password-meter" role="meter" aria-label="Độ mạnh mật khẩu theo yêu cầu hệ thống"
            aria-valuemin={0} aria-valuemax={3} aria-valuenow={segments} aria-valuetext={label}>
            {[1, 2, 3].map(segment => <span key={segment} className={segment <= segments ? 'is-active' : undefined}><i /></span>)}
          </div>
          <strong className="hp-password-strength-label"><span className="visually-hidden">Độ mạnh mật khẩu: </span>{label}</strong>
        </div>
        <ul className="hp-password-rules" aria-label="Điều kiện mật khẩu">
          {rules.map(rule => <li key={rule.label} className={rule.met ? 'is-met' : undefined}>
            <CheckIcon met={rule.met} /><span><span className="visually-hidden">{rule.met ? 'Đã đạt: ' : 'Chưa đạt: '}{rule.label === '8 ký tự' ? 'Ít nhất ' : ''}</span>{rule.label}</span>
          </li>)}
        </ul>
        {warning && <div className="hp-password-warning" role="status">{warning}</div>}
      </div>
    </div>
  </div>
}

export function PasswordMatch({ password, confirmation, id }) {
  const hasConfirmation = confirmation.length > 0
  const matches = hasConfirmation && password === confirmation
  return <div id={id} className={`hp-password-match${matches ? ' is-met' : ''}${hasConfirmation ? ' is-visible' : ''}`} role="status" aria-live="polite" aria-atomic="true">
    {matches && <CheckIcon met />}
    <span className={matches ? 'visually-hidden' : undefined}>{hasConfirmation ? (matches ? 'Mật khẩu khớp' : 'Mật khẩu chưa khớp') : ''}</span>
  </div>
}
