import { Link } from 'react-router-dom'
import { comparePath, comparisonLink } from './compare.js'
import './compare.css'

export function SchoolCompareChoice({ school, comparison }) {
  const checked = comparison.ids.includes(school.id)
  return <label className={`school-compare-choice${checked ? ' is-selected' : ''}`}>
    <input type="checkbox" checked={checked} disabled={!checked && comparison.ids.length >= 3} onChange={() => comparison.toggle(school.id)} />
    <span>{checked ? 'Đã chọn so sánh' : 'Chọn so sánh'}<span className="visually-hidden">: {school.ten_truong}</span></span>
  </label>
}

export default function SchoolCompareBar({ comparison }) {
  const { ids, entries, params, warning, toggle, retry } = comparison
  if (!ids.length && !warning) return null
  const canCompare = entries.filter((entry) => entry.school).length >= 2
  return <aside className="school-compare-bar" aria-label="Trường đã chọn so sánh">
    <div className="container">
      <div className="school-compare-bar-heading"><strong>So sánh trường · {ids.length}/3</strong>
        {canCompare ? <Link className="btn btn-primary btn-sm" to={comparisonLink(comparePath, params)}>So sánh</Link> : <button className="btn btn-primary btn-sm" disabled>So sánh</button>}
      </div>
      {warning && <p role="status">Đã bỏ ID sai/trùng và chỉ giữ tối đa 3 trường hợp lệ về định dạng.</p>}
      {ids.length === 3 && <p>Đã chọn tối đa 3 trường. Bỏ một trường để chọn trường khác.</p>}
      {ids.length < 2 && <p>Chọn ít nhất 2 trường để so sánh.</p>}
      <ul className="school-compare-chips">{entries.map((entry) => <li key={entry.id}>
        <span className="school-compare-chip-name" title={entry.school?.ten_truong}>{entry.school?.ten_truong || `Trường #${entry.id}`}{entry.loading ? ' — Đang tải…' : ''}{entry.error ? ` — ${entry.error}` : ''}</span>
        {entry.retryable && <button type="button" onClick={retry}>Thử lại</button>}
        <button type="button" onClick={() => toggle(entry.id)} aria-label={`Bỏ ${entry.school?.ten_truong || `trường #${entry.id}`} khỏi so sánh`}>Bỏ</button>
      </li>)}</ul>
    </div>
  </aside>
}
