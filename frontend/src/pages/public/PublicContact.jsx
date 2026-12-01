import { useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { Link } from 'react-router-dom'
import hpPhoto from '../../assets/contact/hp-quang-thanh.jpg'
import './contact.css'

const initial = { name: '', phone: '', birth_year: '', program: 'UNDECIDED', content: '', website: '' }
const successMessage = 'HP đã nhận được thông tin của bạn! Đội ngũ tư vấn sẽ liên hệ trong thời gian sớm nhất.'
export default function PublicContact() {
  const { user } = useAuth()
  const manager = ['ADMIN', 'STAFF'].includes(user?.role)
  const [values, setValues] = useState(initial)
  const [errors, setErrors] = useState({})
  const [sending, setSending] = useState(false)
  const [sent, setSent] = useState(false)
  const [failure, setFailure] = useState('')
  const [photoFailed, setPhotoFailed] = useState(false)
  const busy = useRef(false), submission = useRef(null), form = useRef(null), success = useRef(null)
  const year = new Date().getFullYear()
  function change(event) {
    const { name, value } = event.target
    setValues(current => ({ ...current, [name]: value }))
    setErrors(current => ({ ...current, [name]: undefined }))
    setFailure(''); submission.current = null
  }
  function validate() {
    const next = {}, phone = values.phone.replace(/[\s().-]/g, '').replace(/^\+84/, '0')
    if (values.name.trim().length < 2 || !/^[\p{L}\p{M} .’'-]+$/u.test(values.name.trim())) next.name = 'Vui lòng nhập họ tên hợp lệ (ít nhất 2 ký tự).'
    if (!/^(?:0[35789]\d{8}|02\d{9})$/.test(phone)) next.phone = 'Vui lòng nhập số điện thoại Việt Nam hợp lệ.'
    if (values.birth_year && (!/^\d{4}$/.test(values.birth_year) || +values.birth_year < 1900 || +values.birth_year > year)) next.birth_year = 'Vui lòng kiểm tra năm sinh.'
    return next
  }
  async function send(event) {
    event.preventDefault()
    if (manager || busy.current || sent) return
    const next = validate(); setErrors(next); setFailure('')
    if (Object.keys(next).length) { form.current.elements.namedItem(Object.keys(next)[0])?.focus(); return }
    busy.current = true; setSending(true)
    submission.current ||= crypto.randomUUID()
    try {
      await api.post('/public/yeu-cau-tu-van', { ...values, birth_year: values.birth_year || null, submission_id: submission.current })
      setSent(true)
      requestAnimationFrame(() => success.current?.focus())
    } catch (error) {
      const serverErrors = error.response?.data?.errors
      if (serverErrors) setErrors(Object.fromEntries(Object.entries(serverErrors).map(([key, messages]) => [key, messages[0]])))
      setFailure(error.response?.data?.message || 'Chưa thể xác nhận gửi thành công. Thông tin vẫn được giữ lại, bạn vui lòng thử lại nhé.')
      if (error.response?.status === 409) submission.current = null
    } finally { busy.current = false; setSending(false) }
  }
  function fieldProps(name) {
    return { id: `hp-contact-${name}`, name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `hp-contact-${name}-error` : undefined }
  }
  const errorText = name => errors[name] && <span className="hp-contact-error" id={`hp-contact-${name}-error`}>{errors[name]}</span>
  return <section className="hp-contact" aria-labelledby="hp-contact-title"><div className="hp-contact-wrap">
    <p className="hp-contact-eyebrow">HP · ĐỒNG HÀNH CÙNG BẠN</p>
    <div className="hp-contact-grid">
      <figure className="hp-contact-story">
        <div className="hp-contact-photo">{photoFailed ? <div className="hp-contact-photo-placeholder">Ảnh hoạt động HP đang được cập nhật.</div> : <img src={hpPhoto} width="1050" height="700" alt="HP tham gia ngày hội giao lưu văn hóa Việt – Hàn tại Trường THPT Quảng Thanh" onError={() => setPhotoFailed(true)} />}</div>
        <figcaption>
          <span className="hp-contact-story-label">CÙNG HP, BẮT ĐẦU HÀNH TRÌNH MỚI</span>
          <h2>Lắng nghe bạn.<br />Đồng hành cùng ước mơ.</h2>
          <p>Mỗi hành trình du học đều bắt đầu từ một cuộc trò chuyện. Chia sẻ dự định của bạn để HP cùng tìm hiểu hướng đi phù hợp.</p>
          <span className="hp-contact-photo-caption">HP tại ngày hội giao lưu văn hóa Việt – Hàn, THPT Quảng Thanh.</span>
        </figcaption>
      </figure>
      <div className="hp-contact-form-card">
        <header><span className="hp-contact-form-tag">TƯ VẤN MIỄN PHÍ</span><h1 id="hp-contact-title">ĐĂNG KÝ TƯ VẤN<br className="hp-contact-title-break" /> DU HỌC HÀN QUỐC</h1><p>Để lại thông tin, đội ngũ HP sẽ liên hệ và hỗ trợ bạn tìm hiểu lộ trình du học phù hợp.</p></header>
        {manager ? <p>Bạn đang dùng tài khoản quản lý. <Link to={user.role === 'ADMIN' ? '/admin/hoi-thoai' : '/staff/hoi-thoai'}>Mở Hội thoại tư vấn</Link></p> : sent ? <div className="hp-contact-success" role="status" tabIndex={-1} ref={success}><span aria-hidden="true">✓</span><h2>Cảm ơn bạn đã kết nối với HP!</h2><p>{successMessage}</p><p className="hp-contact-success-note">Bạn không cần gửi lại thông tin nhé.</p></div> : <form ref={form} onSubmit={send} noValidate aria-busy={sending}>
          <fieldset disabled={sending}>
            <div className="hp-contact-field"><label htmlFor="hp-contact-name">Họ và tên <span aria-hidden="true">*</span></label><input {...fieldProps('name')} required autoComplete="name" maxLength={150} placeholder="Nhập họ và tên của bạn" />{errorText('name')}</div>
            <div className="hp-contact-field-row">
              <div className="hp-contact-field"><label htmlFor="hp-contact-phone">Số điện thoại/Zalo <span aria-hidden="true">*</span></label><input {...fieldProps('phone')} type="tel" required autoComplete="tel" maxLength={25} placeholder="Ví dụ: 0912 345 678" />{errorText('phone')}</div>
              <div className="hp-contact-field"><label htmlFor="hp-contact-birth_year">Năm sinh <small>(không bắt buộc)</small></label><input {...fieldProps('birth_year')} inputMode="numeric" autoComplete="bday-year" maxLength={4} placeholder="Ví dụ: 2007" />{errorText('birth_year')}</div>
            </div>
            <div className="hp-contact-field"><label htmlFor="hp-contact-program">Chương trình quan tâm</label><select {...fieldProps('program')}><option value="UNDECIDED">Chưa xác định, cần HP tư vấn</option><option value="D4-1">Du học tiếng Hàn (D4-1)</option><option value="D2">Du học chuyên ngành (D2)</option></select>{errorText('program')}</div>
            <div className="hp-contact-field"><label htmlFor="hp-contact-content">Nội dung cần tư vấn <small>(không bắt buộc)</small></label><textarea {...fieldProps('content')} rows={3} maxLength={2000} placeholder="Bạn muốn tìm hiểu về trường, học phí hay điều kiện du học?" />{errorText('content')}</div>
            <div className="hp-contact-trap" aria-hidden="true"><label htmlFor="hp-contact-website">Website<input id="hp-contact-website" name="website" value={values.website} onChange={change} tabIndex={-1} autoComplete="off" /></label></div>
            {failure && <p className="hp-contact-failure" role="alert">{failure}</p>}
            <button className="hp-contact-submit" type="submit" disabled={sending}>{sending ? 'Đang gửi thông tin…' : 'Đăng ký tư vấn miễn phí'}<span aria-hidden="true">{sending ? '…' : '↗'}</span></button>
            <p className="hp-contact-privacy">Khi gửi, bạn đồng ý để HP liên hệ tư vấn qua điện thoại/Zalo. Thông tin chỉ dùng để hỗ trợ yêu cầu của bạn.</p>
          </fieldset>
        </form>}
      </div>
    </div>
  </div></section>
}
