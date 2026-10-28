import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { displayStudentField, studentGroups } from '../admin/students.js'
import './student-profile.css'
import WorkspaceOverview from '../../components/WorkspaceOverview.jsx'

const endpoint = '/student/ho-so-ca-nhan'
const personalFields = new Set(studentGroups[0].fields.map(({ name }) => name))
const profileValues = (student) => Object.fromEntries(studentGroups.flatMap(({ fields }) => fields.map(({ name }) => [name, String(student[name] ?? '')])))

export default function StudentProfile() {
  const [student, setStudent] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get(endpoint, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setStudent(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404
        ? 'Tài khoản chưa có hồ sơ cá nhân. Vui lòng liên hệ Admin để kiểm tra.'
        : 'Không tải được hồ sơ cá nhân. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [revision])

  function reload() {
    setStudent(null)
    setError('')
    setRevision((current) => current + 1)
  }

  return <><WorkspaceOverview student/><section className="container student-profile" aria-label="Thông tin cá nhân">
    <header><h2>Thông tin cá nhân</h2><p className="text-muted">Xem và bổ sung thông tin của bạn khi được Admin mở quyền chỉnh sửa.</p></header>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={reload}>Thử lại</button></div>
      : !student ? <p role="status">Đang tải hồ sơ…</p> : <ProfileContent key={revision} initialStudent={student} onReload={reload} />}
  </section></>
}

function ProfileContent({ initialStudent, onReload }) {
  const [student, setStudent] = useState(initialStudent)
  const [values, setValues] = useState(() => profileValues(initialStudent))
  const [editing, setEditing] = useState(false)
  const [catalogs, setCatalogs] = useState(null)
  const [catalogError, setCatalogError] = useState('')
  const [catalogRevision, setCatalogRevision] = useState(0)
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [blocked, setBlocked] = useState(false)
  const submitting = useRef(false)
  const errorSummary = useRef(null)
  const editable = student.cho_phep_chinh_sua && !blocked

  useEffect(() => {
    const controller = new AbortController()
    api.get(`${endpoint}/danh-muc`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setCatalogs(data.data)
    }).catch(() => {
      if (!controller.signal.aborted) setCatalogError('Không tải được danh mục. Lựa chọn hiện tại được giữ nguyên; bạn vẫn có thể lưu thông tin khác.')
    })
    return () => controller.abort()
  }, [catalogRevision])
  useEffect(() => { if (error) errorSummary.current?.focus() }, [error])

  function reload() {
    if (!editing || window.confirm('Bỏ thông tin chưa lưu và tải lại hồ sơ mới nhất? Bạn có thể sao chép nội dung đang nhập trước khi tải lại.')) onReload()
  }

  async function save(complete) {
    if (submitting.current || !editable) return
    if (complete && !window.confirm('Hoàn tất thông tin và khóa chỉnh sửa? Hãy kiểm tra thông tin cá nhân và khai báo học vấn, nguyện vọng đúng thực tế. Sau khi hoàn tất, cần Admin mở lại để bổ sung.')) return
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    setNotice('')
    const initial = profileValues(student)
    const payload = {
      ...Object.fromEntries(Object.entries(values).filter(([name, value]) => value !== initial[name]).map(([name, value]) => [name, value.trim() || null])),
      phien_ban_hien_tai: student.phien_ban_ho_so,
    }
    try {
      const { data } = complete ? await api.post(`${endpoint}/hoan-tat`, payload) : await api.patch(endpoint, payload)
      if (!data.success) throw new Error('Chưa thể xác nhận lưu thành công.')
      setStudent(data.data)
      setValues(profileValues(data.data))
      setNotice(data.message)
      if (complete) setEditing(false)
    } catch (failure) {
      const status = failure.response?.status
      if (status === 422) setErrors(failure.response.data.errors || {})
      if (status === 403 || status === 409) setBlocked(true)
      setError(status === 422 ? 'Chưa lưu được hồ sơ. Vui lòng kiểm tra các trường được báo lỗi.'
        : failure.response?.data?.message || 'Không xác nhận được kết quả lưu. Hãy tải lại hồ sơ để kiểm tra trước khi tiếp tục.')
      // A lost response may follow a successful save; never retry with a newer version silently.
      if (!status || status >= 500) setBlocked(true)
    } finally { submitting.current = false; setBusy(false) }
  }

  function renderField(field) {
    const { name, label, required: _required, type = 'text', options, catalog, relation, titleKey, ...attributes } = field
    const id = `profile-${name}`
    const fieldErrors = errors[name]
    const choices = catalog ? (catalogs?.[catalog] || []).map((item) => ({
      value: String(item.id), label: `${item[titleKey]}${item.trang_thai === 'NGUNG_HOAT_DONG' ? ' (Ngừng hoạt động)' : ''}`, disabled: item.trang_thai !== 'HOAT_DONG',
    })) : options?.map(([value, label]) => ({ value, label }))
    if (catalog && values[name] && !choices.some(({ value }) => value === values[name])) {
      choices.push({ value: values[name], label: student[relation]?.[titleKey] || 'Lựa chọn hiện tại', disabled: true })
    }
    const props = {
      id, name, value: values[name], onChange: (event) => setValues((current) => ({ ...current, [name]: event.target.value })),
      className: `${choices ? 'form-select' : 'form-control'}${fieldErrors ? ' is-invalid' : ''}`,
      'aria-invalid': Boolean(fieldErrors), 'aria-describedby': fieldErrors ? `${id}-error` : undefined,
    }
    return <div className={`profile-field${type === 'textarea' ? ' profile-field-wide' : ''}`} key={name}>
      <label className="form-label" htmlFor={id}>{label}{personalFields.has(name) ? ' *' : ''}</label>
      {choices ? <select {...props} disabled={Boolean(catalog && !catalogs)}><option value="">Chưa cập nhật</option>{choices.map((choice) => <option key={choice.value} value={choice.value} disabled={choice.disabled}>{choice.label}</option>)}</select>
        : type === 'textarea' ? <textarea {...props} {...attributes} rows={4} /> : <input {...props} {...attributes} type={type} />}
      {fieldErrors && <div id={`${id}-error`} className="invalid-feedback d-block">{fieldErrors[0]}</div>}
    </div>
  }

  return <>
    <section className="profile-panel">
      <h2>Tình trạng hồ sơ</h2>
      <dl className="profile-grid">
        <div><dt>Email đăng nhập</dt><dd>{student.nguoi_dung.email}</dd></div>
        <div><dt>Quyền chỉnh sửa</dt><dd>{blocked ? 'Cần tải lại để kiểm tra quyền hiện tại' : student.cho_phep_chinh_sua ? 'Được chỉnh sửa' : 'Chỉ được xem'}</dd></div>
        <div><dt>Thông tin cá nhân</dt><dd>{student.hoan_tat_luc ? `Đã hoàn tất lúc ${new Date(student.hoan_tat_luc).toLocaleString('vi-VN')}` : 'Chưa hoàn tất'}</dd></div>
      </dl>
      <p className="text-muted small mt-3">Hoàn tất thông tin không có nghĩa là Admin đã xác minh. Nếu cần sửa khi đang bị khóa, vui lòng liên hệ Admin. Email đăng nhập được quản lý riêng bởi Admin.</p>
      <div className="profile-actions">
        {!editing && editable && <button className="btn btn-primary" onClick={() => { setEditing(true); setNotice('') }}>Chỉnh sửa</button>}
        <button className="btn btn-outline-primary" disabled={busy} onClick={reload}>Tải lại hồ sơ</button>
      </div>
    </section>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error && <div className="alert alert-danger" role="alert" tabIndex={-1} ref={errorSummary}>{error}
      {Object.keys(errors).length > 0 && <ul className="mb-0 mt-2">{Object.entries(errors).map(([name, messages]) => <li key={name}><a href={`#profile-${name}`}>{studentGroups.flatMap(({ fields }) => fields).find((field) => field.name === name)?.label || name}: {messages[0]}</a></li>)}</ul>}
    </div>}
    {blocked && <div className="alert alert-warning">Thông tin đang nhập được giữ trên màn hình để bạn sao chép, nhưng không thể lưu tiếp từ bản này. Hãy tải lại hồ sơ để xem dữ liệu và quyền hiện tại.</div>}
    {editing ? <form noValidate onSubmit={(event) => { event.preventDefault(); save(false) }} aria-busy={busy}>
      <p className="text-muted">Dấu * là thông tin cần có khi Hoàn tất. Bạn có thể lưu nháp trước để bổ sung sau. Khai báo học vấn và nguyện vọng đúng thực tế; nếu chưa tốt nghiệp, chưa có TOPIK hoặc chưa xác định ngành, có thể để trống.</p>
      {studentGroups.map((group) => <fieldset className="profile-panel" key={group.title} disabled={busy || blocked}>
        <legend>{group.title}</legend>
        {group.help && <p className="text-muted small">{group.help}</p>}
        {group.title === 'Nguyện vọng du học' && <>
          {catalogError && <div className="alert alert-warning">{catalogError} <button type="button" className="btn btn-link btn-sm" onClick={() => { setCatalogError(''); setCatalogRevision((current) => current + 1) }}>Thử tải danh mục</button></div>}
          <p className="text-muted small">Danh mục ngừng hoạt động chỉ hiển thị lựa chọn cũ, không thể chọn mới.</p>
        </>}
        <div className="profile-grid">{group.fields.map(renderField)}</div>
      </fieldset>)}
      <div className="profile-actions">
        <button type="submit" className="btn btn-outline-primary" disabled={busy || !editable}>{busy ? 'Đang lưu…' : 'Lưu nháp'}</button>
        <button type="button" className="btn btn-primary" disabled={busy || !editable} onClick={() => save(true)}>Hoàn tất thông tin</button>
        {!blocked && <button type="button" className="btn btn-link" disabled={busy} onClick={() => {
          if (window.confirm('Bỏ thay đổi chưa lưu và trở về chế độ xem?')) { setEditing(false); setValues(profileValues(student)); setError(''); setErrors({}) }
        }}>Hủy chỉnh sửa</button>}
      </div>
    </form> : studentGroups.map((group,index) => <details className="profile-panel" key={group.title} open={index===0}>
      <summary>{group.title}</summary><dl className="profile-grid mt-3">{group.fields.filter(field=>student[field.name]!=null && student[field.name]!=='').map((field) => <div key={field.name}><dt>{field.label}</dt><dd>{displayStudentField(student, field)}</dd></div>)}</dl>
      {!group.fields.some(field=>student[field.name]!=null && student[field.name]!=='') && <p className="text-muted">Chưa có thông tin được cập nhật.</p>}
    </details>)}
  </>
}
