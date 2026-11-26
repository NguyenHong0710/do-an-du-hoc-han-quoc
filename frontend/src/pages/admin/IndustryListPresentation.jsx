import { useEffect, useId, useRef, useState } from 'react'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'

const number = new Intl.NumberFormat('vi-VN')
export function IndustryIcon({ name }) {
  const paths = { plus: 'M12 5v14 M5 12h14', back: 'M19 12H5 M11 6l-6 6 6 6', search: 'M21 21l-5-5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0', edit: 'M16 3l5 5 M4 16L17 3a2 2 0 0 1 3 3L7 19l-4 1 1-4 M12 21h9' }
  return <svg className="industry-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name]} /></svg>
}
export function IndustryStatistics({ onRetry, disabled }) {
  const [counts, setCounts] = useState(null)
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    // Use full API totals, independently of the current list page and filters.
    Promise.all(['', 'HOAT_DONG', 'NGUNG_HOAT_DONG'].map(async (status) => {
      const { data } = await api.get('/nganh-hoc', { params: { page: 1, per_page: 1, ...(status ? { trang_thai: status } : {}) }, signal: controller.signal })
      const total = data?.data?.pagination?.total
      if (!Number.isSafeInteger(total) || total < 0) throw new Error('Invalid industry total')
      return total
    })).then((totals) => { if (!controller.signal.aborted) setCounts(totals) })
      .catch(() => { if (!controller.signal.aborted) setFailed(true) })
    return () => controller.abort()
  }, [])
  return <section className="industry-statistics" aria-label="Thống kê toàn bộ ngành học" aria-busy={!counts && !failed}>
    <div className="industry-stat-grid">{[
      ['total', 'Tổng ngành học', 'content'], ['active', 'Đang hoạt động', 'check'], ['inactive', 'Ngừng hoạt động', 'close'],
    ].map(([key, label, icon], index) => <div className={`industry-stat industry-stat-${key}`} key={key}>
      <span className="industry-stat-icon"><AdminIcon name={icon} /></span><div><h2>{label}</h2><strong data-industry-metric={key}>{counts ? number.format(counts[index]) : '—'}</strong></div>
    </div>)}</div>
    {!counts && <div className="industry-stat-message" role={failed ? 'alert' : 'status'}>{failed ? <>Chưa tải được thống kê. <button className="btn btn-link" type="button" disabled={disabled} onClick={onRetry}>Thử lại thống kê</button></> : 'Đang tải thống kê…'}</div>}
  </section>
}
function IndustryDescription({ text }) {
  const id = useId()
  const content = useRef(null)
  const [expanded, setExpanded] = useState(false)
  const [overflow, setOverflow] = useState(false)
  useEffect(() => {
    const element = content.current
    if (!element) return
    const observer = new ResizeObserver(() => setOverflow(element.scrollHeight > element.clientHeight + 1))
    observer.observe(element)
    return () => observer.disconnect()
  }, [text])
  return <div className="industry-description"><p id={id} ref={content} className={expanded ? 'is-expanded' : ''}>{text || 'Chưa có mô tả'}</p>
    {text && (overflow || expanded) && <button type="button" className="industry-description-toggle" aria-controls={id} aria-expanded={expanded} onClick={() => setExpanded(!expanded)}>{expanded ? 'Thu gọn' : 'Xem đầy đủ'}</button>}
  </div>
}
function IndustryStatus({ value }) {
  return <span className={`industry-status industry-status-${value}`}><span aria-hidden="true" />{value === 'HOAT_DONG' ? 'Hoạt động' : value === 'NGUNG_HOAT_DONG' ? 'Ngừng hoạt động' : 'Chưa cập nhật'}</span>
}
function IndustryEdit({ industry, disabled, onEdit }) {
  return <button type="button" className="btn industry-edit" disabled={disabled} onClick={() => onEdit(industry)} aria-label={`Sửa ${industry.ten_nganh}`}><IndustryIcon name="edit" />Sửa</button>
}
export function IndustryResults({ result, query, disabled, onEdit }) {
  const { items, pagination } = result
  const offset = (pagination.current_page - 1) * pagination.per_page
  return <>
    <div className="industry-results-heading"><h2>Danh sách ngành học <span>{number.format(pagination.total)}</span></h2><p role="status">{number.format(pagination.total)} ngành học · Trang {pagination.current_page} / {pagination.last_page}{query.search || query.trang_thai ? ' · Đã lọc' : ''}</p></div>
    <div className="industry-table-wrap" role="region" aria-label="Danh sách ngành học" tabIndex={0}>
      <table className="table industry-table"><colgroup>{['order','code','name','description','status','actions'].map(key => <col key={key} className={`industry-col-${key}`} />)}</colgroup><thead><tr>{['STT', 'Mã ngành', 'Tên ngành', 'Mô tả', 'Trạng thái', 'Thao tác'].map(label => <th scope="col" key={label}>{label}</th>)}</tr></thead>
        <tbody>{items.map((industry, index) => <tr key={industry.id}>
          <td className="industry-order">{offset + index + 1}</td><td><span className="industry-code">{industry.ma_nganh}</span></td><td><strong className="industry-name">{industry.ten_nganh}</strong></td>
          <td><IndustryDescription text={industry.mo_ta} /></td><td><IndustryStatus value={industry.trang_thai} /></td><td><IndustryEdit industry={industry} disabled={disabled} onEdit={onEdit} /></td>
        </tr>)}</tbody>
      </table>
    </div>
    <div className="industry-mobile-list">{items.map((industry, index) => <article className="industry-mobile-card" key={industry.id} aria-label={`Ngành ${industry.ten_nganh}`}>
      <div className="industry-mobile-heading"><span className="industry-code">{industry.ma_nganh}</span><span className="industry-order">STT {offset + index + 1}</span></div>
      <h3>{industry.ten_nganh}</h3><IndustryDescription text={industry.mo_ta} />
      <div className="industry-mobile-actions"><IndustryStatus value={industry.trang_thai} /><IndustryEdit industry={industry} disabled={disabled} onEdit={onEdit} /></div>
    </article>)}</div>
  </>
}
