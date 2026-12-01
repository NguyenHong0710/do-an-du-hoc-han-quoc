import { useEffect, useState } from 'react'
import api from '../../api/client.js'

// Search and paginate on the server rather than truncating the options to page one.
export default function ChonDoiTuongHoSo({ kind, value, onChange, error, disabled }) {
  const staff = kind === 'nhan_vien'
  const label = staff ? 'Nhân viên phụ trách' : 'Học sinh'
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState({ search: '', page: 1, revision: 0 })
  return <div className="ho-so-picker">
    <label className="form-label" htmlFor={`${kind}-search`}>Tìm {label.toLowerCase()}</label>
    <div className="ho-so-actions ho-so-picker-search">
      <input id={`${kind}-search`} className="form-control" value={search} maxLength={255} disabled={disabled} placeholder={staff ? 'Tên, mã nhân viên hoặc email' : 'Tên, email hoặc số điện thoại'} onChange={(event) => setSearch(event.target.value)} />
      <button type="button" className="btn btn-outline-primary" disabled={disabled} onClick={() => setQuery({ search: search.trim(), page: 1, revision: query.revision + 1 })}>Tìm</button>
    </div>
    <Options key={JSON.stringify(query)} {...{ staff, label, kind, value, onChange, error, disabled, query, setQuery }} />
  </div>
}

function Options({ staff, label, kind, value, onChange, error, disabled, query, setQuery }) {
  const [result, setResult] = useState(null)
  const [failure, setFailure] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get(staff ? '/admin/nhan-vien' : '/hoc-sinh', {
      signal: controller.signal, params: { search: query.search, page: query.page, per_page: 15,
        ...(staff ? { trang_thai: 'DANG_LAM', trang_thai_tai_khoan: 'HOAT_DONG' } : {}) },
    }).then(({ data }) => { if (!controller.signal.aborted) setResult(data.data) })
      .catch(() => { if (!controller.signal.aborted) setFailure(`Không tải được danh sách ${label.toLowerCase()}.`) })
    return () => controller.abort()
  }, [staff, label, query])
  const options = [...(result?.items || [])]
  if (value && !options.some((item) => item.id === value.id)) options.unshift(value)
  const title = (item) => `${item.ho_ten} — ${staff ? item.ma_nhan_vien : item.nguoi_dung?.email || item.email}`
  return <>
    <label className="form-label mt-3" htmlFor={`${kind}-id`}>{label} *</label>
    <select id={`${kind}-id`} className={`form-select${error ? ' is-invalid' : ''}`} value={value?.id || ''} required disabled={disabled}
      aria-invalid={Boolean(error)} aria-describedby={error ? `${kind}-error` : undefined}
      onChange={(event) => onChange(options.find((item) => item.id === Number(event.target.value)) || null)}>
      <option value="">Chọn {label.toLowerCase()}</option>{options.map((item) => <option key={item.id} value={item.id}>{title(item)}</option>)}
    </select>
    {error && <div id={`${kind}-error`} className="invalid-feedback d-block">{error[0]}</div>}
    {!result && !failure && <p role="status" className="form-text">Đang tải danh sách…</p>}
    {failure && <p className="text-danger" role="alert">{failure} <button type="button" className="btn btn-link btn-sm" disabled={disabled} onClick={() => setQuery({ ...query, revision: query.revision + 1 })}>Thử lại</button></p>}
    {result && <div className="ho-so-actions ho-so-picker-results"><span className="small text-muted">{result.pagination.total} kết quả{result.pagination.last_page > 1 && <> · Trang {result.pagination.current_page}/{result.pagination.last_page}</>}</span>
      {result.pagination.last_page > 1 && <><button type="button" className="btn btn-outline-primary btn-sm" disabled={disabled || query.page <= 1} onClick={() => setQuery({ ...query, page: query.page - 1 })}>Trước</button>
      <button type="button" className="btn btn-outline-primary btn-sm" disabled={disabled || query.page >= result.pagination.last_page} onClick={() => setQuery({ ...query, page: query.page + 1 })}>Sau</button></>}
    </div>}
  </>
}
