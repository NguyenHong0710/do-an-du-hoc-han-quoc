import ManagementPageTitle from '../components/ManagementPageTitle.jsx'
import { useSearchParams } from 'react-router-dom'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import api from '../api/client.js'
import AdminIcon from '../components/AdminIcon.jsx'
import './consultation-requests.css'

const statuses = { PENDING: 'Chưa xử lý', IN_PROGRESS: 'Đang xử lý', COMPLETED: 'Đã hoàn thành' }
const pageSize = 20
const number = value => new Intl.NumberFormat('vi-VN').format(value)
const date = value => value ? new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date(value)) : '—'
const fold = value => (value || '').toLocaleLowerCase('vi').normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/g, 'd').trim()
const phoneKey = value => (value || '').replace(/\D/g, '').replace(/^84(?=\d{9}$)/, '0')

// The existing API has no search or summary endpoint. Read each page once so
// search and totals cover the whole list, without requests on every keystroke.
async function loadRequests(signal) {
  const { data } = await api.get('/yeu-cau-tu-van', { params: { page: 1 }, signal })
  const first = data.data, pages = [first]
  for (let start = 2; start <= first.last_page; start += 4) {
    const batch = await Promise.all(Array.from({ length: Math.min(4, first.last_page - start + 1) }, (_, index) =>
      api.get('/yeu-cau-tu-van', { params: { page: start + index }, signal }).then(response => response.data.data)))
    pages.push(...batch)
  }
  const items = [...new Map(pages.flatMap(page => page.items).map(item => [item.id, item])).values()]
  if (pages.some(page => page.total !== first.total) || items.length !== first.total) {
    throw new Error('Danh sách vừa thay đổi trong lúc tải. Vui lòng làm mới để xem đầy đủ yêu cầu.')
  }
  return items
}

function StatusBadge({ status }) {
  return <span className={`hp-intake-badge hp-intake-badge--${status}`}><span aria-hidden="true" />{statuses[status] || status}</span>
}

function Phone({ value }) {
  return value && /^[+\d .()-]+$/.test(value)
    ? <a href={`tel:${value.replace(/[\s().-]/g, '')}`}>{value}</a> : <span>{value || 'Chưa cung cấp'}</span>
}

