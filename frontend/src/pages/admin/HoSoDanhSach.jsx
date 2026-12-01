import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import { hoSoApi, hoSoPath, ngayHoSo, trangThaiHoSo } from './hoSo.js'
import './ho-so.css'

export default function HoSoDanhSach() {
  const [params, setParams] = useSearchParams()
  const query = { search: params.get('search') || '', trang_thai: params.get('trang_thai') || '', page: Math.max(1, Number(params.get('page')) || 1) }
  const [revision, setRevision] = useState(0)
  return <section className="ho-so-admin hp-admin-dossier-list">
    <div className="admin-page-heading management-intro ho-so-heading"><div><ManagementPageTitle>Quản lý hồ sơ du học</ManagementPageTitle><p>Tiếp nhận, phân công và theo dõi tiến độ hồ sơ học viên.</p></div><Link className="btn btn-primary hp-dossier-create" to={hoSoPath + '/them'}><span aria-hidden="true">+</span> Tạo hồ sơ</Link></div>
    <DossierStatistics key={revision} />
    <DanhSach key={JSON.stringify([query, revision])} query={query} setParams={setParams} reload={() => setRevision((current) => current + 1)} />
  </section>
}

function DanhSach({ query, setParams, reload }) {
  const [filters, setFilters] = useState(query)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get(hoSoApi, { params: query, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(failure.response?.data?.message || 'Không tải được danh sách hồ sơ.') })
    return () => controller.abort()
  }, [query])
  function load(next) { setParams(Object.fromEntries(Object.entries(next).filter(([, value]) => value !== ''))) }
  return <section className="hp-dossier-results" aria-labelledby="hp-dossier-results-heading">
    <div className="hp-dossier-results-heading"><h2 id="hp-dossier-results-heading">Danh sách hồ sơ <span role="status">{result ? result.pagination.total.toLocaleString('vi-VN') : '—'}</span></h2>{(query.search || query.trang_thai) && <p>Đang áp dụng bộ lọc</p>}</div>
    <form className="ho-so-filters" onSubmit={(event) => { event.preventDefault(); load({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <div><label className="form-label" htmlFor="ho-so-search">Tìm hồ sơ</label><div className="hp-dossier-search"><DossierIcon name="search" /><input id="ho-so-search" className="form-control" type="search" maxLength={255} value={filters.search} placeholder="Mã hồ sơ, tên hoặc email học sinh" onChange={(event) => setFilters({ ...filters, search: event.target.value })} /></div></div>
      <div><label className="form-label" htmlFor="ho-so-status">Trạng thái</label><select id="ho-so-status" className="form-select" value={filters.trang_thai} onChange={(event) => setFilters({ ...filters, trang_thai: event.target.value })}><option value="">Tất cả trạng thái</option>{Object.entries(trangThaiHoSo).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></div>
      <div className="ho-so-actions"><button type="submit" className="btn btn-primary">Tìm kiếm</button><button type="button" className="btn btn-outline-primary" onClick={() => load({ search: '', trang_thai: '', page: 1 })}>Đặt lại</button><button type="button" className="btn btn-outline-primary hp-dossier-refresh" aria-label="Làm mới" title="Tải lại trang và bộ lọc hiện tại" onClick={reload}><AdminIcon name="refresh" /></button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link" onClick={reload}>Thử lại</button></div>
      : !result ? <p className="hp-dossier-loading" role="status">Đang tải hồ sơ…</p> : <>
        {!result.items.length ? <p className="hp-dossier-empty">Không có hồ sơ phù hợp. Hãy đổi bộ lọc hoặc tạo hồ sơ mới cho học sinh có sẵn.</p> : <div className="ho-so-table-wrap" tabIndex={0} role="region" aria-label="Danh sách hồ sơ, có thể cuộn ngang"><table className="table ho-so-table">
          <colgroup>{['code', 'student', 'staff', 'date', 'status', 'actions'].map(key => <col key={key} className={'hp-dossier-col-' + key} />)}</colgroup>
          <thead><tr>{['Mã hồ sơ', 'Học sinh', 'Nhân viên phụ trách', 'Ngày bắt đầu', 'Trạng thái', 'Thao tác'].map((label) => <th scope="col" key={label}>{label}</th>)}</tr></thead>
          <tbody>{result.items.map((file) => <tr key={file.id}>
            <td><span className="hp-dossier-code">{file.ma_ho_so}</span></td>
            <td><div className="hp-dossier-person"><span className="hp-dossier-avatar" aria-hidden="true">{file.hoc_sinh.ho_ten.trim().split(/\s+/).slice(-2).map(part => part[0]).join('').toLocaleUpperCase('vi')}</span><div><strong className="hp-dossier-student">{file.hoc_sinh.ho_ten}</strong><span className="hp-dossier-email">{file.hoc_sinh.email}</span></div></div></td>
            <td><span className={file.nhan_vien ? 'hp-dossier-staff' : 'hp-dossier-unassigned'}>{file.nhan_vien?.ho_ten || 'Chưa phân công'}</span></td>
            <td><span className="hp-dossier-date">{ngayHoSo(file.ngay_bat_dau)}</span></td>
            <td><span className={'hp-dossier-status hp-dossier-status-' + file.trang_thai}><span aria-hidden="true" />{trangThaiHoSo[file.trang_thai]}</span></td>
            <td><div className="ho-so-actions"><Link className="btn btn-outline-primary hp-dossier-detail" title="Xem chi tiết và quản lý trạng thái hồ sơ" to={hoSoPath + '/' + file.id}><DossierIcon name="eye" />Chi tiết</Link>{file.trang_thai !== 'DA_HUY' && <Link className="btn hp-dossier-edit" to={hoSoPath + '/' + file.id + '/sua'} aria-label="Sửa" title={'Sửa hồ sơ ' + file.ma_ho_so}><DossierIcon name="edit" /></Link>}</div></td>
          </tr>)}</tbody>
        </table></div>}
        {(result.pagination.last_page > 1 || query.page > 1) && <nav className="ho-so-actions hp-dossier-pagination" aria-label="Phân trang hồ sơ"><button type="button" className="btn btn-outline-primary" disabled={query.page <= 1} onClick={() => load({ ...query, page: query.page - 1 })}>Trang trước</button><span>Trang {result.pagination.current_page}/{result.pagination.last_page}</span><button type="button" className="btn btn-outline-primary" disabled={query.page >= result.pagination.last_page} onClick={() => load({ ...query, page: query.page + 1 })}>Trang sau</button></nav>}
      </>}
  </section>
}

function DossierIcon({ name }) {
  const paths = {
    search: 'M21 21l-5-5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0',
    eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12 M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
    edit: 'M16 3l5 5 M4 16L17 3a2 2 0 0 1 3 3L7 19l-4 1 1-4',
    clock: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 M12 7v5l3 2',
    pause: 'M8 5v14 M16 5v14',
  }
  return <svg className="hp-dossier-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name]} /></svg>
}

function DossierStatistics() {
  const [counts, setCounts] = useState(null)
  const [failed, setFailed] = useState(false)
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    // Full API totals, independent of the filtered list and its current page.
    Promise.all(['', ...Object.keys(trangThaiHoSo)].map(async status => {
      const { data } = await api.get(hoSoApi, { params: { page: 1, per_page: 1, ...(status ? { trang_thai: status } : {}) }, signal: controller.signal })
      const total = data?.data?.pagination?.total
      if (!Number.isSafeInteger(total) || total < 0) throw new Error('Invalid dossier total')
      return total
    })).then(totals => { if (!controller.signal.aborted) setCounts(totals) })
      .catch(() => { if (!controller.signal.aborted) setFailed(true) })
    return () => controller.abort()
  }, [revision])
  return <section className="hp-dossier-statistics" aria-label="Thống kê toàn bộ hồ sơ" aria-busy={!counts && !failed}>
    <div className="hp-dossier-stats">{[
      ['total', 'Tổng hồ sơ', 'folder'], ['DANG_XU_LY', 'Đang xử lý', 'clock'], ['TAM_DUNG', 'Tạm dừng', 'pause'], ['DA_DONG', 'Đã đóng', 'check'], ['DA_HUY', 'Đã hủy', 'close'],
    ].map(([key, label, icon], index) => <div className={'hp-dossier-stat hp-dossier-stat-' + key} key={key}>
      <span className="hp-dossier-stat-icon">{['clock', 'pause'].includes(icon) ? <DossierIcon name={icon} /> : <AdminIcon name={icon} />}</span>
      <div><h2>{label}</h2><strong data-dossier-metric={key}>{counts ? counts[index].toLocaleString('vi-VN') : '—'}</strong></div>
    </div>)}</div>
    {!counts && <p className="hp-dossier-stat-message" role={failed ? 'alert' : 'status'}>{failed ? <>Chưa tải được thống kê. <button type="button" onClick={() => { setCounts(null); setFailed(false); setRevision(value => value + 1) }}>Thử lại thống kê</button></> : 'Đang tải thống kê…'}</p>}
  </section>
}
