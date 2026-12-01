import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import './schools.css'
import './employees.css'
import './employee-editor.css'

const basePath = '/admin/nhan-vien'

export default function EmployeeEditor() {
  const { id } = useParams()
  return <EmployeeLoader key={id || 'new'} id={id} />
}

function EmployeeLoader({ id }) {
  const [employee, setEmployee] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    if (!id) return
    const controller = new AbortController()
    api.get(`/admin/nhan-vien/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setEmployee(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy nhân viên.' : failure.response?.data?.message || 'Không tải được thông tin nhân viên. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [id, revision])

  return <section className="school-admin employee-admin employee-editor-page">
    <div className="admin-page-heading management-intro"><ManagementPageTitle>{id ? 'Sửa nhân viên' : 'Thêm nhân viên'}</ManagementPageTitle></div>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button> <Link to={basePath}>Về danh sách</Link></div>
      : !id || employee ? <EmployeeForm employee={employee} /> : <p className="text-muted" role="status">Đang tải thông tin…</p>}
  </section>
}

function EmployeeForm({ employee }) {
  const navigate = useNavigate()
  const [values, setValues] = useState(() => ({
    email: employee?.nguoi_dung.email || '', ma_nhan_vien: employee?.ma_nhan_vien || '',
    ho_ten: employee?.ho_ten || '', so_dien_thoai: employee?.so_dien_thoai || '',
    ngay_vao_lam: employee?.ngay_vao_lam || '', ghi_chu: employee?.ghi_chu || '',
    trang_thai: employee?.trang_thai || 'DANG_LAM',
    ...(!employee ? { password: '', password_confirmation: '' } : {}),
  }))
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const submitting = useRef(false)
  const emailInput = useRef(null)

  useEffect(() => { emailInput.current?.focus() }, [])

  function change(event) {
    setValues((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current) return
    const validation = {}
    if (!values.ho_ten.trim()) validation.ho_ten = ['Vui lòng nhập họ tên.']
    if (!values.ma_nhan_vien.trim()) validation.ma_nhan_vien = ['Vui lòng nhập mã nhân viên.']
    if (!employee && values.password !== values.password_confirmation) validation.password_confirmation = ['Xác nhận mật khẩu không khớp.']
    if (Object.keys(validation).length) { setErrors(validation); setError('Vui lòng kiểm tra các trường được báo lỗi.'); return }
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const payload = {
        email: values.email.trim(), ma_nhan_vien: values.ma_nhan_vien.trim(), ho_ten: values.ho_ten.trim(),
        so_dien_thoai: values.so_dien_thoai.trim() || null, ngay_vao_lam: values.ngay_vao_lam || null,
        ghi_chu: values.ghi_chu.trim() || null, trang_thai: values.trang_thai,
        ...(!employee ? { password: values.password, password_confirmation: values.password_confirmation } : {}),
      }
      const { data } = employee ? await api.put(`/admin/nhan-vien/${employee.id}`, payload) : await api.post('/admin/nhan-vien', payload)
      navigate(basePath, { replace: true, state: { notice: data.message } })
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 422 ? 'Vui lòng kiểm tra các trường được báo lỗi.' : failure.response?.data?.message || 'Không lưu được nhân viên. Vui lòng thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  const fieldError = (name) => errors[name] && <div id={`employee-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const inputProps = (name) => ({ id: `employee-${name}`, name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `employee-${name}-error` : undefined })

  return <form className="school-editor employee-editor" onSubmit={submit} aria-busy={busy}>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    <div className="employee-editor-grid"><fieldset disabled={busy}>
      <legend>Thông tin tài khoản</legend>
      <div className="row g-3">
        <div className={employee ? 'col-md-6' : 'col-12'}><label className="form-label" htmlFor="employee-email">Email *</label><input ref={emailInput} className="form-control" {...inputProps('email')} type="email" autoComplete="off" maxLength={254} required />{fieldError('email')}</div>
        {employee && <div className="col-md-6"><div className="form-label">Trạng thái tài khoản</div><div className="employee-account-state"><span className={employee.nguoi_dung.trang_thai === 'BI_KHOA' ? 'is-locked' : 'is-active'}>{employee.nguoi_dung.trang_thai === 'BI_KHOA' ? 'Bị khóa' : 'Hoạt động'}</span></div></div>}
        {!employee && <>
          <div className="col-md-6"><label className="form-label" htmlFor="employee-password">Mật khẩu *</label><input className="form-control" {...inputProps('password')} type="password" autoComplete="new-password" minLength={8} maxLength={72} required aria-describedby={`employee-password-help${errors.password ? ' employee-password-error' : ''}`} /><p className="form-text" id="employee-password-help">Ít nhất 8 ký tự, gồm chữ và số; tối đa 72 byte.</p>{fieldError('password')}</div>
          <div className="col-md-6"><label className="form-label" htmlFor="employee-password_confirmation">Xác nhận mật khẩu *</label><input className="form-control" {...inputProps('password_confirmation')} type="password" autoComplete="new-password" minLength={8} maxLength={72} required />{fieldError('password_confirmation')}</div>
        </>}
      </div>
    </fieldset>
    <fieldset disabled={busy} className="employee-personal-fields">
      <legend>Thông tin nhân viên</legend>
      <div className="row g-3">
        <div className="col-md-6"><label className="form-label" htmlFor="employee-ma_nhan_vien">Mã nhân viên *</label><input className="form-control" {...inputProps('ma_nhan_vien')} maxLength={30} required />{fieldError('ma_nhan_vien')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="employee-ho_ten">Họ tên *</label><input className="form-control" {...inputProps('ho_ten')} maxLength={255} required />{fieldError('ho_ten')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="employee-so_dien_thoai">Số điện thoại</label><input className="form-control" {...inputProps('so_dien_thoai')} type="tel" maxLength={20} />{fieldError('so_dien_thoai')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="employee-ngay_vao_lam">Ngày vào làm</label><input className="form-control" {...inputProps('ngay_vao_lam')} type="date" min="1000-01-01" max="9999-12-31" />{fieldError('ngay_vao_lam')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="employee-trang_thai">Trạng thái làm việc *</label><select className="form-select" {...inputProps('trang_thai')} required><option value="DANG_LAM">Đang làm</option><option value="NGHI_LAM">Nghỉ làm</option></select>{fieldError('trang_thai')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="employee-ghi_chu">Ghi chú</label><textarea className="form-control" {...inputProps('ghi_chu')} rows={2} placeholder="Thông tin bổ sung về nhân viên…" maxLength={16000} />{fieldError('ghi_chu')}</div>
      </div>
    </fieldset></div>
    <div className="employee-editor-actions"><button type="button" className="btn btn-outline-primary" disabled={busy} onClick={() => navigate(basePath)}>Hủy</button><button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Đang lưu…' : 'Lưu nhân viên'}</button></div>
  </form>
}