export default function ConsultationRequests() {
  const [params, setParams] = useSearchParams()
  const status = Object.hasOwn(statuses, params.get('status')) ? params.get('status') : ''
  const [items, setItems] = useState([]), [search, setSearch] = useState(''), [page, setPage] = useState(1)
  const [refresh, setRefresh] = useState(0), [loading, setLoading] = useState(true), [error, setError] = useState('')
  const [notice, setNotice] = useState(''), [actionError, setActionError] = useState(''), [saving, setSaving] = useState(false)
  const [selectedId, setSelectedId] = useState(null)
  const busy = useRef(false)
  useEffect(() => {
    const controller = new AbortController()
    // Defer the start so StrictMode's discarded effect cannot send a duplicate GET.
    Promise.resolve().then(() => !controller.signal.aborted && loadRequests(controller.signal))
      .then(result => { if (!controller.signal.aborted) { setItems(result); setError('') } })
      .catch(failure => { if (!controller.signal.aborted) setError(failure.response?.data?.message || failure.message || 'Chưa tải được yêu cầu tư vấn. Vui lòng thử lại.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [refresh])

  const counts = useMemo(() => items.reduce((result, item) => ({ ...result, [item.status]: (result[item.status] || 0) + 1 }), { PENDING: 0, IN_PROGRESS: 0, COMPLETED: 0 }), [items])
  const filtered = useMemo(() => {
    const term = fold(search), digits = /^[+\d\s().-]+$/.test(search.trim()) ? phoneKey(search) : ''
    return items.filter(item => (!status || item.status === status) && (!term || fold(item.name).includes(term) || (digits && phoneKey(item.phone).includes(digits))))
  }, [items, status, search])
  const lastPage = Math.max(1, Math.ceil(filtered.length / pageSize)), currentPage = Math.min(page, lastPage)
  const offset = (currentPage - 1) * pageSize, visible = filtered.slice(offset, offset + pageSize)
  const selected = items.find(item => item.id === selectedId)
  const statistics = [
    { key: 'total', label: 'Tổng yêu cầu', value: items.length, icon: 'content' },
    { key: 'pending', label: statuses.PENDING, value: counts.PENDING, icon: 'mail' },
    { key: 'progress', label: statuses.IN_PROGRESS, value: counts.IN_PROGRESS, icon: 'phone' },
    { key: 'completed', label: statuses.COMPLETED, value: counts.COMPLETED, icon: 'check' },
  ]
  function reload() { setLoading(true); setError(''); setRefresh(value => value + 1) }
  function filterStatus(value) { const next = new URLSearchParams(params); if (value) next.set('status', value); else next.delete('status'); setParams(next, { replace: true }); setPage(1) }
  function reset() { setSearch(''); filterStatus('') }
  async function update(id, next) {
    if (busy.current || selected?.status === next) return
    busy.current = true; setSaving(true); setActionError(''); setNotice('')
    try {
      const { data } = await api.patch(`/yeu-cau-tu-van/${id}`, { status: next })
      setItems(current => current.map(item => item.id === id ? data.data : item))
      setNotice(`Đã cập nhật: ${statuses[data.data.status]}.`)
    } catch (failure) { setActionError(failure.response?.data?.message || 'Chưa lưu được trạng thái. Vui lòng thử lại.') }
    finally { busy.current = false; setSaving(false) }
  }
  return <section className="hp-intake" aria-labelledby="hp-intake-title">
    <header className="hp-intake-heading">
      <div><ManagementPageTitle id="hp-intake-title">Yêu cầu tư vấn</ManagementPageTitle><p>Theo dõi thông tin liên hệ và cập nhật tiến độ tư vấn khách hàng.</p></div>
      <button type="button" className="hp-intake-button hp-intake-refresh" disabled={loading || saving} onClick={reload}><AdminIcon name="refresh" />Làm mới</button>
    </header>
    <div className="hp-intake-stats" aria-label="Thống kê yêu cầu tư vấn" aria-busy={loading}>
      {statistics.map(stat => <article className={`hp-intake-stat hp-intake-stat--${stat.key}`} key={stat.key}>
        <span className="hp-intake-stat-icon"><AdminIcon name={stat.icon} /></span>
        <div><h2>{stat.label}</h2><strong>{loading || error ? '—' : number(stat.value)}</strong></div>
      </article>)}
    </div>
    {notice && !selected && <p role="status" className="hp-intake-notice"><AdminIcon name="check" />{notice}</p>}
    <section className="hp-intake-results" aria-labelledby="hp-intake-list-title">
      <div className="hp-intake-list-heading"><div><h2 id="hp-intake-list-title">Danh sách yêu cầu</h2><p>Liên hệ khách hàng qua điện thoại hoặc Zalo.</p></div><span className="hp-intake-count">{loading || error ? 'Đang cập nhật' : `${number(filtered.length)} yêu cầu`}</span></div>
      <div className="hp-intake-toolbar">
        <label className="hp-intake-search" htmlFor="hp-intake-search"><span>Tìm kiếm khách hàng</span><div><AdminIcon name="search" /><input id="hp-intake-search" type="search" placeholder="Nhập tên hoặc số điện thoại…" maxLength={150} value={search} onChange={event => { setSearch(event.target.value); setPage(1) }} /></div></label>
        <label className="hp-intake-filter" htmlFor="hp-intake-filter"><span>Trạng thái</span><select id="hp-intake-filter" value={status} onChange={event => filterStatus(event.target.value)}><option value="">Tất cả trạng thái</option>{Object.entries(statuses).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
        {(search || status) && <button className="hp-intake-button hp-intake-reset" type="button" onClick={reset}>Đặt lại</button>}
      </div>
      {error ? <div role="alert" className="hp-intake-error"><AdminIcon name="info" /><div><strong>Chưa tải được danh sách</strong><p>{error}</p><button type="button" className="hp-intake-button" onClick={reload}>Thử lại</button></div></div>
        : loading ? <div className="hp-intake-empty" role="status"><span className="hp-intake-spinner" aria-hidden="true" /><h3>Đang tải yêu cầu tư vấn…</h3><p>Vui lòng chờ trong giây lát.</p></div>
          : !filtered.length ? <div className="hp-intake-empty"><span className="hp-intake-empty-icon"><AdminIcon name={search || status ? 'search' : 'mail'} /></span><h3>{search || status ? 'Không tìm thấy yêu cầu phù hợp' : 'Chưa có yêu cầu tư vấn'}</h3><p>{search || status ? 'Thử tìm theo tên, số điện thoại khác hoặc đặt lại bộ lọc.' : 'Các yêu cầu mới sẽ xuất hiện tại đây khi khách hàng gửi thông tin.'}</p>{(search || status) && <button type="button" className="hp-intake-button" onClick={reset}>Đặt lại bộ lọc</button>}</div>
            : <>
              <div className="hp-intake-table-scroll" tabIndex={0} role="region" aria-label="Bảng yêu cầu tư vấn, cuộn ngang để xem thêm">
                <table className="hp-intake-table"><caption className="visually-hidden">Danh sách yêu cầu tư vấn khách hàng</caption>
                  <thead><tr>{['STT', 'Khách hàng', 'Chương trình quan tâm', 'Nguồn yêu cầu', 'Thời gian gửi', 'Trạng thái', 'Thao tác'].map(label => <th scope="col" key={label}>{label}</th>)}</tr></thead>
                  <tbody>{visible.map((item, index) => <tr key={item.id}>
                    <td className="hp-intake-index">{offset + index + 1}</td>
                    <td><div className="hp-intake-customer"><span className="hp-intake-avatar" aria-hidden="true">{(item.name || '?').trim().split(/\s+/).slice(-2).map(part => part[0]).join('')}</span><div><strong>{item.name || 'Chưa cung cấp tên'}</strong><span className="hp-intake-phone"><Phone value={item.phone} /></span></div></div></td>
                    <td className="hp-intake-program">{item.program || 'Chưa cung cấp'}</td>
                    <td><span className="hp-intake-source">{item.source || 'Chưa xác định'}</span></td>
                    <td><time dateTime={item.created_at}>{date(item.created_at)}</time></td>
                    <td><StatusBadge status={item.status} /></td>
                    <td><button type="button" className="hp-intake-detail-button" aria-label={`Xem chi tiết yêu cầu của ${item.name}`} onClick={() => { setSelectedId(item.id); setActionError(''); setNotice('') }}>Xem chi tiết<AdminIcon name="arrow" /></button></td>
                  </tr>)}</tbody>
                </table>
              </div>
              <footer className="hp-intake-footer"><span>Hiển thị <strong>{offset + 1}–{Math.min(offset + pageSize, filtered.length)}</strong> trong {number(filtered.length)} yêu cầu</span>
                <nav className="hp-intake-pagination" aria-label="Phân trang yêu cầu tư vấn"><button type="button" className="hp-intake-button" disabled={currentPage <= 1} onClick={() => setPage(currentPage - 1)} aria-label="Trang trước"><AdminIcon name="arrow" /></button><span>Trang <strong>{currentPage}</strong> / {lastPage}</span><button type="button" className="hp-intake-button" disabled={currentPage >= lastPage} onClick={() => setPage(currentPage + 1)} aria-label="Trang sau"><AdminIcon name="arrow" /></button></nav>
              </footer>
            </>}
    </section>
    {selected && <RequestDetails key={selected.id} item={selected} saving={saving} error={actionError} notice={notice} onUpdate={next => update(selected.id, next)} onClose={() => setSelectedId(null)} />}
  </section>
}

function RequestDetails({ item, saving, error, notice, onUpdate, onClose }) {
  const dialog = useRef(null), titleId = useId()
  useEffect(() => {
    const element = dialog.current, opener = document.activeElement, overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'; element.showModal()
    return () => { element.close(); document.body.style.overflow = overflow; if (opener?.isConnected) opener.focus({ preventScroll: true }) }
  }, [])
  return createPortal(<dialog className="hp-intake-dialog" ref={dialog} aria-labelledby={titleId} onCancel={event => { event.preventDefault(); if (!saving) onClose() }}>
    <header><div><span className="hp-intake-dialog-kicker">Thông tin yêu cầu</span><h2 id={titleId}>Chi tiết yêu cầu tư vấn</h2></div><button type="button" className="hp-intake-button hp-intake-close" aria-label="Đóng chi tiết" disabled={saving} onClick={onClose}><AdminIcon name="close" /></button></header>
    <div className="hp-intake-dialog-body">
      <div className="hp-intake-detail-identity"><span className="hp-intake-stat-icon"><AdminIcon name="staff" /></span><div><h3>{item.name || 'Chưa cung cấp tên'}</h3><Phone value={item.phone} /></div></div>
      <dl className="hp-intake-details"><div><dt>Năm sinh</dt><dd>{item.birth_year || 'Chưa cung cấp'}</dd></div><div><dt>Chương trình quan tâm</dt><dd>{item.program || 'Chưa cung cấp'}</dd></div><div><dt>Nguồn yêu cầu</dt><dd>{item.source || 'Chưa xác định'}</dd></div><div><dt>Thời gian gửi</dt><dd><time dateTime={item.created_at}>{date(item.created_at)}</time></dd></div></dl>
      <section className="hp-intake-content"><h3>Nội dung cần tư vấn</h3><p>{item.content || 'Khách chưa ghi thêm nội dung.'}</p></section>
      <div className="hp-intake-update"><label htmlFor="hp-intake-status">Trạng thái xử lý<span>Thay đổi trạng thái để cập nhật tiến độ liên hệ.</span></label><select id="hp-intake-status" aria-label={`Trạng thái của ${item.name}`} value={item.status} disabled={saving} onChange={event => onUpdate(event.target.value)}>{Object.entries(statuses).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></div>
      {saving && <p role="status" className="hp-intake-saving">Đang lưu trạng thái…</p>}
      {error && <p role="alert" className="hp-intake-error">{error}</p>}
      {notice && <p role="status" className="hp-intake-notice"><AdminIcon name="check" />{notice}</p>}
    </div>
    <footer><StatusBadge status={item.status} /><button type="button" className="hp-intake-button" disabled={saving} onClick={onClose}>Đóng</button></footer>
  </dialog>, document.body)
}