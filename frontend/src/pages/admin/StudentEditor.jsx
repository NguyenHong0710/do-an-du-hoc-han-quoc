import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { loadStudentCatalogs, studentGroups, studentPath, studentValues } from './students.js'
import './students.css'

export default function StudentEditor() {
  const { id } = useParams()
  return <StudentLoader key={id || 'new'} id={id} />
}

function StudentLoader({ id }) {
  const [student, setStudent] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    if (!id) return
    const controller = new AbortController()
    api.get(`/hoc-sinh/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setStudent(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy học sinh.' : 'Không tải được thông tin học sinh. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [id, revision])

  return <section className="student-admin">
    <div className="admin-page-heading management-intro"><ManagementPageTitle>{id ? 'Quản lý tài khoản học sinh' : 'Thêm học sinh'}</ManagementPageTitle><p className="text-muted">Các trường có dấu * là bắt buộc. Học sinh tự cập nhật thông tin cá nhân sau khi tài khoản được tạo.</p></div>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button> <Link to={studentPath}>Về danh sách</Link></div>
      : !id || student ? <StudentForm key={revision} student={student} onReload={() => { setStudent(null); setRevision((current) => current + 1) }} /> : <p className="text-muted" role="status">Đang tải thông tin học sinh…</p>}
  </section>
}

function StudentForm({ student, onReload }) {
  const navigate = useNavigate()
  const [initial] = useState(() => student ? { email: student.nguoi_dung.email } : studentValues(student))
  const [values, setValues] = useState(() => ({ ...initial, ...(!student ? { password: '', password_confirmation: '' } : {}) }))
  const [catalogs, setCatalogs] = useState(null)
  const [catalogError, setCatalogError] = useState('')
  const [catalogRevision, setCatalogRevision] = useState(0)
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [conflict, setConflict] = useState(false)
  const submitting = useRef(false)
  const emailInput = useRef(null)

  useEffect(() => { emailInput.current?.focus() }, [])
  useEffect(() => {
    if (student) return
    const controller = new AbortController()
    loadStudentCatalogs(controller.signal).then((result) => {
      if (!controller.signal.aborted) setCatalogs(result)
    }).catch(() => {
      if (!controller.signal.aborted) setCatalogError('Không tải được danh mục nguyện vọng. Bạn vẫn có thể lưu thông tin khác; nguyện vọng hiện có được giữ nguyên.')
    })
    return () => controller.abort()
  }, [catalogRevision, student])

  function change(event) {
    setValues((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current || conflict) return
    const validation = {}
    if (!student && !values.ho_ten.trim()) validation.ho_ten = ['Vui lòng nhập họ và tên.']
    if (!student && values.password !== values.password_confirmation) validation.password_confirmation = ['Xác nhận mật khẩu không khớp.']
    if (!student && new TextEncoder().encode(values.password).length > 72) validation.password = ['Mật khẩu tối đa 72 byte.']
    if (Object.keys(validation).length) { setErrors(validation); setError('Vui lòng kiểm tra các trường được báo lỗi.'); return }
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const payload = Object.fromEntries(Object.entries(values)
        .filter(([name, value]) => !student || value !== initial[name])
        .map(([name, value]) => [name, name.startsWith('password') ? value : value.trim() || null]))
      if (student) payload.phien_ban_hien_tai = student.phien_ban_ho_so
      const { data } = student ? await api.put(`/hoc-sinh/${student.id}`, payload) : await api.post('/hoc-sinh', payload)
      if (!data.success) throw new Error('Chưa thể xác nhận lưu thành công.')
      navigate(`${studentPath}/${data.data.id}`, { replace: true, state: { notice: data.message } })
    } catch (failure) {
      if (failure.response?.status === 409) setConflict(true)
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 422 ? 'Vui lòng kiểm tra các trường được báo lỗi.' : failure.response?.data?.message || 'Không lưu được học sinh. Vui lòng thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  function renderField(field) {
    const { name, label, required, type = 'text', options, catalog, titleKey, relation, ...attributes } = field
    const fieldErrors = errors[name]
    const helpId = name === 'password' ? 'student-password-help' : catalog ? `student-${name}-help` : undefined
    const props = {
      id: `student-${name}`, name, value: values[name], onChange: change, required,
      'aria-invalid': Boolean(fieldErrors),
      'aria-describedby': [helpId, fieldErrors && `student-${name}-error`].filter(Boolean).join(' ') || undefined,
      className: `${options || catalog ? 'form-select' : 'form-control'}${fieldErrors ? ' is-invalid' : ''}`,
    }
    const choices = catalog ? (catalogs?.[catalog] || []).map((item) => [String(item.id), `${item[titleKey]}${item.trang_thai === 'NGUNG_HOAT_DONG' ? ' (Ngừng hoạt động)' : ''}`]) : options
    // Keep the original selection visible even if a catalog request fails.
    if (catalog && values[name] && !choices.some(([key]) => key === values[name])) choices.push([values[name], student?.[relation]?.[titleKey] || 'Lựa chọn hiện tại'])
    const today = new Date()
    const localDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
    return <div className={type === 'textarea' ? 'col-12' : 'col-md-6'} key={name}>
      <label className="form-label" htmlFor={props.id}>{label}{required ? ' *' : ''}</label>
      {choices ? <select {...props} disabled={Boolean(catalog && !catalogs)}><option value="">Chưa cập nhật</option>{choices.map(([key, title]) => <option key={key} value={key}>{title}</option>)}</select>
        : type === 'textarea' ? <textarea {...props} {...attributes} rows={4} />
          : <input {...props} {...attributes} ref={name === 'email' ? emailInput : undefined} type={type} autoComplete={type === 'password' ? 'new-password' : 'off'} {...(name === 'ngay_sinh' ? { max: localDate } : {})} />}
      {name === 'password' && <p id={helpId} className="form-text">Ít nhất 8 ký tự, gồm chữ và số; tối đa 72 byte.</p>}
      {catalog && <p id={helpId} className="form-text">{!catalogs ? catalogError ? 'Chưa tải được danh mục; giữ nguyên lựa chọn hiện có.' : 'Đang tải danh mục…' : catalogs[catalog].length ? 'Không bắt buộc. Chọn “Chưa cập nhật” nếu chưa có nguyện vọng.' : 'Danh mục chưa có dữ liệu. Có thể để trống và lưu.'}</p>}
      {fieldErrors && <div id={`student-${name}-error`} className="invalid-feedback d-block" role="alert">{fieldErrors[0]}</div>}
    </div>
  }

  return <form onSubmit={submit} aria-busy={busy}>
    {!student && <div className="alert alert-info">Học sinh đã tự đăng ký? <Link to={`${studentPath}?search=${encodeURIComponent(values.email.trim())}`}>Tìm trong danh sách và mở bản ghi hiện có</Link> trước khi tạo mới.</div>}
    {student && <div className="alert alert-info">Admin quản lý email đăng nhập. Thông tin cá nhân do học sinh tự cập nhật; trạng thái hoàn tất được giữ nguyên khi đổi email.</div>}
    {error && <div className="alert alert-danger" role="alert">{error}{errors.email && <div><Link to={`${studentPath}?search=${encodeURIComponent(values.email.trim())}`}>Tìm email này trong danh sách học sinh</Link>. Nếu không có kết quả, hãy kiểm tra lại email; hệ thống không tạo thêm tài khoản với email đã được sử dụng.</div>}</div>}
    {conflict && <div className="alert alert-warning">Thông tin đang nhập chưa được lưu. Có thể sao chép lại trước khi tải dữ liệu mới. <button type="button" className="btn btn-outline-primary btn-sm" onClick={() => { if (window.confirm('Bỏ thay đổi chưa lưu và tải lại hồ sơ mới nhất?')) onReload() }}>Tải lại hồ sơ</button></div>}
    <fieldset disabled={busy} className="student-panel">
      <legend>Tài khoản</legend>
      {student && <p className="text-muted small">Trạng thái: {student.nguoi_dung.trang_thai === 'HOAT_DONG' ? 'Hoạt động' : 'Bị khóa'}.</p>}
      <div className="row g-3">
        {renderField({ name: 'email', label: 'Email', type: 'email', maxLength: 254, required: true })}
        {!student && <>{renderField({ name: 'password', label: 'Mật khẩu', type: 'password', minLength: 8, maxLength: 72, required: true })}{renderField({ name: 'password_confirmation', label: 'Xác nhận mật khẩu', type: 'password', maxLength: 72, required: true })}</>}
      </div>
    </fieldset>
    {!student && studentGroups.map((group) => <fieldset disabled={busy} className="student-panel" key={group.title}>
      <legend>{group.title}</legend>
      {group.help && <p className="text-muted small">{group.help}</p>}
      {group.title === 'Nguyện vọng du học' && catalogError && <div className="alert alert-warning" role="alert">{catalogError} <button type="button" className="btn btn-link btn-sm" onClick={() => { setCatalogError(''); setCatalogRevision((current) => current + 1) }}>Thử tải lại</button></div>}
      <div className="row g-3">{group.fields.map(renderField)}</div>
    </fieldset>)}
    <div className="student-actions"><button type="submit" className="btn btn-primary" disabled={busy || conflict}>{busy ? 'Đang lưu…' : student ? 'Lưu thay đổi' : 'Tạo học sinh'}</button>{!busy && <Link className="btn btn-outline-primary" to={student ? `${studentPath}/${student.id}` : studentPath}>Hủy</Link>}</div>
  </form>
}
