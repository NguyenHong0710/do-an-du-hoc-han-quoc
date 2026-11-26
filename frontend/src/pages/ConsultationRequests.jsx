import { useSearchParams } from 'react-router-dom'
import { useEffect, useRef, useState } from 'react'
import api from '../api/client.js'
import './consultation-requests.css'

const statuses = { PENDING: 'Chưa xử lý', IN_PROGRESS: 'Đang tư vấn', COMPLETED: 'Hoàn thành' }
const date = value => value ? new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date(value)) : '—'
export default function ConsultationRequests() {
  const [searchParams] = useSearchParams()
  const requestedStatus = searchParams.get('status')
  const initialStatus = ["PENDING","IN_PROGRESS","COMPLETED"].includes(requestedStatus) ? requestedStatus : ''
  return <RequestList key={initialStatus} initialStatus={initialStatus} />
}

function RequestList({ initialStatus }) {
  const [items, setItems] = useState([]), [status, setStatus] = useState(initialStatus), [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1), [total, setTotal] = useState(0), [refresh, setRefresh] = useState(0)
  const [loading, setLoading] = useState(true), [error, setError] = useState(''), [notice, setNotice] = useState(''), [saving, setSaving] = useState(null)
  const busy = useRef(false)
  useEffect(() => {
    const controller = new AbortController()
    api.get('/yeu-cau-tu-van', { params: { status: status || undefined, page }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) { const result = data.data; setItems(result.items); setLastPage(result.last_page); setTotal(result.total); if (page > result.last_page) setPage(result.last_page) } })
      .catch(err => { if (!controller.signal.aborted) setError(err.response?.data?.message || 'Chưa tải được yêu cầu tư vấn. Vui lòng thử lại.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [page, status, refresh])
  function reload() { setLoading(true); setError(''); setRefresh(value => value + 1) }
  function changePage(next) { setLoading(true); setError(''); setPage(next) }
  async function update(id, next) {
    if (busy.current) return
    busy.current = true; setSaving(id); setError(''); setNotice('')
    try {
      const { data } = await api.patch(`/yeu-cau-tu-van/${id}`, { status: next })
      setItems(current => current.map(item => item.id === id ? data.data : item))
      setNotice(`Đã cập nhật: ${statuses[next]}.`)
      reload()
    } catch (err) { setError(err.response?.data?.message || 'Chưa lưu được trạng thái. Vui lòng thử lại.') }
    finally { busy.current = false; setSaving(null) }
  }
  return <section className="hp-intake container" aria-labelledby="hp-intake-title">
    <header className="hp-intake-heading"><div><p className="hp-intake-eyebrow">TIẾP NHẬN & HỖ TRỢ</p><h1 id="hp-intake-title">Yêu cầu tư vấn</h1><p>Thông tin khách để HP liên hệ lại qua điện thoại/Zalo. Tách biệt với Hội thoại tư vấn trên website.</p></div><button type="button" className="hp-intake-refresh" disabled={loading || saving !== null} onClick={reload}>Làm mới</button></header>
    <div className="hp-intake-toolbar"><label htmlFor="hp-intake-filter"><span>Lọc yêu cầu</span><select id="hp-intake-filter" value={status} disabled={saving !== null} onChange={event => { setLoading(true); setError(''); setStatus(event.target.value); setPage(1) }}><option value="">Tất cả</option>{Object.entries(statuses).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label><span>{total} yêu cầu</span></div>
    {error && <p role="alert" className="hp-intake-error">{error}</p>}{notice && <p role="status" className="hp-intake-notice">{notice}</p>}
    {loading ? <p role="status">Đang tải yêu cầu tư vấn…</p> : !error && !items.length ? <div className="hp-intake-empty">Chưa có yêu cầu tư vấn trong danh sách này.</div> : <div className="hp-intake-list">{items.map(item => <article className="hp-intake-card" key={item.id}>
      <header><div><h2>{item.name}</h2><span className="hp-intake-source">{item.source}</span><time dateTime={item.created_at}>{date(item.created_at)}</time></div><label className={`hp-intake-status hp-intake-status--${item.status}`}><span>Trạng thái xử lý</span><select aria-label={`Trạng thái của ${item.name}`} value={item.status} disabled={saving !== null} onChange={event => update(item.id, event.target.value)}>{Object.entries(statuses).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>{saving === item.id && <small>Đang lưu…</small>}</label></header>
      <dl><div><dt>Số điện thoại/Zalo</dt><dd>{item.phone && /^[+\d .()-]+$/.test(item.phone) ? <a href={`tel:${item.phone.replace(/[\s().-]/g, '')}`}>{item.phone}</a> : item.phone || '—'}</dd></div><div><dt>Năm sinh</dt><dd>{item.birth_year || 'Chưa cung cấp'}</dd></div><div><dt>Chương trình quan tâm</dt><dd>{item.program || 'Chưa cung cấp'}</dd></div></dl>
      <div className="hp-intake-content"><h3>Nội dung cần tư vấn</h3><p>{item.content || 'Khách chưa ghi thêm nội dung.'}</p></div>
    </article>)}</div>}
    {lastPage > 1 && <nav className="hp-intake-pagination" aria-label="Phân trang yêu cầu tư vấn"><button disabled={loading || saving !== null || page <= 1} onClick={() => changePage(page - 1)}>Trang trước</button><span>Trang {page} / {lastPage}</span><button disabled={loading || saving !== null || page >= lastPage} onClick={() => changePage(page + 1)}>Trang sau</button></nav>}
  </section>
}
