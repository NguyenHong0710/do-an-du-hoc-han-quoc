import { useEffect, useId, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import { IndustryIcon as CatalogActionIcon } from './IndustryListPresentation.jsx'
import { feeCycles, formatTuition } from './programs.js'

export { CatalogActionIcon }
const number = new Intl.NumberFormat('vi-VN')

export function ProgramStatistics({ schoolId }) {
  const [counts, setCounts] = useState(null)
  const [failed, setFailed] = useState(false)
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    // Full totals for this school only; independent of filters and the current page.
    Promise.all(['', 'CONG_KHAI', 'NHAP', 'AN'].map(async status => {
      const { data } = await api.get('/chuong-trinh-truong', { params: { truong_id: schoolId, page: 1, per_page: 1, ...(status ? { trang_thai: status } : {}) }, signal: controller.signal })
      const total = data?.data?.pagination?.total
      if (!Number.isSafeInteger(total) || total < 0) throw new Error('Invalid program total')
      return total
    })).then(([total, published, drafts, hidden]) => { if (!controller.signal.aborted) setCounts([total, published, drafts + hidden]) })
      .catch(() => { if (!controller.signal.aborted) setFailed(true) })
    return () => controller.abort()
  }, [schoolId, revision])
  return <section className="hp-program-statistics" aria-label="Thống kê chương trình của trường" aria-busy={!counts && !failed}>
    <div className="hp-program-stat-grid">{[
      ['total', 'Tổng chương trình', 'content'], ['published', 'Đang công khai', 'check'], ['unpublished', 'Chưa công khai', 'close'],
    ].map(([key, label, icon], index) => <div className={'hp-program-stat hp-program-stat-' + key} key={key}>
      <span className="hp-program-stat-icon"><AdminIcon name={icon} /></span><div><h2>{label}</h2><strong data-program-metric={key}>{counts ? number.format(counts[index]) : '—'}</strong></div>
    </div>)}</div>
    {!counts && <div className="hp-program-stat-message" role={failed ? 'alert' : 'status'}>{failed ? <>Chưa tải được thống kê. <button type="button" className="btn btn-link" onClick={() => { setFailed(false); setCounts(null); setRevision(value => value + 1) }}>Thử lại thống kê</button></> : 'Đang tải thống kê…'}</div>}
  </section>
}

function ProgramTuition({ program }) {
  const formatted = formatTuition(program)
  const metadata = program.don_vi_tien + ' / ' + feeCycles[program.chu_ky_hoc_phi]
  const suffix = ' ' + metadata
  const split = (program.hoc_phi_tu != null || program.hoc_phi_den != null) && program.don_vi_tien && feeCycles[program.chu_ky_hoc_phi] && formatted.endsWith(suffix)
  // Split the existing formatted string for layout, without recalculating the fee.
  return <span className="hp-program-tuition">{split ? <><span className="hp-program-amount">{formatted.slice(0, -suffix.length)}</span>{' '}<span className="hp-program-fee-unit">{metadata}</span></> : formatted}</span>
}

function ProgramIndustries({ program }) {
  const [expanded, setExpanded] = useState(false)
  const id = useId()
  if (program.he_du_hoc.ma_he === 'D4-1') return <span className="hp-program-secondary">Không áp dụng</span>
  if (!program.nganh_hoc.length) return <span className="hp-program-secondary">Chưa xác định</span>
  return <div className="hp-program-industries">
    <ul id={id}>{(expanded ? program.nganh_hoc : program.nganh_hoc.slice(0, 2)).map(industry => <li key={industry.id}>{industry.ten_nganh}</li>)}</ul>
    {program.nganh_hoc.length > 2 && <button type="button" className="hp-program-expand" aria-controls={id} aria-expanded={expanded} onClick={() => setExpanded(!expanded)}>{expanded ? 'Thu gọn' : '+ ' + (program.nganh_hoc.length - 2) + ' ngành'}</button>}
  </div>
}

function ProgramStatus({ value }) {
  const labels = { CONG_KHAI: 'Công khai', NHAP: 'Chưa công khai · Nháp', AN: 'Chưa công khai · Ẩn' }
  return <span className={'hp-program-status hp-program-status-' + value}><span aria-hidden="true" />{labels[value] || 'Chưa cập nhật'}</span>
}
function ProgramEdit({ program, path }) {
  return <Link className="btn hp-program-edit" to={path + '/' + program.id + '/sua'} aria-label={'Sửa ' + program.ten_chuong_trinh}><CatalogActionIcon name="edit" />Sửa</Link>
}
function Intake({ program }) {
  return <span className="hp-program-intake">{String(program.thang_nhap_hoc).padStart(2, '0')}/{program.nam_tuyen_sinh}</span>
}

export function ProgramResults({ result, path }) {
  const { items, pagination } = result
  return <>
    <div className="hp-program-results-heading"><h2>Danh sách chương trình <span>{number.format(pagination.total)}</span></h2><p role="status">{number.format(pagination.total)} chương trình · Trang {pagination.current_page} / {pagination.last_page}</p></div>
    <p className="hp-program-scroll-note">Vuốt ngang trong bảng để xem đầy đủ các cột.</p>
    <div className="program-table-wrap" tabIndex={0} role="region" aria-label="Danh sách chương trình tuyển sinh">
      <table className="table program-table"><colgroup>{['system','intake','industries','tuition','status','actions'].map(key => <col key={key} className={'hp-program-col-' + key} />)}</colgroup>
        <thead><tr>{['Hệ', 'Kỳ nhập học', 'Ngành', 'Học phí', 'Trạng thái', 'Thao tác'].map(label => <th key={label} scope="col">{label}</th>)}</tr></thead>
        <tbody>{items.map(program => <tr key={program.id}>
          <td><span className="hp-program-system">{program.he_du_hoc.ma_he}</span></td><td><Intake program={program} /></td>
          <td><ProgramIndustries program={program} /></td><td><ProgramTuition program={program} /></td>
          <td><ProgramStatus value={program.trang_thai} /></td><td><ProgramEdit program={program} path={path} /></td>
        </tr>)}</tbody>
      </table>
    </div>
    <div className="hp-program-mobile-list">{items.map(program => <article className="hp-program-mobile-card" key={program.id} aria-label={program.ten_chuong_trinh}>
      <dl><div><dt>Hệ du học</dt><dd><span className="hp-program-system">{program.he_du_hoc.ma_he}</span></dd></div>
        <div><dt>Kỳ nhập học</dt><dd><Intake program={program} /></dd></div>
        <div className="hp-program-detail-wide"><dt>Ngành</dt><dd><ProgramIndustries program={program} /></dd></div>
        <div className="hp-program-detail-wide"><dt>Học phí</dt><dd><ProgramTuition program={program} /></dd></div>
      </dl>
      <div className="hp-program-mobile-actions"><ProgramStatus value={program.trang_thai} /><ProgramEdit program={program} path={path} /></div>
    </article>)}</div>
  </>
}
