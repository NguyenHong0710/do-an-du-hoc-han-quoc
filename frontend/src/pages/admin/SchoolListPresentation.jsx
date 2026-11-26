import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'

const basePath = '/admin/truong-chuong-trinh'
const number = new Intl.NumberFormat('vi-VN')

export function SchoolStatistics({ onRetry }) {
  const [counts, setCounts] = useState(null)
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    // Fetch full API pagination totals; drafts and hidden schools are both unpublished.
    Promise.all(['', 'CONG_KHAI', 'NHAP', 'AN'].map(async (status) => {
      const { data } = await api.get('/truong', { params: { page: 1, per_page: 1, ...(status ? { trang_thai: status } : {}) }, signal: controller.signal })
      const total = data?.data?.pagination?.total
      if (!Number.isSafeInteger(total) || total < 0) throw new Error('Invalid school total')
      return total
    })).then(([total, published, drafts, hidden]) => {
      if (!controller.signal.aborted) setCounts([total, published, drafts + hidden])
    }).catch(() => { if (!controller.signal.aborted) setFailed(true) })
    return () => controller.abort()
  }, [])
  return <section className="hp-school-statistics" aria-label="Thống kê toàn bộ trường" aria-busy={!counts && !failed}>
    <div className="hp-school-stat-grid">{[
      ['total', 'Tổng số trường', 'school', 'Toàn bộ trường trong hệ thống'],
      ['published', 'Đang công khai', 'check', 'Hiển thị trên website HP'],
      ['unpublished', 'Chưa công khai', 'content', 'Bao gồm trường nháp và đang ẩn'],
    ].map(([key, label, icon, note], index) => <div className={`hp-school-stat hp-school-stat-${key}`} key={key}>
      <div><h2>{label}</h2><strong data-school-metric={key}>{counts ? number.format(counts[index]) : '—'}</strong><p>{note}</p></div>
      <span className="hp-school-stat-icon"><AdminIcon name={icon} /></span>
    </div>)}</div>
    {!counts && <div className="hp-school-stat-message" role={failed ? 'alert' : 'status'}>{failed ? <>Chưa tải được thống kê. <button type="button" className="btn btn-link" onClick={onRetry}>Thử lại thống kê</button></> : 'Đang tải thống kê…'}</div>}
  </section>
}

export function SchoolResults({ result, query }) {
  const { items, pagination } = result
  return <>
    <div className="hp-school-results-heading"><h2>Danh sách trường <span>{number.format(pagination.total)}</span></h2><p role="status">Trang {pagination.current_page} / {pagination.last_page}{query.search || query.khu_vuc_id || query.trang_thai ? ' · Đã áp dụng bộ lọc' : ''}</p></div>
    <div className="school-list">{items.map((school) => <article className="school-card" key={school.id} aria-labelledby={`school-title-${school.id}`}>
      {school.hinh_anh_url ? <img className="school-thumbnail" src={school.hinh_anh_url} alt={`Ảnh ${school.ten_truong}`} loading="lazy" decoding="async" width="192" height="144" /> : <div className="school-image-empty"><AdminIcon name="school" /><span>Chưa có ảnh</span></div>}
      <div className="school-card-info">
        <h3 id={`school-title-${school.id}`}>{school.ten_truong}</h3>
        <p className="school-code">{school.ma_truong}</p>
        {school.ten_tieng_han && <p className="school-korean" lang="ko">{school.ten_tieng_han}</p>}
        <div className="hp-school-tags">
          {school.khu_vuc?.ten_khu_vuc ? <span className="hp-school-region">{school.khu_vuc.ten_khu_vuc}</span> : <span className="hp-school-unclassified">Khu vực chưa cập nhật</span>}
          {[1, 2, 3].includes(school.phan_loai_top) ? <span className={`hp-school-top hp-school-top-${school.phan_loai_top}`}>Top {school.phan_loai_top}</span> : <span className="hp-school-unclassified">Chưa phân loại Top</span>}
        </div>
      </div>
      <div className="school-card-actions">
        <span className={`hp-school-visibility hp-school-visibility-${school.trang_thai}`}><span aria-hidden="true" />{school.trang_thai === 'CONG_KHAI' ? 'Công khai' : school.trang_thai === 'NHAP' ? 'Chưa công khai · Nháp' : school.trang_thai === 'AN' ? 'Chưa công khai · Ẩn' : 'Chưa cập nhật trạng thái'}</span>
        <div className="hp-school-buttons"><Link className="btn hp-school-programs" to={`${basePath}/${school.id}/chuong-trinh`} aria-label={`Chương trình ${school.ten_truong}`}>Chương trình</Link><Link className="btn hp-school-edit" to={`${basePath}/${school.id}/sua`} aria-label={`Sửa ${school.ten_truong}`}>Sửa</Link></div>
      </div>
    </article>)}</div>
  </>
}
