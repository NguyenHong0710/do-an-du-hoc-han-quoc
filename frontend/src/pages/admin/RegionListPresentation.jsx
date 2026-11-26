import AdminIcon from '../../components/AdminIcon.jsx'
import { IndustryIcon as CatalogActionIcon } from './IndustryListPresentation.jsx'

export { CatalogActionIcon }

function LocationIcon() {
  return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" /></svg>
}

const number = new Intl.NumberFormat('vi-VN')

export function RegionStatistics({ items, loading, error }) {
  // The existing /khu-vuc endpoint returns the complete, unpaginated catalog.
  const counts = loading || error ? null : [items.length, items.filter(item => item.trang_thai === 'HOAT_DONG').length, items.filter(item => item.trang_thai === 'NGUNG_HOAT_DONG').length]
  return <section className="region-statistics" aria-label="Thống kê khu vực" aria-busy={loading}>
    {[
      ['total', 'Tổng khu vực', 'content'],
      ['active', 'Đang hoạt động', 'check'],
      ['inactive', 'Ngừng hoạt động', 'close'],
    ].map(([key, label, icon], index) => <div className={`region-stat region-stat-${key}`} key={key}>
      <span className="region-stat-icon"><AdminIcon name={icon} /></span>
      <div><h2>{label}</h2><strong data-region-metric={key}>{counts ? number.format(counts[index]) : '—'}</strong></div>
    </div>)}
  </section>
}

export function RegionCards({ items, disabled, onEdit }) {
  return <section aria-labelledby="region-list-title">
    <div className="region-results-heading"><h2 id="region-list-title">Danh sách khu vực <span>{number.format(items.length)}</span></h2></div>
    <div className="region-list">{items.map(region => <article className="region-card" key={region.id} aria-label={`Khu vực ${region.ten_khu_vuc}`}>
      <div className="region-card-top"><span className="region-location-icon"><LocationIcon /></span><span className="region-code">{region.ma_khu_vuc}</span></div>
      <h3>{region.ten_khu_vuc}</h3>
      <div className="region-card-actions">
        <span className={`region-status region-status-${region.trang_thai}`}><span aria-hidden="true" />{region.trang_thai === 'HOAT_DONG' ? 'Hoạt động' : region.trang_thai === 'NGUNG_HOAT_DONG' ? 'Ngừng hoạt động' : 'Chưa cập nhật'}</span>
        <button type="button" className="btn region-edit" disabled={disabled} onClick={() => onEdit(region)} aria-label={`Sửa ${region.ten_khu_vuc}`}><CatalogActionIcon name="edit" />Sửa</button>
      </div>
    </article>)}</div>
  </section>
}
