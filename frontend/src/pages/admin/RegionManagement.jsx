import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import './schools.css'

const statuses = { HOAT_DONG: 'Hoạt động', NGUNG_HOAT_DONG: 'Ngừng hoạt động' }

export default function RegionManagement() {
  const [items, setItems] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)
  const [editor, setEditor] = useState(null)
  const addButton = useRef(null)

  useEffect(() => {
    const controller = new AbortController()
    api.get('/khu-vuc', { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setItems(data.data.items)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.data?.message || 'Không tải được danh sách khu vực. Vui lòng thử lại.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [revision])

  function reload() {
    setError('')
    setLoading(true)
    setRevision((current) => current + 1)
  }

  function closeEditor() {
    setEditor(null)
    addButton.current?.focus()
  }

  function saved(message) {
    closeEditor()
    setNotice(message)
    reload()
  }

  function openEditor(region) {
    setNotice('')
    setEditor({ region })
  }

  return <section className="school-admin">
    <div className="admin-page-heading school-heading">
      <div><p className="eyebrow">TRƯỜNG & CHƯƠNG TRÌNH</p><h1>Quản lý khu vực</h1><p className="text-muted mb-0">Danh mục dùng cho trường và khu vực mong muốn của học sinh.</p></div>
      <Link to="/admin/truong-chuong-trinh" className="btn btn-outline-primary btn-sm">Về danh sách trường</Link>
    </div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    <button ref={addButton} type="button" className="btn btn-primary mb-3" disabled={Boolean(editor)} onClick={() => openEditor(null)}>Thêm khu vực</button>
    {editor && <RegionForm key={editor.region?.id || 'new'} region={editor.region} onSaved={saved} onCancel={closeEditor} />}
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={reload}>Thử lại</button></div>
      : loading ? <p className="py-4 text-muted" role="status">Đang tải danh sách khu vực…</p>
        : items.length ? <div className="region-list">{items.map((region) => <article className="region-card" key={region.id}>
          <div className="region-card-info"><p className="school-code">{region.ma_khu_vuc}</p><h2>{region.ten_khu_vuc}</h2></div>
          <div className="region-card-actions"><span className={`school-status ${region.trang_thai === 'HOAT_DONG' ? 'school-status-cong_khai' : 'school-status-an'}`}>{statuses[region.trang_thai]}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={Boolean(editor)} onClick={() => openEditor(region)}>Sửa<span className="visually-hidden"> {region.ten_khu_vuc}</span></button></div>
        </article>)}</div>
          : <div className="admin-placeholder"><h2>Chưa có khu vực</h2><p className="text-muted mb-0">Chọn “Thêm khu vực” để bổ sung danh mục.</p></div>}
  </section>
}

function RegionForm({ region, onSaved, onCancel }) {
  const [values, setValues] = useState(() => ({
    ma_khu_vuc: region?.ma_khu_vuc || '',
    ten_khu_vuc: region?.ten_khu_vuc || '',
    trang_thai: region?.trang_thai || 'HOAT_DONG',
  }))
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const submitting = useRef(false)
  const codeInput = useRef(null)

  useEffect(() => { codeInput.current?.focus() }, [])

  function change(event) {
    setValues((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current) return
    submitting.current = true
    setBusy(true)
    setErrors({})
    setError('')
    try {
      const payload = { ...values, ma_khu_vuc: values.ma_khu_vuc.trim().toUpperCase(), ten_khu_vuc: values.ten_khu_vuc.trim() }
      const { data } = region ? await api.put(`/khu-vuc/${region.id}`, payload) : await api.post('/khu-vuc', payload)
      onSaved(data.message)
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 422 ? 'Vui lòng kiểm tra các trường được báo lỗi.' : failure.response?.data?.message || 'Không lưu được khu vực. Vui lòng thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  const fieldError = (name) => errors[name] && <div id={`region-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const inputProps = (name) => ({ id: `region-${name}`, name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `region-${name}-error` : undefined })

  return <form className="school-editor region-editor mb-4" onSubmit={submit} aria-busy={busy}>
    <h2>{region ? 'Sửa khu vực' : 'Thêm khu vực'}</h2>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    <fieldset disabled={busy}>
      <div className="row g-3">
        <div className="col-md-4"><label className="form-label" htmlFor="region-ma_khu_vuc">Mã khu vực *</label><input ref={codeInput} className="form-control" {...inputProps('ma_khu_vuc')} maxLength={30} required /><p className="form-text">Mã được chuyển thành chữ hoa khi lưu.</p>{fieldError('ma_khu_vuc')}</div>
        <div className="col-md-8"><label className="form-label" htmlFor="region-ten_khu_vuc">Tên khu vực *</label><input className="form-control" {...inputProps('ten_khu_vuc')} maxLength={150} required />{fieldError('ten_khu_vuc')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="region-trang_thai">Trạng thái *</label><select className="form-select" {...inputProps('trang_thai')} required>{Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select>{fieldError('trang_thai')}</div>
      </div>
      <p className="form-text mt-3">Ngừng hoạt động vẫn giữ liên kết với các trường và học sinh hiện có.</p>
      <div className="d-flex flex-wrap gap-2 mt-3"><button type="submit" className="btn btn-primary">{busy ? 'Đang lưu…' : 'Lưu khu vực'}</button><button type="button" className="btn btn-outline-primary" onClick={onCancel}>Hủy</button></div>
    </fieldset>
  </form>
}
