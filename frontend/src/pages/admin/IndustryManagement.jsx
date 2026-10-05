import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import './schools.css'
import './industries.css'

const statuses = { HOAT_DONG: 'Hoạt động', NGUNG_HOAT_DONG: 'Ngừng hoạt động' }
const emptyFilters = { search: '', trang_thai: '' }

export default function IndustryManagement() {
  const [filters, setFilters] = useState(emptyFilters)
  const [query, setQuery] = useState({ ...emptyFilters, page: 1 })
  const [result, setResult] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)
  const [editor, setEditor] = useState(null)
  const addButton = useRef(null)

  useEffect(() => {
    const controller = new AbortController()
    api.get('/nganh-hoc', { params: query, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.data?.message || 'Không tải được danh sách ngành học. Vui lòng thử lại.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [query, revision])

  function load(nextQuery = query) {
    setError('')
    setLoading(true)
    setQuery(nextQuery)
    setRevision((current) => current + 1)
  }

  function closeEditor() {
    setEditor(null)
    addButton.current?.focus()
  }

  function saved(message) {
    closeEditor()
    setNotice(message)
    load({ ...query, page: 1 })
  }

  function openEditor(industry) {
    setNotice('')
    setEditor({ industry })
  }

  function filter(event) {
    setFilters((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  const pagination = result?.pagination
  return <section className="school-admin industry-admin">
    <div className="admin-page-heading school-heading">
      <div><p className="eyebrow">TRƯỜNG & CHƯƠNG TRÌNH</p><h1>Quản lý ngành học</h1><p className="text-muted mb-0">Danh mục ngành dùng chung cho chương trình tuyển sinh của các trường.</p></div>
      <Link to="/admin/truong-chuong-trinh" className="btn btn-outline-primary btn-sm">Về danh sách trường</Link>
    </div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    <button ref={addButton} type="button" className="btn btn-primary mb-3" disabled={Boolean(editor)} onClick={() => openEditor(null)}>Thêm ngành học</button>
    {editor && <IndustryForm key={editor.industry?.id || 'new'} industry={editor.industry} onSaved={saved} onCancel={closeEditor} />}
    <form className="school-filters industry-filters" onSubmit={(event) => { event.preventDefault(); load({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <div><label className="form-label" htmlFor="industry-search">Tìm kiếm</label><input id="industry-search" className="form-control" name="search" value={filters.search} onChange={filter} maxLength={255} placeholder="Mã ngành hoặc tên ngành" type="search" /></div>
      <div><label className="form-label" htmlFor="industry-status-filter">Trạng thái</label><select id="industry-status-filter" className="form-select" name="trang_thai" value={filters.trang_thai} onChange={filter}><option value="">Tất cả trạng thái</option>{Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></div>
      <div className="school-filter-actions"><button className="btn btn-primary" disabled={loading || Boolean(editor)}>Tìm / Lọc</button><button type="button" className="btn btn-outline-primary" disabled={loading || Boolean(editor)} onClick={() => { setFilters(emptyFilters); load({ ...emptyFilters, page: 1 }) }}>Đặt lại</button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={() => load()}>Thử lại</button></div>
      : loading ? <p className="py-4 text-muted" role="status">Đang tải danh sách ngành học…</p>
        : result?.items.length ? <>
          <p className="text-muted small" role="status">{pagination.total} ngành học · Trang {pagination.current_page} / {pagination.last_page}</p>
          <div className="industry-table-wrap" role="region" aria-label="Danh sách ngành học" tabIndex={0}>
            <table className="table industry-table"><thead><tr>{['STT', 'Mã ngành', 'Tên ngành', 'Mô tả', 'Trạng thái', 'Thao tác'].map((label) => <th scope="col" key={label}>{label}</th>)}</tr></thead>
              <tbody>{result.items.map((industry, index) => <tr key={industry.id}>
                <td>{(pagination.current_page - 1) * pagination.per_page + index + 1}</td>
                <td className="school-code">{industry.ma_nganh}</td><td>{industry.ten_nganh}</td>
                <td><div className="industry-description">{industry.mo_ta || <span className="text-muted">Chưa có mô tả</span>}</div></td>
                <td><span className={`school-status ${industry.trang_thai === 'HOAT_DONG' ? 'school-status-cong_khai' : 'school-status-an'}`}>{statuses[industry.trang_thai]}</span></td>
                <td><button type="button" className="btn btn-outline-primary btn-sm" disabled={Boolean(editor)} onClick={() => openEditor(industry)}>Sửa<span className="visually-hidden"> {industry.ten_nganh}</span></button></td>
              </tr>)}</tbody>
            </table>
          </div>
          {pagination.last_page > 1 && <nav className="school-pagination" aria-label="Phân trang ngành học"><button type="button" className="btn btn-outline-primary btn-sm" disabled={query.page <= 1 || Boolean(editor)} onClick={() => load({ ...query, page: query.page - 1 })}>Trang trước</button><span>{pagination.current_page} / {pagination.last_page}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={query.page >= pagination.last_page || Boolean(editor)} onClick={() => load({ ...query, page: query.page + 1 })}>Trang sau</button></nav>}
        </> : <div className="admin-placeholder"><h2>{query.search || query.trang_thai ? 'Không có ngành học phù hợp' : 'Chưa có ngành học'}</h2><p className="text-muted mb-0">Thử thay đổi bộ lọc hoặc chọn “Thêm ngành học”.</p></div>}
  </section>
}

function IndustryForm({ industry, onSaved, onCancel }) {
  const [values, setValues] = useState(() => ({
    ma_nganh: industry?.ma_nganh || '',
    ten_nganh: industry?.ten_nganh || '',
    mo_ta: industry?.mo_ta || '',
    trang_thai: industry?.trang_thai || 'HOAT_DONG',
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
    const validation = {}
    if (!values.ma_nganh.trim()) validation.ma_nganh = ['Vui lòng nhập mã ngành.']
    if (!values.ten_nganh.trim()) validation.ten_nganh = ['Vui lòng nhập tên ngành.']
    if (Object.keys(validation).length) { setErrors(validation); setError('Vui lòng kiểm tra các trường được báo lỗi.'); return }
    submitting.current = true
    setBusy(true)
    setErrors({})
    setError('')
    try {
      const payload = { ...values, ma_nganh: values.ma_nganh.trim().toUpperCase(), ten_nganh: values.ten_nganh.trim(), mo_ta: values.mo_ta.trim() || null }
      const { data } = industry ? await api.put(`/nganh-hoc/${industry.id}`, payload) : await api.post('/nganh-hoc', payload)
      onSaved(data.message)
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 422 ? 'Vui lòng kiểm tra các trường được báo lỗi.' : failure.response?.data?.message || 'Không lưu được ngành học. Vui lòng thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  const fieldError = (name) => errors[name] && <div id={`industry-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const inputProps = (name) => ({ id: `industry-${name}`, name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `industry-${name}-error` : undefined })

  return <form className="school-editor region-editor mb-4" onSubmit={submit} aria-busy={busy}>
    <h2>{industry ? 'Sửa ngành học' : 'Thêm ngành học'}</h2>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    <fieldset disabled={busy}>
      <div className="row g-3">
        <div className="col-md-4"><label className="form-label" htmlFor="industry-ma_nganh">Mã ngành *</label><input ref={codeInput} className="form-control" {...inputProps('ma_nganh')} maxLength={30} required /><p className="form-text">Mã được chuyển thành chữ hoa khi lưu.</p>{fieldError('ma_nganh')}</div>
        <div className="col-md-8"><label className="form-label" htmlFor="industry-ten_nganh">Tên ngành *</label><input className="form-control" {...inputProps('ten_nganh')} maxLength={150} required />{fieldError('ten_nganh')}</div>
        <div className="col-12"><label className="form-label" htmlFor="industry-mo_ta">Mô tả</label><textarea className="form-control" {...inputProps('mo_ta')} rows={3} maxLength={16000} />{fieldError('mo_ta')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="industry-trang_thai">Trạng thái *</label><select className="form-select" {...inputProps('trang_thai')} required>{Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select>{fieldError('trang_thai')}</div>
      </div>
      <p className="form-text mt-3">Ngừng hoạt động vẫn giữ liên kết chương trình và nguyện vọng học sinh hiện có; ngành sẽ không được chọn mới cho chương trình.</p>
      <div className="d-flex flex-wrap gap-2 mt-3"><button type="submit" className="btn btn-primary">{busy ? 'Đang lưu…' : 'Lưu ngành học'}</button><button type="button" className="btn btn-outline-primary" onClick={onCancel}>Hủy</button></div>
    </fieldset>
  </form>
}
