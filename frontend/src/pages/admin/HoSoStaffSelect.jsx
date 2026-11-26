import { useEffect, useId, useRef, useState } from 'react'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'

// Used only by the dossier edit page. Eligibility and pagination stay on the API.
export default function HoSoStaffSelect({ value, onChange, error, disabled }) {
  const id = useId()
  const input = useRef(null)
  const [open, setOpen] = useState(false)
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [loading, setLoading] = useState(false)
  const [failure, setFailure] = useState('')
  const [active, setActive] = useState(-1)
  const expanded = open && !disabled
  const title = item => `${item.ho_ten} — ${item.ma_nhan_vien}`

  useEffect(() => {
    if (!expanded) return
    const controller = new AbortController()
    const timer = setTimeout(() => {
      api.get('/admin/nhan-vien', {
        signal: controller.signal,
        params: { search: search.trim(), page, per_page: 15, trang_thai: 'DANG_LAM', trang_thai_tai_khoan: 'HOAT_DONG' },
      }).then(({ data }) => {
        if (!controller.signal.aborted) { setResult(data.data); setLoading(false) }
      }).catch(() => {
        if (!controller.signal.aborted) { setFailure('Không tải được danh sách nhân viên.'); setLoading(false) }
      })
    }, 250)
    return () => { clearTimeout(timer); controller.abort() }
  }, [expanded, search, page, revision])

  const options = loading || failure ? [] : [...(result?.items || [])]
  if (!loading && !failure && value && !search.trim() && !options.some(item => item.id === value.id)) options.unshift(value)
  function resetResults() { setResult(null); setLoading(true); setFailure(''); setActive(-1) }
  function show() { if (!disabled && !expanded) { setSearch(''); setPage(1); resetResults(); setOpen(true) } }
  function choose(item) { onChange(item); setOpen(false); setActive(-1); input.current?.focus() }
  function move(index) {
    setActive(index)
    document.getElementById(`${id}-option-${index}`)?.scrollIntoView({ block: 'nearest' })
  }
  function onKeyDown(event) {
    if (event.key === 'Escape') { event.preventDefault(); setOpen(false); setActive(-1) }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      if (!expanded) { show(); return }
      if (options.length) move(event.key === 'ArrowDown' ? (active + 1) % options.length : (active <= 0 ? options.length - 1 : active - 1))
    }
    if (event.key === 'Enter' && expanded) { event.preventDefault(); if (options[active]) choose(options[active]) }
  }
  return <div className="hp-edit-staff">
    <label className="form-label" htmlFor={id}>Nhân viên phụ trách *</label>
    <div className="hp-edit-combobox" onBlur={event => { if (!event.currentTarget.contains(event.relatedTarget)) { setOpen(false); setActive(-1) } }}>
      <div className={'hp-edit-staff-control' + (error ? ' is-invalid' : '')}>
        <AdminIcon name="staff" />
        <input ref={input} id={id} role="combobox" aria-autocomplete="list" aria-expanded={expanded} aria-controls={expanded ? `${id}-list` : undefined}
          aria-activedescendant={expanded && active >= 0 ? `${id}-option-${active}` : undefined} aria-required="true" aria-invalid={Boolean(error)}
          aria-describedby={`${id}-help${error ? ` ${id}-error` : ''}`} autoComplete="off" maxLength={255} disabled={disabled}
          value={expanded ? search : value ? title(value) : ''} placeholder={expanded ? 'Tên, mã nhân viên hoặc email' : 'Chọn nhân viên phụ trách'}
          onFocus={show} onClick={show} onKeyDown={onKeyDown}
          onChange={event => { setSearch(event.target.value); setPage(1); resetResults(); setOpen(true) }} />
        <button type="button" tabIndex={-1} aria-label={expanded ? 'Đóng danh sách nhân viên' : 'Mở danh sách nhân viên'} disabled={disabled}
          onMouseDown={event => event.preventDefault()} onClick={() => { if (expanded) setOpen(false); else { input.current?.focus(); show() } }}><AdminIcon name="chevron" /></button>
      </div>
      {expanded && <div className="hp-edit-staff-menu">
        {value && <p className="hp-edit-current">Đang chọn: <strong>{title(value)}</strong></p>}
        {loading && <p className="hp-edit-picker-message" role="status">Đang tìm nhân viên…</p>}
        {failure && <div className="hp-edit-picker-message" role="alert">{failure} <button type="button" className="btn btn-link btn-sm" onClick={() => { resetResults(); setRevision(current => current + 1) }}>Thử lại</button></div>}
        <ul id={`${id}-list`} role="listbox" aria-label="Nhân viên phụ trách" aria-busy={loading}>
          {options.map((item, index) => <li id={`${id}-option-${index}`} key={item.id} role="option" aria-selected={item.id === value?.id}
            className={index === active ? 'is-active' : ''} onMouseDown={event => event.preventDefault()} onClick={() => choose(item)}>
            <span><strong>{item.ho_ten}</strong><small>{item.ma_nhan_vien}{(item.nguoi_dung?.email || item.email) && ` · ${item.nguoi_dung?.email || item.email}`}</small></span>
            {item.id === value?.id && <AdminIcon name="check" />}
          </li>)}
        </ul>
        {!loading && !failure && !options.length && <p className="hp-edit-picker-message" role="status">Không tìm thấy nhân viên phù hợp.</p>}
        {!loading && !failure && result?.pagination.last_page > 1 && <div className="hp-edit-picker-pages">
          <span>{result.pagination.total} kết quả · Trang {result.pagination.current_page}/{result.pagination.last_page}</span>
          <div><button type="button" disabled={page <= 1} onClick={() => { setPage(current => current - 1); resetResults() }}>Trước</button>
            <button type="button" disabled={page >= result.pagination.last_page} onClick={() => { setPage(current => current + 1); resetResults() }}>Sau</button></div>
        </div>}
      </div>}
    </div>
    <p id={`${id}-help`} className="hp-edit-help">Nhân viên mới được chọn phải đang làm việc và có tài khoản hoạt động. Một học sinh chỉ có một hồ sơ đang xử lý hoặc tạm dừng.</p>
    {error && <div id={`${id}-error`} className="invalid-feedback d-block">{error[0]}</div>}
  </div>
}
